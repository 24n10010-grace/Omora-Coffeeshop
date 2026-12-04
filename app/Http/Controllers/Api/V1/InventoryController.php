<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Outlet;
use App\Models\StockLedger;
use App\Services\Inventory\VarianceService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function __construct(
        private readonly VarianceService $varianceService
    ) {}

    /**
     * M11: Low stock alerts (KRITIS / MENIPIS) with DOI estimation.
     */
    public function alerts(Request $request): JsonResponse
    {
        [$outletId, $periode, $days, $from, $to] = $this->resolveParams($request);
        $includeSafe = filter_var($request->input('include_safe', false), FILTER_VALIDATE_BOOLEAN);

        $varianceRows = collect(
            $this->varianceService->hitungVariance($outletId, $periode, $days, $from, $to)
        )->keyBy('sku');

        $items = Item::where('is_active', true)->orderBy('sku')->get();
        $alerts = [];

        foreach ($items as $item) {
            $varRow = $varianceRows->get($item->sku);
            $piCount = ($varRow && ! empty($varRow['has_pi_count'])) ? (float) $varRow['pi_count'] : null;
            $usage = $varRow ? (float) $varRow['usage'] : 0.0;

            $sisaStok = $this->varianceService->resolveEffectiveStock($outletId, $item, $piCount);
            $stokMinimum = (float) $item->stok_minimum;
            $rataUsageHarian = $days > 0 ? ($usage / $days) : 0.0;
            $doiHari = $rataUsageHarian > 0 ? round($sisaStok / $rataUsageHarian, 1) : 0.0;

            if ($sisaStok <= 0 || ($stokMinimum > 0 && $sisaStok <= ($stokMinimum * 0.5))) {
                $status = 'KRITIS';
            } elseif ($stokMinimum > 0 && $sisaStok <= $stokMinimum) {
                $status = 'MENIPIS';
            } else {
                $status = 'AMAN';
            }

            if (! $includeSafe && $status === 'AMAN') {
                continue;
            }

            $alerts[] = [
                'sku'           => $item->sku,
                'nama_item'     => $item->nama_item,
                'tipe_material' => $item->tipe_material,
                'sisa_stok'     => round($sisaStok, 4),
                'stok_minimum'  => round($stokMinimum, 4),
                'satuan'        => $item->satuan_ecer,
                'doi_hari'      => $doiHari,
                'status'        => $status,
            ];
        }

        usort($alerts, function ($a, $b) {
            $rank = ['KRITIS' => 0, 'MENIPIS' => 1, 'AMAN' => 2];

            return ($rank[$a['status']] <=> $rank[$b['status']]) ?: strcmp($a['sku'], $b['sku']);
        });

        return ApiResponse::success(
            $alerts,
            'Daftar peringatan stok minimum berhasil dimuat.',
            200,
            [
                'outlet_id' => $outletId,
                'periode'   => $periode,
                'counts'    => [
                    'kritis'  => count(array_filter($alerts, fn ($a) => $a['status'] === 'KRITIS')),
                    'menipis' => count(array_filter($alerts, fn ($a) => $a['status'] === 'MENIPIS')),
                    'total'   => count($alerts),
                ],
            ]
        );
    }

    /**
     * M11: Reorder suggestions in whole packages (satuan_utuh) based on minimum stock & DOI.
     */
    public function reorderSuggestions(Request $request): JsonResponse
    {
        [$outletId, $periode, $days, $from, $to] = $this->resolveParams($request);
        $targetDoi = max(1.0, (float) $request->input('target_doi', 3));

        $varianceRows = collect(
            $this->varianceService->hitungVariance($outletId, $periode, $days, $from, $to)
        )->keyBy('sku');

        $items = Item::where('is_active', true)->orderBy('sku')->get();
        $suggestions = [];

        foreach ($items as $item) {
            $varRow = $varianceRows->get($item->sku);
            $piCount = ($varRow && ! empty($varRow['has_pi_count'])) ? (float) $varRow['pi_count'] : null;
            $usage = $varRow ? (float) $varRow['usage'] : 0.0;

            $sisaStok = $this->varianceService->resolveEffectiveStock($outletId, $item, $piCount);
            $stokMinimum = (float) $item->stok_minimum;
            $packStandard = (float) $item->pack_standard;
            $rataUsageHarian = $days > 0 ? ($usage / $days) : 0.0;
            $doiHari = $rataUsageHarian > 0 ? round($sisaStok / $rataUsageHarian, 1) : 0.0;

            $needsReorderByMin = $stokMinimum > 0 && $sisaStok <= $stokMinimum;
            $needsReorderByDoi = $rataUsageHarian > 0 && $doiHari < $targetDoi;

            if (! $needsReorderByMin && ! $needsReorderByDoi) {
                continue;
            }

            $targetStok = max($stokMinimum * 1.5, $rataUsageHarian * $targetDoi);
            $kekuranganEcer = max(0.0, round($targetStok - $sisaStok, 4));
            $orderUtuh = $packStandard > 0 ? (int) ceil($kekuranganEcer / $packStandard) : 0;
            if ($orderUtuh === 0 && $needsReorderByMin) {
                $orderUtuh = 1;
            }

            $prioritas = ($sisaStok <= ($stokMinimum * 0.5) || ($rataUsageHarian > 0 && $doiHari < 1.5))
                ? 'TINGGI'
                : 'SEDANG';

            $suggestions[] = [
                'sku'                    => $item->sku,
                'nama_item'              => $item->nama_item,
                'tipe_material'          => $item->tipe_material,
                'sisa_stok'              => round($sisaStok, 4),
                'stok_minimum'           => round($stokMinimum, 4),
                'satuan_ecer'            => $item->satuan_ecer,
                'satuan_utuh'            => $item->satuan_utuh,
                'pack_standard'          => $packStandard,
                'rata_usage_harian'      => round($rataUsageHarian, 2),
                'doi_hari'               => $doiHari,
                'kekurangan_ecer'        => $kekuranganEcer,
                'rekomendasi_order_utuh' => $orderUtuh,
                'estimasi_total_ecer'    => round($orderUtuh * $packStandard, 4),
                'prioritas'              => $prioritas,
            ];
        }

        usort($suggestions, function ($a, $b) {
            $rank = ['TINGGI' => 0, 'SEDANG' => 1];

            return ($rank[$a['prioritas']] <=> $rank[$b['prioritas']]) ?: ($a['doi_hari'] <=> $b['doi_hari']);
        });

        return ApiResponse::success(
            $suggestions,
            'Rekomendasi pemesanan ulang bahan baku berhasil dihitung.',
            200,
            [
                'outlet_id'  => $outletId,
                'periode'    => $periode,
                'target_doi' => $targetDoi,
                'total'      => count($suggestions),
            ]
        );
    }

    /**
     * Read-only stock ledger history per outlet/item.
     */
    public function ledger(Request $request): JsonResponse
    {
        $query = StockLedger::with(['outlet', 'item'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        if ($request->filled('outlet_id')) {
            $query->where('outlet_id', $request->integer('outlet_id'));
        }

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->integer('item_id'));
        }

        if ($request->filled('sku')) {
            $sku = strtoupper($request->string('sku')->toString());
            $query->whereHas('item', fn ($q) => $q->where('sku', $sku));
        }

        if ($request->filled('jenis_mutasi')) {
            $query->where('jenis_mutasi', strtolower($request->string('jenis_mutasi')->toString()));
        }

        if ($request->filled('from')) {
            $query->whereDate('tanggal', '>=', $request->string('from')->toString());
        }

        if ($request->filled('to')) {
            $query->whereDate('tanggal', '<=', $request->string('to')->toString());
        }

        $perPage = min(max($request->integer('per_page', 20), 1), 100);
        $paginator = $query->paginate($perPage);

        $rows = collect($paginator->items())->map(fn (StockLedger $row) => [
            'id'             => (int) $row->id,
            'outlet_id'      => (int) $row->outlet_id,
            'kode_outlet'    => $row->outlet?->kode_outlet,
            'item_id'        => (int) $row->item_id,
            'sku'            => $row->item?->sku,
            'nama_item'      => $row->item?->nama_item,
            'satuan'         => $row->item?->satuan_ecer,
            'tanggal'        => $row->tanggal?->format('Y-m-d'),
            'jenis_mutasi'   => $row->jenis_mutasi,
            'referensi_tipe' => $row->referensi_tipe,
            'referensi_id'   => (int) $row->referensi_id,
            'qty_masuk'      => (float) $row->qty_masuk,
            'qty_keluar'     => (float) $row->qty_keluar,
            'saldo_ecer'     => (float) $row->saldo_ecer,
            'created_at'     => $row->created_at?->toIso8601String(),
        ])->all();

        return ApiResponse::success(
            $rows,
            'Riwayat kartu stok berhasil dimuat.',
            200,
            [
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page'     => $paginator->perPage(),
                    'total'        => $paginator->total(),
                    'total_pages'  => $paginator->lastPage(),
                ],
            ]
        );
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
