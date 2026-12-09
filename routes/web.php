<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\InventoryAppController;
use Illuminate\Support\Facades\Route;

// M01: Autentikasi
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Workspace & Operasi M01-M12 (memerlukan login)
Route::middleware('auth')->group(function () {
    Route::get('/', [InventoryAppController::class, 'index'])->name('app.index');

    // Live State & Export
    Route::get('/app-api/state', [InventoryAppController::class, 'state'])->name('app.state');
    Route::get('/reports/variance/export', [InventoryAppController::class, 'exportVarianceCsv'])->name('reports.variance.export');

    // M01: Pengguna (Owner)
    Route::post('/app-api/users', [InventoryAppController::class, 'storeUser']);
    Route::put('/app-api/users/{user}', [InventoryAppController::class, 'updateUser']);
    Route::patch('/app-api/users/{user}/toggle', [InventoryAppController::class, 'toggleUser']);

    // M02: Master Item / Material (Supervisor)
    Route::post('/app-api/items', [InventoryAppController::class, 'storeItem']);
    Route::put('/app-api/items/{item}', [InventoryAppController::class, 'updateItem']);

    // M03: Master Menu & BOM (Supervisor)
    Route::post('/app-api/menus', [InventoryAppController::class, 'storeMenu']);
    Route::put('/app-api/menus/{menu}/bom', [InventoryAppController::class, 'updateMenuBom']);

    // M04: Master Supplier & Outlet (Supervisor)
    Route::post('/app-api/suppliers', [InventoryAppController::class, 'storeSupplier']);
    Route::put('/app-api/suppliers/{supplier}', [InventoryAppController::class, 'updateSupplier']);
    Route::post('/app-api/outlets', [InventoryAppController::class, 'storeOutlet']);
    Route::put('/app-api/outlets/{outlet}', [InventoryAppController::class, 'updateOutlet']);

    // M05-M09: Operasional & Stock Opname
    Route::post('/app-api/penjualan', [InventoryAppController::class, 'storePenjualan']);
    Route::post('/app-api/penerimaan', [InventoryAppController::class, 'storePenerimaan']);
    Route::post('/app-api/transfer', [InventoryAppController::class, 'storeTransfer']);
    Route::post('/app-api/waste', [InventoryAppController::class, 'storeWaste']);
    Route::post('/app-api/stock-opnames', [InventoryAppController::class, 'storeStockOpname']);
    Route::patch('/app-api/stock-opnames/{stockOpname}/approve', [InventoryAppController::class, 'approveStockOpname']);

    // Deep-link URLs untuk semua modul
    Route::get('/{section}', [InventoryAppController::class, 'index'])
        ->where('section', 'dashboard|penjualan|penerimaan|transfer|waste|stock-opname|variance|rekomendasi-order|items|menus-bom|suppliers-outlets|users')
        ->name('app.section');
});
