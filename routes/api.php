<?php

use App\Http\Controllers\Api\V1\ActivityLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\ItemController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\OutletController;
use App\Http\Controllers\Api\V1\ReceiptController;
use App\Http\Controllers\Api\V1\SaleController;
use App\Http\Controllers\Api\V1\StockOpnameController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\TransferController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\VarianceController;
use App\Http\Controllers\Api\V1\WasteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — InvenKopi OMORA v1
|--------------------------------------------------------------------------
| Prefix: /api/v1
| M01–M04: Implementasi penuh (D2-05).
| M05–M08: Implementasi penuh transaksi & kartu stok (D2-06).
| M09–M12: Implementasi penuh stock opname, variance, alert/DOI & dashboard (D2-07).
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

        // M05: Penjualan & Kalkulasi Usage BOM
        Route::get('/sales', [SaleController::class, 'index']);
        Route::get('/sales/{sale}', [SaleController::class, 'show']);
        Route::get('/usage', [SaleController::class, 'usage']);
        Route::middleware('role:supervisor,staff')->group(function () {
            Route::post('/sales', [SaleController::class, 'store']);
            Route::post('/sales/{sale}/post', [SaleController::class, 'post']);
        });
        Route::post('/sales/{sale}/void', [SaleController::class, 'void'])->middleware('role:supervisor');

        // M06: Penerimaan Barang / Receive
        Route::get('/receipts', [ReceiptController::class, 'index']);
        Route::get('/receipts/{receipt}', [ReceiptController::class, 'show']);
        Route::middleware('role:supervisor,staff')->group(function () {
            Route::post('/receipts', [ReceiptController::class, 'store']);
            Route::post('/receipts/{receipt}/post', [ReceiptController::class, 'post']);
        });
        Route::post('/receipts/{receipt}/void', [ReceiptController::class, 'void'])->middleware('role:supervisor');

        // M07: Transfer Stok Antar-Outlet
        Route::get('/transfers', [TransferController::class, 'index']);
        Route::get('/transfers/{transfer}', [TransferController::class, 'show']);
        Route::middleware('role:supervisor,staff')->group(function () {
            Route::post('/transfers', [TransferController::class, 'store']);
            Route::post('/transfers/{transfer}/post', [TransferController::class, 'post']);
        });
        Route::post('/transfers/{transfer}/void', [TransferController::class, 'void'])->middleware('role:supervisor');

        // M08: Waste & Spoilage
        Route::get('/wastes', [WasteController::class, 'index']);
        Route::get('/wastes/{waste}', [WasteController::class, 'show']);
        Route::post('/wastes', [WasteController::class, 'store'])->middleware('role:supervisor,staff');

        // M09: Stock Opname (Form Physical Inventory)
        Route::get('/stock-opnames', [StockOpnameController::class, 'index']);
        Route::get('/stock-opnames/{stockOpname}', [StockOpnameController::class, 'show']);
        Route::middleware('role:supervisor,staff')->group(function () {
            Route::post('/stock-opnames', [StockOpnameController::class, 'store']);
            Route::put('/stock-opnames/{stockOpname}', [StockOpnameController::class, 'update']);
        });
        Route::middleware('role:supervisor')->group(function () {
            Route::post('/stock-opnames/{stockOpname}/approve', [StockOpnameController::class, 'approve']);
            Route::post('/stock-opnames/{stockOpname}/post', [StockOpnameController::class, 'approve']);
            Route::post('/stock-opnames/{stockOpname}/void', [StockOpnameController::class, 'void']);
        });

        // M10–M12: Variance, Inventory Alerts, DOI, Reorder & Dashboard (Owner & Supervisor)
        Route::middleware('role:owner,supervisor')->group(function () {
            Route::get('/variance', [VarianceController::class, 'index']);
            Route::get('/inventory/alerts', [InventoryController::class, 'alerts']);
            Route::get('/inventory/reorder-suggestions', [InventoryController::class, 'reorderSuggestions']);
            Route::get('/inventory/ledger', [InventoryController::class, 'ledger']);
            Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
            Route::get('/reports/export-excel', [DashboardController::class, 'exportExcel']);
            Route::get('/reports/export-pdf', [DashboardController::class, 'exportPdf']);
        });
    });
});
