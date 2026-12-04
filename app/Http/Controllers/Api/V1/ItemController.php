<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Item\StoreItemRequest;
use App\Http\Requests\Api\V1\Item\UpdateItemRequest;
use App\Http\Resources\V1\ItemResource;
use App\Models\Item;
use App\Services\ActivityLogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ItemController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog
    ) {}

    /**
     * M02: List master items (filterable by tipe_material, is_active, search).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Item::query()->orderBy('sku');

        $tipe = $request->input('tipe_material', $request->input('tipe'));
        if ($tipe !== null && $tipe !== '') {
            $query->where('tipe_material', strtoupper((string) $tipe));
        }

        if ($request->has('is_active') && $request->input('is_active') !== '') {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('sku', 'like', "%{$search}%")
                  ->orWhere('nama_item', 'like', "%{$search}%");
            });
        }

        if (filter_var($request->input('all', false), FILTER_VALIDATE_BOOLEAN)) {
            $items = ItemResource::collection($query->get())->resolve();

            return ApiResponse::success($items, 'Daftar master material berhasil dimuat.');
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::paginated($paginator, ItemResource::class, 'Daftar master material berhasil dimuat.');
    }

    /**
     * M02: Create new master item (Supervisor only).
     */
    public function store(StoreItemRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['stok_minimum'] = $data['stok_minimum'] ?? 0;
        $data['is_active'] = $data['is_active'] ?? true;

        $item = Item::create($data);

        $this->activityLog->record(
            $request->user(),
            'CREATE',
            'M02',
            "Menambahkan material {$item->sku} ({$item->nama_item}).",
            $request
        );

        return ApiResponse::success(
            (new ItemResource($item))->resolve(),
            'Master material berhasil ditambahkan.',
            201
        );
    }

    /**
     * M02: Show item detail by SKU.
     */
    public function show(string $sku): JsonResponse
    {
        $item = $this->findBySkuOrFail($sku);

        return ApiResponse::success(
            (new ItemResource($item))->resolve(),
            'Detail material berhasil dimuat.'
        );
    }

    /**
     * M02: Update item specification by SKU (Supervisor only).
     */
    public function update(UpdateItemRequest $request, string $sku): JsonResponse
    {
        $item = $this->findBySkuOrFail($sku);
        $data = $request->validated();

        DB::transaction(function () use ($item, $data) {
            $oldSatuanEcer = $item->satuan_ecer;
            $item->update($data);

            if (isset($data['satuan_ecer']) && $data['satuan_ecer'] !== $oldSatuanEcer) {
                $item->boms()->update(['satuan' => $data['satuan_ecer']]);
            }
        });

        $item->refresh();

        $this->activityLog->record(
            $request->user(),
            'UPDATE',
            'M02',
            "Memperbarui material {$item->sku} ({$item->nama_item}).",
            $request
        );

        return ApiResponse::success(
            (new ItemResource($item))->resolve(),
            'Data material berhasil diperbarui.'
        );
    }

    /**
     * M02: Soft-disable item by SKU (Supervisor only).
     */
    public function destroy(Request $request, string $sku): JsonResponse
    {
        $item = $this->findBySkuOrFail($sku);
        $item->update(['is_active' => false]);

        $this->activityLog->record(
            $request->user(),
            'DEACTIVATE',
            'M02',
            "Menonaktifkan material {$item->sku} ({$item->nama_item}).",
            $request
        );

        return ApiResponse::success(
            (new ItemResource($item))->resolve(),
            'Material berhasil dinonaktifkan.'
        );
    }

    private function findBySkuOrFail(string $sku): Item
    {
        return Item::where('sku', strtoupper(trim($sku)))->firstOrFail();
    }
}
