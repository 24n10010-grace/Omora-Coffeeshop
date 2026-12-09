<?php

namespace App\Services\Inventory;

use App\Models\BeginStock;
use App\Models\Bom;
use App\Models\Item;
use App\Models\LogAktivitas;
use App\Models\Menu;
use App\Models\Penerimaan;
use App\Models\PenerimaanDetail;
use App\Models\Penjualan;
use App\Models\PenjualanDetail;
use App\Models\StockOpname;
use App\Models\StockOpnameDetail;
use App\Models\TransferDetail;
use App\Models\Waste;
use Illuminate\Support\Facades\DB;

class VarianceService
{
    /**
     * Hitung analisis variance, DOI, dan rekomendasi order per outlet dan periode.
     * Rumus 100% sesuai sheet "Struktur Data", "Proto BOM", dan "Proto Variance":
     * - Usage = SUM(qty_terjual * qty_per_porsi_bom)
     * - Std. End Stock = MAX(0, Begin + Receive + Trf In - Trf Out - Waste - Usage)
     * - Var. = PI Count - Std. End Stock
     * - % Var. = (Var. / Std. End Stock) * 100
     * - Klasifikasi: No Var. = 0% | Low Var. <= 5% | Medium Var. <= 20% | High Var. > 20%
     * - DOI = PI Count / (Usage / jumlah_hari_periode)
     */
    public function hitungVariance(
        int $outletId = 1,
        string $periode = '2026-11',
        int $jumlahHariPeriode = 7,
        int $targetHariStok = 7
    ): array {
        $items = Item::where('is_active', true)->orderBy('sku')->get();
        $results = [];

        foreach ($items as $item) {
            $beginStock = (float) (BeginStock::where('outlet_id', $outletId)
                ->where('item_id', $item->id)
                ->where('periode', $periode)
                ->value('qty_ecer') ?? 0);

            $receive = (float) (PenerimaanDetail::whereHas('penerimaan', function ($q) use ($outletId) {
                $q->where('outlet_id', $outletId)->where('status', 'posted');
            })->where('item_id', $item->id)->sum('total_ecer') ?? 0);

            $trfIn = (float) (TransferDetail::whereHas('transfer', function ($q) use ($outletId) {
                $q->where('outlet_tujuan_id', $outletId)->where('status', 'posted');
            })->where('item_id', $item->id)->sum('qty_ecer') ?? 0);

            $trfOut = (float) (TransferDetail::whereHas('transfer', function ($q) use ($outletId) {
                $q->where('outlet_asal_id', $outletId)->where('status', 'posted');
            })->where('item_id', $item->id)->sum('qty_ecer') ?? 0);

            $waste = (float) (Waste::where('outlet_id', $outletId)
                ->where('item_id', $item->id)
                ->sum('qty_ecer') ?? 0);

            $usage = (float) (PenjualanDetail::whereHas('penjualan', function ($q) use ($outletId) {
                $q->where('outlet_id', $outletId)->where('status', 'posted');
            })->join('t_bom', 't_penjualan_detail.menu_id', '=', 't_bom.menu_id')
                ->where('t_bom.item_id', $item->id)
                ->sum(DB::raw('t_penjualan_detail.qty * t_bom.qty_per_porsi')) ?? 0);

            $kalkulasiStdEnd = $beginStock + $receive + $trfIn - $trfOut - $waste - $usage;
            $stdEndStock = max(0, $kalkulasiStdEnd);

            $latestPi = StockOpnameDetail::whereHas('stockOpname', function ($q) use ($outletId) {
                $q->where('outlet_id', $outletId)->where('status', 'posted');
            })->where('item_id', $item->id)->latest('id')->first();

            $hasPi = $latestPi !== null;
            $piCount = $hasPi ? (float) $latestPi->total_ecer : 0.0;

            $variance = $piCount - $stdEndStock;
            $persenVariance = $stdEndStock > 0 ? ($variance / $stdEndStock) * 100 : 0.0;
            $absPersen = abs($persenVariance);

            if ($absPersen == 0.0) {
                $status = 'No Var.';
            } elseif ($absPersen <= 5.0) {
                $status = 'Low Var.';
            } elseif ($absPersen <= 20.0) {
                $status = 'Medium Var.';
            } else {
                $status = 'High Var.';
            }

            $rataUsageHarian = $jumlahHariPeriode > 0 ? ($usage / $jumlahHariPeriode) : 0.0;
            $stokAktual = $hasPi ? $piCount : $stdEndStock;
            $doi = $rataUsageHarian > 0 ? ($stokAktual / $rataUsageHarian) : null;

            $stokMinimum = (float) $item->stok_minimum;
            $packStandard = max(1.0, (float) $item->pack_standard);

            // Rekomendasi order berdasarkan kebutuhan target hari atau stok minimum
            $kebutuhanTargetEcer = max($stokMinimum, $rataUsageHarian * $targetHariStok);
            $kekuranganEcer = max(0.0, $kebutuhanTargetEcer - $stokAktual);
            $rekomendasiUtuh = $kekuranganEcer > 0 ? (int) ceil($kekuranganEcer / $packStandard) : 0;

            if ($stokAktual <= $stokMinimum || ($doi !== null && $doi <= 1.5)) {
                $statusStok = 'Kritis';
            } elseif ($stokAktual <= ($stokMinimum * 1.35) || ($doi !== null && $doi <= 3.0)) {
                $statusStok = 'Menipis';
            } else {
                $statusStok = 'Aman';
            }

            $results[] = [
                'item_id'                 => $item->id,
                'sku'                     => $item->sku,
                'nama_item'               => $item->nama_item,
                'tipe_material'           => $item->tipe_material,
                'satuan'                  => $item->satuan_ecer,
                'satuan_utuh'             => $item->satuan_utuh,
                'pack_standard'           => $packStandard,
                'stok_minimum'            => $stokMinimum,
                'begin_stock'             => round($beginStock, 2),
                'receive'                 => round($receive, 2),
                'trf_in'                  => round($trfIn, 2),
                'trf_out'                 => round($trfOut, 2),
                'waste'                   => round($waste, 2),
                'usage'                   => round($usage, 2),
                'std_end_stock'           => round($stdEndStock, 2),
                'pi_count'                => round($piCount, 2),
                'has_pi'                  => $hasPi,
                'sisa_utuh_terakhir'      => $hasPi ? (float) $latestPi->sisa_utuh : 0.0,
                'sisa_ecer_terakhir'      => $hasPi ? (float) $latestPi->sisa_ecer : 0.0,
                'variance'                => round($variance, 2),
                'persen_variance'         => round($persenVariance, 1),
                'status'                  => $status,
                'rata_usage_harian'       => round($rataUsageHarian, 1),
                'doi_hari'                => $doi !== null ? round($doi, 1) : null,
                'status_stok'             => $statusStok,
                'kebutuhan_target_ecer'   => round($kebutuhanTargetEcer, 2),
                'kekurangan_ecer'         => round($kekuranganEcer, 2),
                'rekomendasi_order_utuh'  => $rekomendasiUtuh,
            ];
        }

        return $results;
    }

