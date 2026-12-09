<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Menu;
use App\Models\User;
use App\Services\Inventory\VarianceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ApiStubController extends Controller
{
    public function __construct(private VarianceService $varianceService) {}

    public function login(Request $request): JsonResponse
    {
        $username = $request->input('username', 'owner_omora');
        $password = $request->input('password', 'password123');
        $user = User::with('outlet')->where('username', $username)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Kredensial tidak valid.',
            ], 401);
        }

        $token = $user->createToken('omora-api')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data'    => [
                'token' => $token,
                'user'  => [
                    'id'           => $user->id,
                    'username'     => $user->username,
                    'nama_lengkap' => $user->nama_lengkap,
                    'role'         => $user->role,
                    'outlet'       => $user->outlet?->nama_outlet ?? 'Semua Outlet',
                ],
            ],
        ], 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Sesi login berhasil diakhiri.',
        ], 200);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user() ?? User::where('username', 'supervisor_omora')->first();

        return response()->json([
            'success' => true,
            'data'    => [
                'id'           => $user?->id,
                'username'     => $user?->username,
                'nama_lengkap' => $user?->nama_lengkap,
                'role'         => $user?->role,
                'outlet_id'    => $user?->outlet_id,
            ],
        ], 200);
    }

    public function getItems(?string $sku = null): JsonResponse
    {
        $query = Item::where('is_active', true)->orderBy('sku');
        if ($sku) {
            $query->where('sku', strtoupper($sku));
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar master material berhasil dimuat.',
            'data'    => $query->get(),
        ], 200);
    }

    public function getMenus(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => Menu::where('is_active', true)->orderBy('kode_menu')->get(),
        ], 200);
    }

    public function getMenuBom(string $kodeMenu): JsonResponse
    {
        $menu = Menu::with('boms.item')->where('kode_menu', strtoupper($kodeMenu))->first();

        if (! $menu) {
            return response()->json(['success' => false, 'message' => 'Menu tidak ditemukan.'], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'kode_menu' => $menu->kode_menu,
                'nama_menu' => $menu->nama_menu,
                'resep'     => $menu->boms->map(fn ($b) => [
                    'sku'           => $b->item?->sku,
                    'nama_item'     => $b->item?->nama_item,
                    'qty_per_porsi' => (float) $b->qty_per_porsi,
                    'satuan'        => $b->satuan,
                ])->values(),
            ],
        ], 200);
    }

    public function getUsage(Request $request): JsonResponse
    {
        $outletId = (int) $request->input('outlet_id', 1);
        $rows = $this->varianceService->hitungVariance($outletId);

        return response()->json([
            'success' => true,
            'periode' => '2026-11 (7 Hari)',
            'data'    => collect($rows)->map(fn ($r) => [
                'sku'         => $r['sku'],
                'nama_item'   => $r['nama_item'],
                'total_usage' => $r['usage'],
                'satuan'      => $r['satuan'],
            ])->values(),
        ], 200);
    }

    public function submitStockOpname(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Stock opname berhasil disimpan.',
            'data'    => [
                'no_dokumen' => 'PI-' . date('Ymd') . '-001',
                'status'     => $request->input('status', 'posted'),
                'tanggal'    => $request->input('tanggal', date('Y-m-d')),
            ],
        ], 201);
    }

    public function getVariance(Request $request): JsonResponse
    {
        $outletId = (int) $request->input('outlet_id', 1);
        $hari = max(1, (int) $request->input('hari_periode', 7));

        return response()->json([
            'success' => true,
            'message' => 'Laporan analisis stock variance periode 2026-11 berhasil dihitung.',
            'data'    => $this->varianceService->hitungVariance($outletId, '2026-11', $hari),
        ], 200);
    }

    public function getStockAlerts(Request $request): JsonResponse
    {
        $outletId = (int) $request->input('outlet_id', 1);
        $summary = $this->varianceService->getDashboardSummary($outletId);

        return response()->json([
            'success' => true,
            'data'    => $summary['low_stock_alerts'],
        ], 200);
    }

    public function getDashboardSummary(Request $request): JsonResponse
    {
        $outletId = (int) $request->input('outlet_id', 1);

        return response()->json([
            'success' => true,
            'data'    => $this->varianceService->getDashboardSummary($outletId),
        ], 200);
    }
}
