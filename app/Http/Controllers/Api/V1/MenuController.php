<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Menu\StoreMenuRequest;
use App\Http\Requests\Api\V1\Menu\SyncBomRequest;
use App\Http\Requests\Api\V1\Menu\UpdateMenuRequest;
use App\Http\Resources\V1\BomResource;
use App\Http\Resources\V1\MenuResource;
use App\Models\Bom;
use App\Models\Item;
use App\Models\Menu;
use App\Services\ActivityLogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MenuController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog
    ) {}

    /**
     * M03: List master menus (filterable by kategori, is_active, search).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Menu::query()->orderBy('kode_menu');

        if (filter_var($request->input('with_bom', false), FILTER_VALIDATE_BOOLEAN)) {
            $query->with('boms.item');
        }

        if ($request->filled('kategori')) {
            $query->where('kategori', $request->string('kategori')->toString());
        }

        if ($request->has('is_active') && $request->input('is_active') !== '') {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('kode_menu', 'like', "%{$search}%")
                  ->orWhere('nama_menu', 'like', "%{$search}%");
            });
        }

        if (filter_var($request->input('all', false), FILTER_VALIDATE_BOOLEAN)) {
            $menus = MenuResource::collection($query->get())->resolve();

            return ApiResponse::success($menus, 'Daftar master menu berhasil dimuat.');
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::paginated($paginator, MenuResource::class, 'Daftar master menu berhasil dimuat.');
    }

    /**
     * M03: Create new menu with optional initial BOM (Supervisor only).
     */
    public function store(StoreMenuRequest $request): JsonResponse
    {
        $data = $request->validated();
        $bomItems = $data['items'] ?? null;
        unset($data['items']);
        $data['is_active'] = $data['is_active'] ?? true;

        $menu = DB::transaction(function () use ($data, $bomItems) {
            $menu = Menu::create($data);

            if (is_array($bomItems) && $bomItems !== []) {
                $this->applyBomItems($menu, $bomItems);
            }

            return $menu;
        });

        $menu->load('boms.item');

        $this->activityLog->record(
            $request->user(),
            'CREATE',
            'M03',
            "Menambahkan menu {$menu->kode_menu} ({$menu->nama_menu}).",
            $request
        );

        return ApiResponse::success(
            (new MenuResource($menu))->resolve(),
            'Master menu berhasil ditambahkan.',
            201
        );
    }

    /**
     * M03: Show menu detail and its BOM recipe.
     */
    public function show(string $kodeMenu): JsonResponse
    {
        $menu = $this->findByKodeOrFail($kodeMenu)->load('boms.item');

        return ApiResponse::success(
            (new MenuResource($menu))->resolve(),
            'Detail menu berhasil dimuat.'
        );
    }

    /**
     * M03: Update menu metadata (Supervisor only).
     */
    public function update(UpdateMenuRequest $request, string $kodeMenu): JsonResponse
    {
        $menu = $this->findByKodeOrFail($kodeMenu);
        $menu->update($request->validated());
        $menu->load('boms.item');

        $this->activityLog->record(
            $request->user(),
            'UPDATE',
            'M03',
            "Memperbarui menu {$menu->kode_menu} ({$menu->nama_menu}).",
            $request
        );

        return ApiResponse::success(
            (new MenuResource($menu))->resolve(),
            'Data menu berhasil diperbarui.'
        );
    }

    /**
     * M03: Soft-disable menu (Supervisor only).
     */
    public function destroy(Request $request, string $kodeMenu): JsonResponse
    {
        $menu = $this->findByKodeOrFail($kodeMenu);
        $menu->update(['is_active' => false]);

        $this->activityLog->record(
            $request->user(),
            'DEACTIVATE',
            'M03',
            "Menonaktifkan menu {$menu->kode_menu} ({$menu->nama_menu}).",
            $request
        );

        return ApiResponse::success(
            (new MenuResource($menu))->resolve(),
            'Menu berhasil dinonaktifkan.'
        );
    }

    /**
     * M03: Get BOM recipe for a menu.
     */
    public function bom(string $kodeMenu): JsonResponse
    {
        $menu = $this->findByKodeOrFail($kodeMenu)->load('boms.item');

        return ApiResponse::success([
            'kode_menu'   => $menu->kode_menu,
            'nama_menu'   => $menu->nama_menu,
            'kategori'    => $menu->kategori,
            'harga'       => (float) $menu->harga,
            'is_active'   => (bool) $menu->is_active,
            'total_items' => $menu->boms->count(),
            'resep'       => BomResource::collection($menu->boms)->resolve(),
        ], 'Resep BOM menu berhasil dimuat.');
    }

    /**
     * M03: Replace/sync BOM composition for a menu (Supervisor only).
     */
    public function syncBom(SyncBomRequest $request, string $kodeMenu): JsonResponse
    {
        $menu = $this->findByKodeOrFail($kodeMenu);
        $bomItems = $request->validated()['items'];

        DB::transaction(function () use ($menu, $bomItems) {
            $this->applyBomItems($menu, $bomItems);
        });

        $menu->load('boms.item');

        $this->activityLog->record(
            $request->user(),
            'SYNC_BOM',
            'M03',
            "Memperbarui komposisi resep BOM menu {$menu->kode_menu} ({$menu->boms->count()} bahan).",
            $request
        );

        return ApiResponse::success([
            'kode_menu'   => $menu->kode_menu,
            'nama_menu'   => $menu->nama_menu,
            'total_items' => $menu->boms->count(),
            'resep'       => BomResource::collection($menu->boms)->resolve(),
        ], 'Komposisi resep BOM berhasil disimpan.');
    }

    /**
     * Validate and persist BOM lines atomically inside an open transaction.
     */
    private function applyBomItems(Menu $menu, array $bomItems): void
    {
        $skus = array_column($bomItems, 'sku');
        $itemsBySku = Item::whereIn('sku', $skus)->get()->keyBy('sku');
        $errors = [];

        foreach ($bomItems as $index => $line) {
            /** @var Item|null $item */
            $item = $itemsBySku->get($line['sku']);

            if (! $item || ! $item->is_active) {
                $errors["items.{$index}.sku"] = ["Material {$line['sku']} tidak aktif atau tidak ditemukan."];
                continue;
            }

            if (! empty($line['satuan']) && $line['satuan'] !== $item->satuan_ecer) {
                $errors["items.{$index}.satuan"] = [
                    "Satuan bahan {$item->sku} harus sesuai satuan ecer item ({$item->satuan_ecer}).",
                ];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        Bom::where('menu_id', $menu->id)->delete();

        foreach ($bomItems as $line) {
            /** @var Item $item */
            $item = $itemsBySku->get($line['sku']);
            Bom::create([
                'menu_id'       => $menu->id,
                'item_id'       => $item->id,
                'qty_per_porsi' => $line['qty_per_porsi'],
                'satuan'        => $item->satuan_ecer,
            ]);
        }
    }

    private function findByKodeOrFail(string $kodeMenu): Menu
    {
        return Menu::where('kode_menu', strtoupper(trim($kodeMenu)))->firstOrFail();
    }
}
