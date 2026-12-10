<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Menu;
use App\Models\Outlet;
use App\Models\Penerimaan;
use App\Models\Penjualan;
use App\Services\Inventory\ReportExportService;
use App\Services\Inventory\VarianceService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly VarianceService $varianceService,
        private readonly ReportExportService $reportExport
    ) {}

    /**
     * M12: Executive & Operational Dashboard summary.
     */
    public function summary(Request $request): JsonResponse
    {
        [$outletId, $periode, $days, $from, $to] = $this->resolveParams($request);
        [$startDate, $endDate] = $this->varianceService->resolveWindow($periode, $days, $from, $to);

        $varianceRows = $this->varianceService->hitungVariance($outletId, $periode, $days, $from, $to);
        $items = Item::where('is_active', true)->orderBy('sku')->get()->keyBy('sku');

        $totalStokEcer = 0.0;
        $stokKritisCount = 0;
        $totalUsageAll = 0.0;
        $totalAvailableAll = 0.0;
        $alertsPreview = [];

        foreach ($varianceRows as $row) {
            $item = $items->get($row['sku']);
            if (! $item) {
                continue;
            }

            $piFallback = ! empty($row['has_pi_count']) ? (float) $row['pi_count'] : null;
            $effectiveStock = $this->varianceService->resolveEffectiveStock($outletId, $item, $piFallback);
            $totalStokEcer += $effectiveStock;

            $stokMin = (float) $item->stok_minimum;
            if ($stokMin > 0 && $effectiveStock <= $stokMin) {
                $stokKritisCount++;
                $alertsPreview[] = [
                    'sku'          => $item->sku,
                    'nama_item'    => $item->nama_item,
                    'sisa_stok'    => round($effectiveStock, 2),
                    'stok_minimum' => round($stokMin, 2),
                    'satuan'       => $item->satuan_ecer,
                    'status'       => $effectiveStock <= ($stokMin * 0.5) ? 'KRITIS' : 'MENIPIS',
                ];
            }

            $totalUsageAll += (float) $row['usage'];
            $totalAvailableAll += (float) $row['begin_stock'] + (float) $row['receive'] + (float) $row['trf_in'];
        }

        $persenTerpakai = $totalAvailableAll > 0
            ? min(100, (int) round(($totalUsageAll / $totalAvailableAll) * 100))
            : 0;
        $persenSisa = max(0, 100 - $persenTerpakai);

        $topUsage = collect($varianceRows)
            ->filter(fn ($r) => $r['usage'] > 0)
            ->sortByDesc('usage')
            ->take(5)
            ->values()
            ->map(fn ($r) => [
                'sku'         => $r['sku'],
                'nama'        => $r['nama_item'],
                'total_usage' => (float) $r['usage'],
                'satuan'      => $r['satuan'],
                'qty'         => number_format((float) $r['usage'], 0, ',', '.') . ' ' . $r['satuan'],
            ])
            ->all();

        $highVarItems = collect($varianceRows)
            ->filter(fn ($r) => in_array($r['status'], ['High Var', 'Medium Var'], true))
            ->sortByDesc(fn ($r) => abs((float) $r['persen_variance']))
            ->take(5)
            ->values()
            ->all();

        $transaksiPenerimaan = Penerimaan::where('outlet_id', $outletId)
            ->where('status', TransactionStatus::Posted->value)
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->count();

        $transaksiPenjualan = Penjualan::where('outlet_id', $outletId)
            ->where('status', TransactionStatus::Posted->value)
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->count();

        return ApiResponse::success([
            'outlet_id'            => $outletId,
            'periode'              => $periode,
            'total_item_sku'       => $items->count(),
            'total_menu_aktif'     => Menu::where('is_active', true)->count(),
            'transaksi_penerimaan' => $transaksiPenerimaan,
            'transaksi_penjualan'  => $transaksiPenjualan,
            'total_stok_ecer'      => round($totalStokEcer, 2),
            'stok_kritis_count'    => $stokKritisCount,
            'persen_terpakai'      => $persenTerpakai,
            'persen_sisa'          => $persenSisa,
            'variance_summary'     => [
                'no_var'     => count(array_filter($varianceRows, fn ($r) => $r['status'] === 'No Var')),
                'low_var'    => count(array_filter($varianceRows, fn ($r) => $r['status'] === 'Low Var')),
                'medium_var' => count(array_filter($varianceRows, fn ($r) => $r['status'] === 'Medium Var')),
                'high_var'   => count(array_filter($varianceRows, fn ($r) => $r['status'] === 'High Var')),
            ],
            'high_var_items'       => $highVarItems,
            'alerts_preview'       => array_slice($alertsPreview, 0, 5),
            'top_usage'            => $topUsage,
        ], 'Ringkasan dashboard inventaris berhasil dimuat.');
    }

    /**
     * M12: Export inventory variance report as XLSX spreadsheet.
     */
    public function exportExcel(Request $request): Response
    {
        [$outletId, $periode, $days, $from, $to] = $this->resolveParams($request);
        $outletName = Outlet::where('id', $outletId)->value('nama_outlet') ?? 'OMORA Coffeeshop';
        $rows = $this->varianceService->hitungVariance($outletId, $periode, $days, $from, $to);

        $binary = $this->reportExport->buildVarianceXlsx($rows, $outletName, $periode);
        $filename = "laporan-variance-omora-{$periode}.xlsx";

        return response($binary, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * M12: Export inventory variance report as PDF document.
     */
    public function exportPdf(Request $request): Response
    {
        [$outletId, $periode, $days, $from, $to] = $this->resolveParams($request);
        $outletName = Outlet::where('id', $outletId)->value('nama_outlet') ?? 'OMORA Coffeeshop';
        $rows = $this->varianceService->hitungVariance($outletId, $periode, $days, $from, $to);

        $binary = $this->reportExport->buildVariancePdf($rows, $outletName, $periode);
        $filename = "laporan-variance-omora-{$periode}.pdf";

        return response($binary, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * @return array{0: int, 1: string, 2: int, 3: ?string, 4: ?string}
     */
    private function resolveParams(Request $request): array
    {
        if ($request->filled('outlet_id')) {
            $outletId = Outlet::findOrFail($request->integer('outlet_id'))->id;
        } else {
            $outletId = (int) (Outlet::where('is_active', true)->orderBy('id')->value('id') ?? 1);
        }

        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;
        $periode = $request->filled('periode')
            ? $request->string('periode')->toString()
            : ($from !== null ? Carbon::parse($from)->format('Y-m') : now()->format('Y-m'));

        $days = $request->filled('days')
            ? max(1, $request->integer('days'))
            : (($from !== null || $to !== null) ? 0 : 7);

        [, , $resolvedPeriode, $resolvedDays] = $this->varianceService->resolveWindow($periode, $days, $from, $to);

        return [$outletId, $resolvedPeriode, $resolvedDays, $from, $to];
    }
}
