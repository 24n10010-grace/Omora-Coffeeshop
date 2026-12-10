<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Supplier\StoreSupplierRequest;
use App\Http\Requests\Api\V1\Supplier\UpdateSupplierRequest;
use App\Http\Resources\V1\SupplierResource;
use App\Models\Supplier;
use App\Services\ActivityLogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog
    ) {}

    /**
     * M04: List suppliers (filterable by is_active, search).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Supplier::query()->orderBy('kode_supplier');

        if ($request->has('is_active') && $request->input('is_active') !== '') {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('kode_supplier', 'like', "%{$search}%")
                  ->orWhere('nama_supplier', 'like', "%{$search}%")
                  ->orWhere('kontak_person', 'like', "%{$search}%");
            });
        }

        if (filter_var($request->input('all', false), FILTER_VALIDATE_BOOLEAN)) {
            $suppliers = SupplierResource::collection($query->get())->resolve();

            return ApiResponse::success($suppliers, 'Daftar pemasok berhasil dimuat.');
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::paginated($paginator, SupplierResource::class, 'Daftar pemasok berhasil dimuat.');
    }

    /**
     * M04: Create new supplier (Supervisor only).
     */
    public function store(StoreSupplierRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['is_active'] = $data['is_active'] ?? true;

        $supplier = Supplier::create($data);

        $this->activityLog->record(
            $request->user(),
            'CREATE',
            'M04',
            "Menambahkan pemasok {$supplier->kode_supplier} ({$supplier->nama_supplier}).",
            $request
        );

        return ApiResponse::success(
            (new SupplierResource($supplier))->resolve(),
            'Master pemasok berhasil ditambahkan.',
            201
        );
    }

    /**
     * M04: Show supplier detail by ID or kode_supplier.
     */
    public function show(string $supplier): JsonResponse
    {
        $model = $this->findOrFail($supplier);

        return ApiResponse::success(
            (new SupplierResource($model))->resolve(),
            'Detail pemasok berhasil dimuat.'
        );
    }

    /**
     * M04: Update supplier (Supervisor only).
     */
    public function update(UpdateSupplierRequest $request, string $supplier): JsonResponse
    {
        $model = $this->findOrFail($supplier);
        $model->update($request->validated());

        $this->activityLog->record(
            $request->user(),
            'UPDATE',
            'M04',
            "Memperbarui pemasok {$model->kode_supplier} ({$model->nama_supplier}).",
            $request
        );

        return ApiResponse::success(
            (new SupplierResource($model))->resolve(),
            'Data pemasok berhasil diperbarui.'
        );
    }

    /**
     * M04: Soft-disable supplier (Supervisor only).
     */
    public function destroy(Request $request, string $supplier): JsonResponse
    {
        $model = $this->findOrFail($supplier);
        $model->update(['is_active' => false]);

        $this->activityLog->record(
            $request->user(),
            'DEACTIVATE',
            'M04',
            "Menonaktifkan pemasok {$model->kode_supplier} ({$model->nama_supplier}).",
            $request
        );

        return ApiResponse::success(
            (new SupplierResource($model))->resolve(),
            'Pemasok berhasil dinonaktifkan.'
        );
    }

    private function findOrFail(string $identifier): Supplier
    {
        if (is_numeric($identifier)) {
            return Supplier::findOrFail((int) $identifier);
        }

        return Supplier::where('kode_supplier', strtoupper(trim($identifier)))->firstOrFail();
    }
}