    /**
     * Ringkasan BOM & Usage per menu dan per bahan (sesuai sheet Proto BOM).
     */
    public function getBomUsageBreakdown(int $outletId = 1): array
    {
        $salesByMenu = PenjualanDetail::whereHas('penjualan', function ($q) use ($outletId) {
            $q->where('outlet_id', $outletId)->where('status', 'posted');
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
                'id'            => $menu->id,
                'kode_menu'     => $menu->kode_menu,
                'nama_menu'     => $menu->nama_menu,
                'kategori'      => $menu->kategori,
                'harga'         => (float) $menu->harga,
                'terjual'       => round($terjual, 2),
                'omzet'         => round($terjual * (float) $menu->harga, 2),
                'jumlah_bahan'  => $menu->boms->count(),
                'resep'         => $menu->boms->map(function (Bom $bom) use ($terjual) {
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
        $varianceRows = $this->hitungVariance($outletId, $periode, $jumlahHariPeriode, $targetHariStok);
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
                'No Var.'     => $counts['no_var']++,
                'Low Var.'    => $counts['low_var']++,
                'Medium Var.' => $counts['medium_var']++,
                'High Var.'   => $counts['high_var']++,
                default       => null,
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
            $q->where('outlet_id', $outletId)->where('status', 'posted');
        })->sum('qty');

        $totalPenerimaanDok = Penerimaan::where('outlet_id', $outletId)->where('status', 'posted')->count();
        $draftOpnameCount = StockOpname::where('outlet_id', $outletId)->where('status', 'draft')->count();
        $latestOpname = StockOpname::with('user')
            ->where('outlet_id', $outletId)
            ->latest('id')
            ->first();

        // Top 5 usage normalized for horizontal chart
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

        // Top menus sold
        $topMenus = collect($bomData['menus'])
            ->sortByDesc('terjual')
            ->take(5)
            ->values()
            ->all();

        $highMediumAlerts = collect($varianceRows)
            ->filter(fn ($r) => in_array($r['status'], ['High Var.', 'Medium Var.'], true))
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
