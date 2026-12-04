<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Outlet\StoreOutletRequest;
use App\Http\Requests\Api\V1\Outlet\UpdateOutletRequest;
use App\Http\Resources\V1\OutletResource;
use App\Models\Outlet;
use App\Services\ActivityLogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OutletController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog
    ) {}

    /**
     * M04: List outlets (filterable by is_active, search).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Outlet::query()->orderBy('kode_outlet');

        if ($request->has('is_active') && $request->input('is_active') !== '') {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('kode_outlet', 'like', "%{$search}%")
                  ->orWhere('nama_outlet', 'like', "%{$search}%")
                  ->orWhere('alamat', 'like', "%{$search}%");
            });
        }

        if (filter_var($request->input('all', false), FILTER_VALIDATE_BOOLEAN)) {
            $outlets = OutletResource::collection($query->get())->resolve();

            return ApiResponse::success($outlets, 'Daftar outlet berhasil dimuat.');
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::paginated($paginator, OutletResource::class, 'Daftar outlet berhasil dimuat.');
    }

    /**
     * M04: Create new outlet (Supervisor only).
     */
    public function store(StoreOutletRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['is_active'] = $data['is_active'] ?? true;

        $outlet = Outlet::create($data);

        $this->activityLog->record(
            $request->user(),
            'CREATE',
            'M04',
            "Menambahkan outlet {$outlet->kode_outlet} ({$outlet->nama_outlet}).",
            $request
        );

        return ApiResponse::success(
            (new OutletResource($outlet))->resolve(),
            'Master outlet berhasil ditambahkan.',
            201
        );
    }

    /**
     * M04: Show outlet detail by ID or kode_outlet.
     */
    public function show(string $outlet): JsonResponse
    {
        $model = $this->findOrFail($outlet);

        return ApiResponse::success(
            (new OutletResource($model))->resolve(),
            'Detail outlet berhasil dimuat.'
        );
    }

    /**
     * M04: Update outlet (Supervisor only).
     */
    public function update(UpdateOutletRequest $request, string $outlet): JsonResponse
    {
        $model = $this->findOrFail($outlet);
        $model->update($request->validated());

        $this->activityLog->record(
            $request->user(),
            'UPDATE',
            'M04',
            "Memperbarui outlet {$model->kode_outlet} ({$model->nama_outlet}).",
            $request
        );

        return ApiResponse::success(
            (new OutletResource($model))->resolve(),
            'Data outlet berhasil diperbarui.'
        );
    }

    /**
     * M04: Soft-disable outlet (Supervisor only).
     */
    public function destroy(Request $request, string $outlet): JsonResponse
    {
        $model = $this->findOrFail($outlet);
        $model->update(['is_active' => false]);

        $this->activityLog->record(
            $request->user(),
            'DEACTIVATE',
            'M04',
            "Menonaktifkan outlet {$model->kode_outlet} ({$model->nama_outlet}).",
            $request
        );

        return ApiResponse::success(
            (new OutletResource($model))->resolve(),
            'Outlet berhasil dinonaktifkan.'
        );
    }

    private function findOrFail(string $identifier): Outlet
    {
        if (is_numeric($identifier)) {
            return Outlet::findOrFail((int) $identifier);
        }

        return Outlet::where('kode_outlet', strtoupper(trim($identifier)))->firstOrFail();
    }
}
