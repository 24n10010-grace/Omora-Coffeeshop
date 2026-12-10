<?php

namespace App\Services\Inventory;

use App\Enums\MutationType;
use App\Enums\TransactionStatus;
use App\Models\BeginStock;
use App\Models\Bom;
use App\Models\Item;
use App\Models\LogAktivitas;
use App\Models\Menu;
use App\Models\Penerimaan;
use App\Models\PenerimaanDetail;
use App\Models\PenjualanDetail;
use App\Models\StockLedger;
use App\Models\StockOpname;
use App\Models\StockOpnameDetail;
use App\Models\TransferDetail;
use App\Models\Waste;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VarianceService
{
    /**
     * Hitung analisis variance, DOI, dan rekomendasi order per outlet dan periode/rentang tanggal.
     * - Std. End Stock = MAX(0, Begin + Receive + Trf In - Trf Out - Waste - Usage)
     * - Var. = PI Count - Std. End Stock
     *
     * @return array<int, array<string, mixed>>
     */
    public function hitungVariance(
        int $outletId = 1,
        string $periode = '2026-11',
        int $jumlahHariPeriode = 7,
        ?string $fromDate = null,
        ?string $toDate = null,
        int $targetHariStok = 7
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
            $beginStock = (float) (BeginStock::where('outlet_id', $outletId)
                ->where('item_id', $item->id)
                ->where('periode', $resolvedPeriode)
                ->value('qty_ecer') ?? 0);

            $receive = (float) (PenerimaanDetail::whereHas('penerimaan', function ($q) use ($outletId, $startDate, $endDate) {
                $q->where('outlet_id', $outletId)
                    ->where('status', TransactionStatus::Posted->value)
                    ->whereBetween('tanggal', [$startDate, $endDate]);
            })->where('item_id', $item->id)->sum('total_ecer') ?? 0);

            $trfIn = (float) (TransferDetail::whereHas('transfer', function ($q) use ($outletId, $startDate, $endDate) {
                $q->where('outlet_tujuan_id', $outletId)
                    ->where('status', TransactionStatus::Posted->value)
                    ->whereBetween('tanggal', [$startDate, $endDate]);
            })->where('item_id', $item->id)->sum('qty_ecer') ?? 0);

            $trfOut = (float) (TransferDetail::whereHas('transfer', function ($q) use ($outletId, $startDate, $endDate) {
                $q->where('outlet_asal_id', $outletId)
                    ->where('status', TransactionStatus::Posted->value)
                    ->whereBetween('tanggal', [$startDate, $endDate]);
            })->where('item_id', $item->id)->sum('qty_ecer') ?? 0);

            $waste = (float) (Waste::where('outlet_id', $outletId)
                ->where('item_id', $item->id)
                ->whereBetween('tanggal', [$startDate, $endDate])
                ->sum('qty_ecer') ?? 0);

            $usage = (float) (PenjualanDetail::whereHas('penjualan', function ($q) use ($outletId, $startDate, $endDate) {
                $q->where('outlet_id', $outletId)
                    ->where('status', TransactionStatus::Posted->value)
                    ->whereBetween('tanggal', [$startDate, $endDate]);
            })->join('t_bom', 't_penjualan_detail.menu_id', '=', 't_bom.menu_id')
                ->where('t_bom.item_id', $item->id)
                ->sum(DB::raw('t_penjualan_detail.qty * t_bom.qty_per_porsi')) ?? 0);

            $kalkulasiStdEnd = $beginStock + $receive + $trfIn - $trfOut - $waste - $usage;
            $stdEndStock = max(0.0, round($kalkulasiStdEnd, 4));

            // PI Count: stock opname terakhir dalam rentang periode
            $latestPi = StockOpnameDetail::query()
                ->join('t_stock_opname', 't_stock_opname_detail.stock_opname_id', '=', 't_stock_opname.id')
                ->where('t_stock_opname.outlet_id', $outletId)
                ->where('t_stock_opname.status', TransactionStatus::Posted->value)
                ->whereBetween('t_stock_opname.tanggal', [$startDate, $endDate])
                ->where('t_stock_opname_detail.item_id', $item->id)
                ->orderByDesc('t_stock_opname.tanggal')
                ->orderByDesc('t_stock_opname_detail.id')
                ->select('t_stock_opname_detail.*')
                ->first();

            $hasPi = $latestPi !== null;
            $piCount = $hasPi ? (float) $latestPi->total_ecer : 0.0;

            $variance = round($piCount - $stdEndStock, 4);
            if ($stdEndStock > 0) {
                $persenVariance = ($variance / $stdEndStock) * 100;
            } elseif ($piCount > 0) {
                $persenVariance = 100.0;
            } else {
                $persenVariance = 0.0;
            }
            $absPersen = abs($persenVariance);

            if ($absPersen == 0.0) {
                $status = 'No Var';
            } elseif ($absPersen <= 5.0) {
                $status = 'Low Var';
            } elseif ($absPersen <= 20.0) {
                $status = 'Medium Var';
            } else {
                $status = 'High Var';
            }

            $rataUsageHarian = $resolvedDays > 0 ? ($usage / $resolvedDays) : 0.0;
            $doi = $rataUsageHarian > 0 ? ($piCount / $rataUsageHarian) : 0.0;

            // Status stok dan rekomendasi order
            $stokAktual = $hasPi ? $piCount : $stdEndStock;
            $doiStok = $rataUsageHarian > 0 ? ($stokAktual / $rataUsageHarian) : null;
            $stokMinimum = (float) $item->stok_minimum;
            $packStandard = max(1.0, (float) $item->pack_standard);
            $kebutuhanTargetEcer = max($stokMinimum, $rataUsageHarian * $targetHariStok);
            $kekuranganEcer = max(0.0, $kebutuhanTargetEcer - $stokAktual);
            $rekomendasiUtuh = $kekuranganEcer > 0 ? (int) ceil($kekuranganEcer / $packStandard) : 0;

            if ($stokAktual <= $stokMinimum || ($doiStok !== null && $doiStok <= 1.5)) {
                $statusStok = 'Kritis';
            } elseif ($stokAktual <= ($stokMinimum * 1.35) || ($doiStok !== null && $doiStok <= 3.0)) {
                $statusStok = 'Menipis';
            } else {
                $statusStok = 'Aman';
            }

            $results[] = [
                'item_id'                => (int) $item->id,
                'sku'                    => $item->sku,
                'nama_item'              => $item->nama_item,
                'tipe_material'          => $item->tipe_material,
                'satuan'                 => $item->satuan_ecer,
                'satuan_utuh'            => $item->satuan_utuh,
                'pack_standard'          => (float) $item->pack_standard,
                'stok_minimum'           => $stokMinimum,
                'begin_stock'            => round($beginStock, 4),
                'receive'                => round($receive, 4),
                'trf_in'                 => round($trfIn, 4),
                'trf_out'                => round($trfOut, 4),
                'waste'                  => round($waste, 4),
                'usage'                  => round($usage, 4),
                'std_end_stock'          => $stdEndStock,
                'pi_count'               => round($piCount, 4),
                'has_pi_count'           => $hasPi,
                'has_pi'                 => $hasPi,
                'sisa_utuh_terakhir'     => $hasPi ? (float) $latestPi->sisa_utuh : 0.0,
                'sisa_ecer_terakhir'     => $hasPi ? (float) $latestPi->sisa_ecer : 0.0,
                'variance'               => $variance,
                'persen_variance'        => round($persenVariance, 1),
                'status'                 => $status,
                'rata_usage_harian'      => round($rataUsageHarian, 1),
                'doi_hari'               => round($doi, 1),
                'status_stok'            => $statusStok,
                'kebutuhan_target_ecer'  => round($kebutuhanTargetEcer, 2),
                'kekurangan_ecer'        => round($kekuranganEcer, 2),
                'rekomendasi_order_utuh' => $rekomendasiUtuh,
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

    /**
     * Ringkasan BOM & Usage per menu dan per bahan (sesuai sheet Proto BOM).
     */
    public function getBomUsageBreakdown(int $outletId = 1): array
    {
        $salesByMenu = PenjualanDetail::whereHas('penjualan', function ($q) use ($outletId) {
            $q->where('outlet_id', $outletId)->where('status', TransactionStatus::Posted->value);
        })
            ->select('menu_id', DB::raw('SUM(qty) as total_terjual'))
            ->groupBy('menu_id')
            ->pluck('total_terjual', 'menu_id');

        $menus = Menu::with(['boms.item'])
            ->where('is_active', true)
            ->orderBy('kode_menu')
            ->get();

        $menuSummary = [];
        $bomLines = [];

        foreach ($menus as $menu) {
            $terjual = (float) ($salesByMenu[$menu->id] ?? 0);
            $menuSummary[] = [
                'id'           => $menu->id,
                'kode_menu'    => $menu->kode_menu,
                'nama_menu'    => $menu->nama_menu,
                'kategori'     => $menu->kategori,
                'harga'        => (float) $menu->harga,
                'terjual'      => round($terjual, 2),
                'omzet'        => round($terjual * (float) $menu->harga, 2),
                'jumlah_bahan' => $menu->boms->count(),
                'resep'        => $menu->boms->map(function (Bom $bom) use ($terjual) {
                    $usage = $terjual * (float) $bom->qty_per_porsi;
                    return [
                        'bom_id'        => $bom->id,
                        'item_id'       => $bom->item_id,
                        'sku'           => $bom->item?->sku,
                        'nama_item'     => $bom->item?->nama_item,
                        'qty_per_porsi' => (float) $bom->qty_per_porsi,
                        'satuan'        => $bom->satuan,
                        'usage'         => round($usage, 2),
                    ];
                })->values()->all(),
            ];

            foreach ($menu->boms as $bom) {
                $usage = $terjual * (float) $bom->qty_per_porsi;
                $bomLines[] = [
                    'bom_id'        => $bom->id,
                    'menu_id'       => $menu->id,
                    'kode_menu'     => $menu->kode_menu,
                    'nama_menu'     => $menu->nama_menu,
                    'item_id'       => $bom->item_id,
                    'sku'           => $bom->item?->sku,
                    'nama_item'     => $bom->item?->nama_item,
                    'qty_per_porsi' => (float) $bom->qty_per_porsi,
                    'satuan'        => $bom->satuan,
                    'terjual'       => round($terjual, 2),
                    'usage'         => round($usage, 2),
                ];
            }
        }

        return [
            'menus'     => $menuSummary,
            'bom_lines' => $bomLines,
        ];
    }

    /**
     * Ringkasan dashboard M12 berbasis data aktual database.
     */
    public function getDashboardSummary(
        int $outletId = 1,
        string $periode = '2026-11',
        int $jumlahHariPeriode = 7,
        int $targetHariStok = 7
    ): array {
        $varianceRows = $this->hitungVariance($outletId, $periode, $jumlahHariPeriode, null, null, $targetHariStok);
        $bomData = $this->getBomUsageBreakdown($outletId);

        $counts = [
            'no_var'     => 0,
            'low_var'    => 0,
            'medium_var' => 0,
            'high_var'   => 0,
        ];

        $kritisCount = 0;
        $menipisCount = 0;
        $orderCount = 0;

        foreach ($varianceRows as $row) {
            match ($row['status']) {
                'No Var'     => $counts['no_var']++,
                'Low Var'    => $counts['low_var']++,
                'Medium Var' => $counts['medium_var']++,
                'High Var'   => $counts['high_var']++,
                default      => null,
            };

            if ($row['status_stok'] === 'Kritis') {
                $kritisCount++;
            } elseif ($row['status_stok'] === 'Menipis') {
                $menipisCount++;
            }

            if ($row['rekomendasi_order_utuh'] > 0) {
                $orderCount++;
            }
        }

        $totalPorsiTerjual = (float) PenjualanDetail::whereHas('penjualan', function ($q) use ($outletId) {
            $q->where('outlet_id', $outletId)->where('status', TransactionStatus::Posted->value);
        })->sum('qty');

        $totalPenerimaanDok = Penerimaan::where('outlet_id', $outletId)->where('status', TransactionStatus::Posted->value)->count();
        $draftOpnameCount = StockOpname::where('outlet_id', $outletId)->where('status', 'draft')->count();
        $latestOpname = StockOpname::with('user')
            ->where('outlet_id', $outletId)
            ->latest('id')
            ->first();

        $sortedByUsage = collect($varianceRows)->sortByDesc('usage')->take(5)->values();
        $maxUsage = max(1.0, (float) ($sortedByUsage->first()['usage'] ?? 1));
        $topUsage = $sortedByUsage->map(function ($row) use ($maxUsage) {
            return [
                'sku'       => $row['sku'],
                'nama_item' => $row['nama_item'],
                'usage'     => $row['usage'],
                'satuan'    => $row['satuan'],
                'pct'       => round(($row['usage'] / $maxUsage) * 100, 1),
            ];
        })->all();

        $topMenus = collect($bomData['menus'])
            ->sortByDesc('terjual')
            ->take(5)
            ->values()
            ->all();

        $highMediumAlerts = collect($varianceRows)
            ->filter(fn ($r) => in_array($r['status'], ['High Var', 'Medium Var'], true))
            ->sortByDesc(fn ($r) => abs($r['persen_variance']))
            ->values()
            ->all();

        $lowStockAlerts = collect($varianceRows)
            ->filter(fn ($r) => in_array($r['status_stok'], ['Kritis', 'Menipis'], true))
            ->sortBy(fn ($r) => $r['doi_hari'] ?? 999)
            ->values()
            ->all();

        $recentLogs = LogAktivitas::with('user')
            ->latest('id')
            ->take(8)
            ->get()
            ->map(fn ($log) => [
                'id'         => $log->id,
                'user'       => $log->user?->nama_lengkap ?? 'Sistem',
                'role'       => $log->user?->role ?? 'system',
                'aksi'       => $log->aksi,
                'modul'      => $log->modul,
                'keterangan' => $log->keterangan,
                'created_at' => $log->created_at?->format('d M Y, H:i') ?? '-',
            ])->all();

        return [
            'kpi' => [
                'total_sku'          => count($varianceRows),
                'total_porsi'        => round($totalPorsiTerjual, 0),
                'penerimaan_count'   => $totalPenerimaanDok,
                'high_var_count'     => $counts['high_var'],
                'medium_var_count'   => $counts['medium_var'],
                'stok_kritis_count'  => $kritisCount,
                'stok_menipis_count' => $menipisCount,
                'perlu_order_count'  => $orderCount,
                'draft_opname_count' => $draftOpnameCount,
            ],
            'variance_counts'    => $counts,
            'top_usage'          => $topUsage,
            'top_menus'          => $topMenus,
            'high_medium_alerts' => $highMediumAlerts,
            'low_stock_alerts'   => $lowStockAlerts,
            'latest_opname'      => $latestOpname ? [
                'no_dokumen' => $latestOpname->no_dokumen,
                'tanggal'    => $latestOpname->tanggal?->format('d M Y'),
                'status'     => $latestOpname->status,
                'petugas'    => $latestOpname->user?->nama_lengkap ?? '-',
            ] : null,
            'recent_logs'        => $recentLogs,
        ];
    }
}
