<?php

namespace App\Services\Inventory;

use App\Enums\MutationType;
use App\Enums\TransactionStatus;
use App\Models\BeginStock;
use App\Models\Item;
use App\Models\PenerimaanDetail;
use App\Models\PenjualanDetail;
use App\Models\StockLedger;
use App\Models\StockOpnameDetail;
use App\Models\TransferDetail;
use App\Models\Waste;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VarianceService
{
    /**
     * Hitung analisis variance inventaris per outlet dan periode/rentang tanggal.
     *
     * @return array<int, array<string, mixed>>
     */
    public function hitungVariance(
        int $outletId = 1,
        string $periode = '2026-11',
        int $jumlahHariPeriode = 7,
        ?string $fromDate = null,
        ?string $toDate = null
    ): array {
        [$startDate, $endDate, $resolvedPeriode, $resolvedDays] = $this->resolveWindow(
            $periode,
            $jumlahHariPeriode,
            $fromDate,
            $toDate
        );

        $items = Item::where('is_active', true)->orderBy('sku')->get();
        $results = [];

        foreach ($items as $item) {
            // 1. Begin Stock
            $beginStock = (float) (BeginStock::where('outlet_id', $outletId)
                ->where('item_id', $item->id)
                ->where('periode', $resolvedPeriode)
                ->value('qty_ecer') ?? 0);

            // 2. Receive (Penerimaan)
            $receive = (float) (PenerimaanDetail::whereHas('penerimaan', function ($q) use ($outletId, $startDate, $endDate) {
                $q->where('outlet_id', $outletId)
                  ->where('status', TransactionStatus::Posted->value)
                  ->whereBetween('tanggal', [$startDate, $endDate]);
            })->where('item_id', $item->id)->sum('total_ecer') ?? 0);

            // 3. Transfer In
            $trfIn = (float) (TransferDetail::whereHas('transfer', function ($q) use ($outletId, $startDate, $endDate) {
                $q->where('outlet_tujuan_id', $outletId)
                  ->where('status', TransactionStatus::Posted->value)
                  ->whereBetween('tanggal', [$startDate, $endDate]);
            })->where('item_id', $item->id)->sum('qty_ecer') ?? 0);

            // 4. Transfer Out
            $trfOut = (float) (TransferDetail::whereHas('transfer', function ($q) use ($outletId, $startDate, $endDate) {
                $q->where('outlet_asal_id', $outletId)
                  ->where('status', TransactionStatus::Posted->value)
                  ->whereBetween('tanggal', [$startDate, $endDate]);
            })->where('item_id', $item->id)->sum('qty_ecer') ?? 0);

            // 5. Waste
            $waste = (float) (Waste::where('outlet_id', $outletId)
                ->where('item_id', $item->id)
                ->whereBetween('tanggal', [$startDate, $endDate])
                ->sum('qty_ecer') ?? 0);

            // 6. Usage = SUM(qty_terjual_menu * qty_per_porsi_bom)
            $usage = (float) (PenjualanDetail::whereHas('penjualan', function ($q) use ($outletId, $startDate, $endDate) {
                $q->where('outlet_id', $outletId)
                  ->where('status', TransactionStatus::Posted->value)
                  ->whereBetween('tanggal', [$startDate, $endDate]);
            })->join('t_bom', 't_penjualan_detail.menu_id', '=', 't_bom.menu_id')
              ->where('t_bom.item_id', $item->id)
              ->sum(DB::raw('t_penjualan_detail.qty * t_bom.qty_per_porsi')) ?? 0);

            // 7. Std. End Stock = MAKS(0; Begin + Receive + TrfIn - TrfOut - Waste - Usage)
            $kalkulasiStdEnd = $beginStock + $receive + $trfIn - $trfOut - $waste - $usage;
            $stdEndStock = max(0.0, round($kalkulasiStdEnd, 4));

            // 8. PI Count (Hasil Stock Opname terakhir dalam rentang periode)
            $latestOpnameDetail = StockOpnameDetail::query()
                ->join('t_stock_opname', 't_stock_opname_detail.stock_opname_id', '=', 't_stock_opname.id')
                ->where('t_stock_opname.outlet_id', $outletId)
                ->where('t_stock_opname.status', TransactionStatus::Posted->value)
                ->whereBetween('t_stock_opname.tanggal', [$startDate, $endDate])
                ->where('t_stock_opname_detail.item_id', $item->id)
                ->orderByDesc('t_stock_opname.tanggal')
                ->orderByDesc('t_stock_opname_detail.id')
                ->select('t_stock_opname_detail.total_ecer')
                ->first();

            $hasPiCount = $latestOpnameDetail !== null;
            $piCount = $hasPiCount ? (float) $latestOpnameDetail->total_ecer : 0.0;

            // 9. Variance & % Variance
            $variance = round($piCount - $stdEndStock, 4);
            if ($stdEndStock > 0) {
                $persenVariance = ($variance / $stdEndStock) * 100;
            } elseif ($piCount > 0) {
                $persenVariance = 100.0;
            } else {
                $persenVariance = 0.0;
            }
            $absPersen = abs($persenVariance);

            // 10. Klasifikasi Variance
            if ($absPersen == 0.0) {
                $status = 'No Var';
            } elseif ($absPersen <= 5.0) {
                $status = 'Low Var';
            } elseif ($absPersen <= 20.0) {
                $status = 'Medium Var';
            } else {
                $status = 'High Var';
            }

            // 11. Days of Inventory (DOI) = PI Count / Rata-rata Usage Harian
            $rataUsageHarian = $resolvedDays > 0 ? ($usage / $resolvedDays) : 0.0;
            $doi = $rataUsageHarian > 0 ? ($piCount / $rataUsageHarian) : 0.0;

            $results[] = [
                'item_id'         => (int) $item->id,
                'sku'             => $item->sku,
                'nama_item'       => $item->nama_item,
                'tipe_material'   => $item->tipe_material,
                'satuan'          => $item->satuan_ecer,
                'satuan_utuh'     => $item->satuan_utuh,
                'pack_standard'   => (float) $item->pack_standard,
                'stok_minimum'    => (float) $item->stok_minimum,
                'begin_stock'     => round($beginStock, 4),
                'receive'         => round($receive, 4),
                'trf_in'          => round($trfIn, 4),
                'trf_out'         => round($trfOut, 4),
                'waste'           => round($waste, 4),
                'usage'           => round($usage, 4),
                'std_end_stock'   => $stdEndStock,
                'pi_count'        => round($piCount, 4),
                'has_pi_count'    => $hasPiCount,
                'variance'        => $variance,
                'persen_variance' => round($persenVariance, 2),
                'status'          => $status,
                'doi_hari'        => round($doi, 1),
            ];
        }

        return $results;
    }

    /**
     * Resolve effective current stock (ecer) for an item in an outlet.
     */
    public function resolveEffectiveStock(int $outletId, Item $item, ?float $fallbackPiCount = null): float
    {
        $hasNonBeginLedger = StockLedger::where('outlet_id', $outletId)
            ->where('item_id', $item->id)
            ->where('jenis_mutasi', '!=', MutationType::BeginStock->value)
            ->exists();

        if ($hasNonBeginLedger) {
            $latest = StockLedger::where('outlet_id', $outletId)
                ->where('item_id', $item->id)
                ->orderByDesc('id')
                ->value('saldo_ecer');

            return $latest !== null ? max(0.0, (float) $latest) : 0.0;
        }

        if ($fallbackPiCount !== null) {
            return max(0.0, $fallbackPiCount);
        }

        $latestOpname = StockOpnameDetail::query()
            ->join('t_stock_opname', 't_stock_opname_detail.stock_opname_id', '=', 't_stock_opname.id')
            ->where('t_stock_opname.outlet_id', $outletId)
            ->where('t_stock_opname.status', TransactionStatus::Posted->value)
            ->where('t_stock_opname_detail.item_id', $item->id)
            ->orderByDesc('t_stock_opname.tanggal')
            ->orderByDesc('t_stock_opname_detail.id')
            ->value('t_stock_opname_detail.total_ecer');

        if ($latestOpname !== null) {
            return max(0.0, (float) $latestOpname);
        }

        $latest = StockLedger::where('outlet_id', $outletId)
            ->where('item_id', $item->id)
            ->orderByDesc('id')
            ->value('saldo_ecer');

        return $latest !== null ? max(0.0, (float) $latest) : 0.0;
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: int}
     */
    public function resolveWindow(
        string $periode = '2026-11',
        int $jumlahHariPeriode = 7,
        ?string $fromDate = null,
        ?string $toDate = null
    ): array {
        if ($fromDate !== null || $toDate !== null) {
            try {
                if ($fromDate !== null && $toDate !== null) {
                    $from = Carbon::parse($fromDate)->startOfDay();
                    $to = Carbon::parse($toDate)->startOfDay();
                } elseif ($fromDate !== null) {
                    $from = Carbon::parse($fromDate)->startOfDay();
                    $to = $from->copy()->endOfMonth()->startOfDay();
                } else {
                    $to = Carbon::parse($toDate)->startOfDay();
                    $from = $to->copy()->startOfMonth()->startOfDay();
                }
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'from' => ['Format tanggal from/to harus valid (YYYY-MM-DD).'],
                ]);
            }

            if ($from->gt($to)) {
                throw ValidationException::withMessages([
                    'from' => ['Tanggal awal (from) tidak boleh melebihi tanggal akhir (to).'],
                ]);
            }

            $days = $jumlahHariPeriode > 0 ? $jumlahHariPeriode : max(1, (int) $from->diffInDays($to) + 1);

            return [$from->format('Y-m-d'), $to->format('Y-m-d'), $from->format('Y-m'), $days];
        }

        try {
            $monthStart = Carbon::createFromFormat('Y-m', $periode)->startOfMonth();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'periode' => ['Format periode harus YYYY-MM, contoh: 2026-11.'],
            ]);
        }

        return [
            $monthStart->format('Y-m-d'),
            $monthStart->copy()->endOfMonth()->format('Y-m-d'),
            $periode,
            max(1, $jumlahHariPeriode),
        ];
    }
}
