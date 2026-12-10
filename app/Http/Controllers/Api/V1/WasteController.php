<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Waste\StoreWasteRequest;
use App\Http\Resources\V1\WasteResource;
use App\Models\Item;
use App\Models\Outlet;
use App\Models\Waste;
use App\Services\ActivityLogService;
use App\Services\Inventory\DocumentNumberService;
use App\Services\Inventory\StockLedgerService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WasteController extends Controller
{
    public function __construct(
        private readonly DocumentNumberService $docNumber,
        private readonly StockLedgerService $stockLedger,
        private readonly ActivityLogService $activityLog
    ) {}

    /**
     * M08: List waste & spoilage records.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Waste::with(['outlet', 'item', 'user'])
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

        if ($request->filled('alasan')) {
            $alasan = $request->string('alasan')->toString();
            $query->where('alasan', 'like', "%{$alasan}%");
        }

        if ($request->filled('periode')) {
            try {
                $date = Carbon::createFromFormat('Y-m', $request->string('periode')->toString())->startOfMonth();
                $query->whereBetween('tanggal', [$date->format('Y-m-d'), $date->copy()->endOfMonth()->format('Y-m-d')]);
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'periode' => ['Format periode harus YYYY-MM, contoh: 2026-11.'],
                ]);
            }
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
                  ->orWhere('alasan', 'like', "%{$search}%")
                  ->orWhere('catatan', 'like', "%{$search}%");
            });
        }

        if (filter_var($request->input('all', false), FILTER_VALIDATE_BOOLEAN)) {
            $wastes = WasteResource::collection($query->get())->resolve();

            return ApiResponse::success($wastes, 'Riwayat pencatatan waste berhasil dimuat.');
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::paginated($paginator, WasteResource::class, 'Riwayat pencatatan waste berhasil dimuat.');
    }

    /**
     * M08: Record waste/spoilage event and deduct stock ledger.
     */
    public function store(StoreWasteRequest $request): JsonResponse
    {
        $data = $request->validated();

        $outlet = Outlet::findOrFail((int) $data['outlet_id']);
        if (! $outlet->is_active) {
            throw ValidationException::withMessages([
                'outlet_id' => ['Outlet tidak aktif.'],
            ]);
        }

        $item = ! empty($data['item_id'])
            ? Item::find((int) $data['item_id'])
            : Item::where('sku', strtoupper((string) ($data['sku'] ?? '')))->first();

        if (! $item || ! $item->is_active) {
            throw ValidationException::withMessages([
                'sku' => ['Material tidak ditemukan atau tidak aktif.'],
            ]);
        }

        $waste = DB::transaction(function () use ($data, $item, $request) {
            $noDokumen = ! empty($data['no_dokumen'])
                ? $data['no_dokumen']
                : $this->docNumber->generate('t_waste', 'WST', $data['tanggal']);

            $record = Waste::create([
                'no_dokumen' => $noDokumen,
                'tanggal'    => $data['tanggal'],
                'outlet_id'  => (int) $data['outlet_id'],
                'item_id'    => $item->id,
                'user_id'    => $request->user()->id,
                'qty_ecer'   => (float) $data['qty_ecer'],
                'alasan'     => $data['alasan'],
                'catatan'    => $data['catatan'] ?? null,
            ]);

            $this->stockLedger->recordWaste($record);

            return $record;
        });

        $waste->load(['outlet', 'item', 'user']);

        $this->activityLog->record(
            $request->user(),
            'CREATE',
            'M08',
            "Mencatat waste {$waste->no_dokumen} ({$item->sku}: {$waste->qty_ecer} {$item->satuan_ecer}).",
            $request
        );

        return ApiResponse::success(
            (new WasteResource($waste))->resolve(),
            'Pencatatan waste bahan baku berhasil disimpan.',
            201
        );
    }

    /**
     * M08: Show waste detail by ID or no_dokumen.
     */
    public function show(string $waste): JsonResponse
    {
        $record = $this->findOrFail($waste)->load(['outlet', 'item', 'user']);

        return ApiResponse::success(
            (new WasteResource($record))->resolve(),
            'Detail pencatatan waste berhasil dimuat.'
        );
    }

    private function findOrFail(string $identifier): Waste
    {
        if (is_numeric($identifier)) {
            return Waste::findOrFail((int) $identifier);
        }

        return Waste::where('no_dokumen', strtoupper(trim($identifier)))->firstOrFail();
    }
}
