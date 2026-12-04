<?php

use App\Http\Controllers\Api\V1\ActivityLogController;
use App\Http\Controllers\Api\V1\ApiStubController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ItemController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\OutletController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — InvenKopi OMORA v1
|--------------------------------------------------------------------------
| Prefix: /api/v1
| M01–M04: Implementasi penuh terhubung database & RBAC Sanctum (D2-05).
| M05–M12: Stub sementara sampai implementasi D2-06 & D2-07.
*/

Route::prefix('v1')->group(function () {

    // Health check (publik)
    Route::get('/ping', function () {
        return response()->json([
            'success' => true,
            'data'    => ['status' => 'ok', 'app' => 'InvenKopi OMORA'],
        ]);
    });

    // M01: Login (publik)
    Route::post('/auth/login', [AuthController::class, 'login']);

    // Endpoint terproteksi Sanctum + akun aktif
    Route::middleware(['auth:sanctum', 'role'])->group(function () {

        // M01: Sesi & Profil pengguna aktif (semua role aktif)
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        // M01: Manajemen Pengguna & Log Aktivitas (khusus Owner)
        Route::middleware('role:owner')->group(function () {
            Route::apiResource('users', UserController::class);
            Route::get('/logs', [ActivityLogController::class, 'index']);
        });

        // M02: Master Item / Material (Read: semua role, Write: Supervisor)
        Route::get('/items', [ItemController::class, 'index']);
        Route::get('/items/{sku}', [ItemController::class, 'show']);
        Route::middleware('role:supervisor')->group(function () {
            Route::post('/items', [ItemController::class, 'store']);
            Route::put('/items/{sku}', [ItemController::class, 'update']);
            Route::delete('/items/{sku}', [ItemController::class, 'destroy']);
        });

        // M03: Master Menu & Resep BOM (Read: semua role, Write: Supervisor)
        Route::get('/menus', [MenuController::class, 'index']);
        Route::get('/menus/{kode_menu}', [MenuController::class, 'show']);
        Route::get('/menus/{kode_menu}/bom', [MenuController::class, 'bom']);
        Route::middleware('role:supervisor')->group(function () {
            Route::post('/menus', [MenuController::class, 'store']);
            Route::put('/menus/{kode_menu}', [MenuController::class, 'update']);
            Route::delete('/menus/{kode_menu}', [MenuController::class, 'destroy']);
            Route::put('/menus/{kode_menu}/bom', [MenuController::class, 'syncBom']);
        });

        // M04: Master Outlet & Supplier (Read: semua role, Write: Supervisor)
        Route::get('/outlets', [OutletController::class, 'index']);
        Route::get('/outlets/{outlet}', [OutletController::class, 'show']);
        Route::get('/suppliers', [SupplierController::class, 'index']);
        Route::get('/suppliers/{supplier}', [SupplierController::class, 'show']);
        Route::middleware('role:supervisor')->group(function () {
            Route::post('/outlets', [OutletController::class, 'store']);
            Route::put('/outlets/{outlet}', [OutletController::class, 'update']);
            Route::delete('/outlets/{outlet}', [OutletController::class, 'destroy']);

            Route::post('/suppliers', [SupplierController::class, 'store']);
            Route::put('/suppliers/{supplier}', [SupplierController::class, 'update']);
            Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy']);
        });
    });

    // -------------------------------------------------------------------------
    // Stub sementara M05–M12 (akan diimplementasikan pada D2-06 & D2-07)
    // -------------------------------------------------------------------------
    Route::get('/usage', [ApiStubController::class, 'getUsage']);
    Route::post('/stock-opnames', [ApiStubController::class, 'submitStockOpname']);
    Route::get('/variance', [ApiStubController::class, 'getVariance']);
    Route::get('/inventory/alerts', [ApiStubController::class, 'getStockAlerts']);
    Route::get('/dashboard/summary', [ApiStubController::class, 'getDashboardSummary']);
});
