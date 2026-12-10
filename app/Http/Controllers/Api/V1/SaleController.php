<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ShiftType;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Sale\StoreSaleRequest;
use App\Http\Resources\V1\PenjualanResource;
use App\Models\Bom;
use App\Models\Menu;
use App\Models\Outlet;
use App\Models\Penjualan;
use App\Models\PenjualanDetail;
use App\Services\ActivityLogService;
use App\Services\Inventory\DocumentNumberService;
use App\Services\Inventory\StockLedgerService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleController extends Controller
{
    public function __construct(
        private readonly DocumentNumberService $docNumber,
        private readonly StockLedgerService $stockLedger,
        private readonly ActivityLogService $activityLog
    ) {}

    /**
     * M05: List sales transactions.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Penjualan::with(['outlet', 'user', 'details.menu'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        if ($request->filled('outlet_id')) {
            $query->where('outlet_id', $request->integer('outlet_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', strtolower($request->string('status')->toString()));
        }

        if ($request->filled('shift')) {
            $query->where('shift', strtolower($request->string('shift')->toString()));
        }

        if ($request->filled('periode')) {
            $this->applyPeriodeFilter($query, $request->string('periode')->toString());
        } else {
            if ($request->filled('from')) {
                $query->whereDate('tanggal', '>=', $request->string('from')->toString());
            }
            if ($request->filled('to')) {
                $query->whereDate('tanggal', '<=', $request->string('to')->toString());
            }
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('no_dokumen', 'like', "%{$search}%")
                  ->orWhere('catatan', 'like', "%{$search}%");
            });
        }

        if (filter_var($request->input('all', false), FILTER_VALIDATE_BOOLEAN)) {
            $sales = PenjualanResource::collection($query->get())->resolve();

            return ApiResponse::success($sales, 'Daftar transaksi penjualan berhasil dimuat.');
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::paginated($paginator, PenjualanResource::class, 'Daftar transaksi penjualan berhasil dimuat.');
    }

    /**
     * M05: Record sales transaction and auto-deduct BOM material usage when posted.
     */
    public function store(StoreSaleRequest $request): JsonResponse
    {
        $data = $request->validated();
        $outlet = Outlet::findOrFail((int) $data['outlet_id']);
        if (! $outlet->is_active) {
            throw ValidationException::withMessages([
                'outlet_id' => ['Outlet tujuan tidak aktif.'],
            ]);
        }

        $resolvedLines = $this->resolveSaleLines($data['items']);
        $status = $data['status'] ?? TransactionStatus::Posted->value;
        $shift = $data['shift'] ?? ShiftType::Pagi->value;

        $penjualan = DB::transaction(function () use ($data, $resolvedLines, $status, $shift, $request) {
            $noDokumen = ! empty($data['no_dokumen'])
                ? $data['no_dokumen']
                : $this->docNumber->generate('t_penjualan', 'SAL', $data['tanggal']);

            $header = Penjualan::create([
                'no_dokumen' => $noDokumen,
                'tanggal'    => $data['tanggal'],
                'outlet_id'  => (int) $data['outlet_id'],
                'user_id'    => $request->user()->id,
                'shift'      => $shift,
                'catatan'    => $data['catatan'] ?? null,
                'status'     => $status,
            ]);

            foreach ($resolvedLines as $line) {
                PenjualanDetail::create([
                    'penjualan_id' => $header->id,
                    'menu_id'      => $line['menu']->id,
                    'qty'          => $line['qty'],
                    'harga_satuan' => $line['harga_satuan'],
                ]);
            }

            if ($status === TransactionStatus::Posted->value) {
                $this->stockLedger->recordSaleUsage($header);
            }

            return $header;
        });

        $penjualan->load(['outlet', 'user', 'details.menu']);

        $this->activityLog->record(
            $request->user(),
            'CREATE',
            'M05',
            "Mencatat penjualan {$penjualan->no_dokumen} ({$penjualan->status}).",
            $request
        );

        return ApiResponse::success(
            (new PenjualanResource($penjualan))->resolve(),
            'Transaksi penjualan berhasil disimpan.',
            201
        );
    }

    /**
     * M05: Show sale detail along with calculated BOM usage breakdown.
     */
    public function show(string $sale): JsonResponse
    {
        $penjualan = $this->findOrFail($sale)->load(['outlet', 'user', 'details.menu']);

        $resource = (new PenjualanResource($penjualan))->resolve();
        $resource['usage_breakdown'] = $this->buildSaleUsageBreakdown($penjualan);

        return ApiResponse::success($resource, 'Detail transaksi penjualan berhasil dimuat.');
    }

    /**
     * M05: Post a draft sale and apply BOM usage to stock ledger.
     */
    public function post(Request $request, string $sale): JsonResponse
    {
        $penjualan = $this->findOrFail($sale);

        if ($penjualan->status !== TransactionStatus::Draft->value) {
            return ApiResponse::error('Hanya transaksi berstatus draft yang dapat diposting.', 409);
        }

        DB::transaction(function () use ($penjualan) {
            $penjualan->update(['status' => TransactionStatus::Posted->value]);
            $this->stockLedger->recordSaleUsage($penjualan);
        });

        $penjualan->load(['outlet', 'user', 'details.menu']);

        $this->activityLog->record(
            $request->user(),
            'POST',
            'M05',
            "Memposting transaksi penjualan {$penjualan->no_dokumen}.",
            $request
        );

        return ApiResponse::success(
            (new PenjualanResource($penjualan))->resolve(),
            'Transaksi penjualan berhasil diposting.'
        );
    }

    /**
     * M05: Void a sale transaction (Supervisor only) and reverse stock ledger if previously posted.
     */
    public function void(Request $request, string $sale): JsonResponse
    {
        $penjualan = $this->findOrFail($sale)->load('details');

        if ($penjualan->status === TransactionStatus::Void->value) {
            return ApiResponse::error('Transaksi penjualan sudah berstatus void.', 409);
        }

        $wasPosted = $penjualan->status === TransactionStatus::Posted->value;

        DB::transaction(function () use ($penjualan, $wasPosted) {
            $penjualan->update(['status' => TransactionStatus::Void->value]);

            if ($wasPosted) {
                $detailIds = $penjualan->details->pluck('id')->all();
                $this->stockLedger->reverseByReferences(
                    't_penjualan_detail',
                    $detailIds,
                    $penjualan->tanggal->format('Y-m-d')
                );
            }
        });

        $penjualan->load(['outlet', 'user', 'details.menu']);

        $this->activityLog->record(
            $request->user(),
            'VOID',
            'M05',
            "Membatalkan (void) transaksi penjualan {$penjualan->no_dokumen}.",
            $request
        );

        return ApiResponse::success(
            (new PenjualanResource($penjualan))->resolve(),
            'Transaksi penjualan berhasil di-void.'
        );
    }

    /**
     * M05: Calculate aggregated BOM material usage across posted sales.
     */
    public function usage(Request $request): JsonResponse
    {
        $query = PenjualanDetail::query()
            ->join('t_penjualan', 't_penjualan_detail.penjualan_id', '=', 't_penjualan.id')
            ->join('t_bom', 't_penjualan_detail.menu_id', '=', 't_bom.menu_id')
            ->join('m_item', 't_bom.item_id', '=', 'm_item.id')
            ->where('t_penjualan.status', TransactionStatus::Posted->value);

        if ($request->filled('outlet_id')) {
            $query->where('t_penjualan.outlet_id', $request->integer('outlet_id'));
        }

        if ($request->filled('periode')) {
            $periode = $request->string('periode')->toString();
            [$start, $end] = $this->resolvePeriodeBounds($periode);
            $query->whereBetween('t_penjualan.tanggal', [$start, $end]);
        } else {
            if ($request->filled('from')) {
                $query->whereDate('t_penjualan.tanggal', '>=', $request->string('from')->toString());
            }
            if ($request->filled('to')) {
                $query->whereDate('t_penjualan.tanggal', '<=', $request->string('to')->toString());
            }
        }

        if ($request->filled('sku')) {
            $query->where('m_item.sku', strtoupper($request->string('sku')->toString()));
        }

        if ($request->filled('tipe_material')) {
            $query->where('m_item.tipe_material', strtoupper($request->string('tipe_material')->toString()));
        }

        $rows = $query
            ->groupBy('m_item.id', 'm_item.sku', 'm_item.nama_item', 'm_item.tipe_material', 'm_item.satuan_ecer', 'm_item.satuan_utuh', 'm_item.pack_standard')
            ->orderBy('m_item.sku')
            ->select([
                'm_item.sku',
                'm_item.nama_item',
                'm_item.tipe_material',
                'm_item.satuan_ecer as satuan',
                'm_item.satuan_utuh',
                'm_item.pack_standard',
                DB::raw('SUM(t_penjualan_detail.qty * t_bom.qty_per_porsi) as total_usage'),
            ])
            ->get()
            ->map(function ($row) {
                $totalUsage = round((float) $row->total_usage, 4);
                $packStd = (float) $row->pack_standard;

                return [
                    'sku'           => $row->sku,
                    'nama_item'     => $row->nama_item,
                    'tipe_material' => $row->tipe_material,
                    'total_usage'   => $totalUsage,
                    'satuan'        => $row->satuan,
                    'satuan_utuh'   => $row->satuan_utuh,
                    'pack_standard' => $packStd,
                    'estimasi_utuh' => $packStd > 0 ? round($totalUsage / $packStd, 2) : 0.0,
                ];
            })
            ->values();

        return ApiResponse::success(
            $rows,
            'Kalkulasi pemakaian bahan (usage) berhasil dihitung.',
            200,
            [
                'filter' => [
                    'outlet_id' => $request->filled('outlet_id') ? $request->integer('outlet_id') : null,
                    'periode'   => $request->input('periode'),
                    'from'      => $request->input('from'),
                    'to'        => $request->input('to'),
                ],
            ]
        );
    }

    private function resolveSaleLines(array $items): array
    {
        $errors = [];
        $resolved = [];

        foreach ($items as $index => $line) {
            $menu = ! empty($line['menu_id'])
                ? Menu::find((int) $line['menu_id'])
                : Menu::where('kode_menu', strtoupper((string) ($line['kode_menu'] ?? '')))->first();

            if (! $menu || ! $menu->is_active) {
                $errors["items.{$index}.kode_menu"] = ['Menu tidak ditemukan atau tidak aktif.'];
                continue;
            }

            $resolved[] = [
                'menu'         => $menu,
                'qty'          => (float) $line['qty'],
                'harga_satuan' => isset($line['harga_satuan']) ? (float) $line['harga_satuan'] : (float) $menu->harga,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $resolved;
    }

    private function buildSaleUsageBreakdown(Penjualan $penjualan): array
    {
        $menuIds = $penjualan->details->pluck('menu_id')->unique()->all();
        $bomsByMenu = Bom::with('item')->whereIn('menu_id', $menuIds)->get()->groupBy('menu_id');

        $aggregated = [];
        foreach ($penjualan->details as $detail) {
            foreach ($bomsByMenu->get($detail->menu_id, collect()) as $bom) {
                $sku = $bom->item->sku;
                $used = (float) $detail->qty * (float) $bom->qty_per_porsi;
                if (! isset($aggregated[$sku])) {
                    $aggregated[$sku] = [
                        'sku'         => $sku,
                        'nama_item'   => $bom->item->nama_item,
                        'total_usage' => 0.0,
                        'satuan'      => $bom->satuan,
                    ];
                }
                $aggregated[$sku]['total_usage'] = round($aggregated[$sku]['total_usage'] + $used, 4);
            }
        }

        ksort($aggregated);

        return array_values($aggregated);
    }

    private function findOrFail(string $identifier): Penjualan
    {
        if (is_numeric($identifier)) {
            return Penjualan::findOrFail((int) $identifier);
        }

        return Penjualan::where('no_dokumen', strtoupper(trim($identifier)))->firstOrFail();
    }

    private function applyPeriodeFilter($query, string $periode): void
    {
        [$start, $end] = $this->resolvePeriodeBounds($periode);
        $query->whereBetween('tanggal', [$start, $end]);
    }

    private function resolvePeriodeBounds(string $periode): array
    {
        try {
            $date = Carbon::createFromFormat('Y-m', $periode)->startOfMonth();

            return [$date->format('Y-m-d'), $date->copy()->endOfMonth()->format('Y-m-d')];
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'periode' => ['Format periode harus YYYY-MM, contoh: 2026-11.'],
            ]);
        }
    }
}
