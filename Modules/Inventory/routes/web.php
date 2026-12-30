<?php

use Illuminate\Support\Facades\Route;
use Modules\Inventory\Http\Controllers\ItemCategoryController;
use Modules\Inventory\Http\Controllers\ItemController;
use Modules\Inventory\Http\Controllers\UnitController;
use Modules\Inventory\Http\Controllers\WarehouseController;
use Modules\Inventory\Http\Controllers\InventoryDashboardController;
use Modules\Inventory\Http\Controllers\InventorySettingController;
use Modules\Inventory\Http\Controllers\SalesInvoiceController;
use Modules\Inventory\Http\Controllers\StockCountController;
use Modules\Inventory\Http\Controllers\StockMovementController;

Route::middleware(['auth', 'verified'])->group(function () {
    // Store dashboard
    Route::get('inventory-dashboard', [InventoryDashboardController::class, 'index'])
        ->middleware('permission:inventory.dashboard.view')
        ->name('inventory.dashboard');

    // 1. Warehouses (المستودعات والمخازن)
    Route::middleware('permission:inventory.warehouses.view')->group(function () {
        Route::get('warehouses/data', [WarehouseController::class, 'data'])->name('inventory.data');
        Route::get('warehouses', [WarehouseController::class, 'index'])->name('inventory.index');
        Route::get('warehouses/{id}', [WarehouseController::class, 'show'])->name('inventory.show');
    });
    Route::post('warehouses', [WarehouseController::class, 'store'])
        ->middleware('permission:inventory.warehouses.create')
        ->name('inventory.store');
    Route::match(['put', 'patch'], 'warehouses/{id}', [WarehouseController::class, 'update'])
        ->middleware('permission:inventory.warehouses.edit')
        ->name('inventory.update');
    Route::delete('warehouses/{id}', [WarehouseController::class, 'destroy'])
        ->middleware('permission:inventory.warehouses.delete')
        ->name('inventory.destroy');
    Route::patch('warehouses/{warehouse}/toggle-status', [WarehouseController::class, 'toggleStatus'])
        ->middleware('permission:inventory.warehouses.toggle-status')
        ->name('inventory.toggle-status');

    // 2. Item Categories (تصنيفات الأصناف)
    Route::middleware('permission:inventory.categories.view')->group(function () {
        Route::get('item-categories/data', [ItemCategoryController::class, 'data'])->name('inventory.categories.data');
        Route::get('item-categories', [ItemCategoryController::class, 'index'])->name('inventory.categories.index');
        Route::get('item-categories/{id}', [ItemCategoryController::class, 'show'])->name('inventory.categories.show');
    });
    Route::post('item-categories', [ItemCategoryController::class, 'store'])
        ->middleware('permission:inventory.categories.create')
        ->name('inventory.categories.store');
    Route::match(['put', 'patch'], 'item-categories/{id}', [ItemCategoryController::class, 'update'])
        ->middleware('permission:inventory.categories.edit')
        ->name('inventory.categories.update');
    Route::delete('item-categories/{id}', [ItemCategoryController::class, 'destroy'])
        ->middleware('permission:inventory.categories.delete')
        ->name('inventory.categories.destroy');
    Route::patch('item-categories/{id}/toggle-status', [ItemCategoryController::class, 'toggleStatus'])
        ->middleware('permission:inventory.categories.toggle-status')
        ->name('inventory.categories.toggle-status');

    // 3. Units (وحدات القياس)
    Route::middleware('permission:inventory.units.view')->group(function () {
        Route::get('units/data', [UnitController::class, 'data'])->name('inventory.units.data');
        Route::get('units', [UnitController::class, 'index'])->name('inventory.units.index');
        Route::get('units/{id}', [UnitController::class, 'show'])->name('inventory.units.show');
    });
    Route::post('units', [UnitController::class, 'store'])
        ->middleware('permission:inventory.units.create')
        ->name('inventory.units.store');
    Route::match(['put', 'patch'], 'units/{id}', [UnitController::class, 'update'])
        ->middleware('permission:inventory.units.edit')
        ->name('inventory.units.update');
    Route::delete('units/{id}', [UnitController::class, 'destroy'])
        ->middleware('permission:inventory.units.delete')
        ->name('inventory.units.destroy');
    Route::patch('units/{id}/toggle-status', [UnitController::class, 'toggleStatus'])
        ->middleware('permission:inventory.units.toggle-status')
        ->name('inventory.units.toggle-status');

    // 4. Items / Products (الأصناف والمنتجات)
    Route::middleware('permission:inventory.items.view')->group(function () {
        Route::get('items/data', [ItemController::class, 'data'])->name('inventory.items.data');
        Route::get('items', [ItemController::class, 'index'])->name('inventory.items.index');
        Route::get('items/{id}', [ItemController::class, 'show'])->name('inventory.items.show');
    });
    Route::post('items', [ItemController::class, 'store'])
        ->middleware('permission:inventory.items.create')
        ->name('inventory.items.store');
    Route::match(['put', 'patch'], 'items/{id}', [ItemController::class, 'update'])
        ->middleware('permission:inventory.items.edit')
        ->name('inventory.items.update');
    Route::delete('items/{id}', [ItemController::class, 'destroy'])
        ->middleware('permission:inventory.items.delete')
        ->name('inventory.items.destroy');
    Route::patch('items/{id}/toggle-status', [ItemController::class, 'toggleStatus'])
        ->middleware('permission:inventory.items.toggle-status')
        ->name('inventory.items.toggle-status');

    // 5. Suppliers (الموردين)
    Route::prefix('suppliers')->as('inventory.suppliers.')->group(function () {
        Route::get('/data', [\Modules\Inventory\Http\Controllers\SupplierController::class, 'data'])
            ->name('data')->middleware('permission:inventory.suppliers.view');
        Route::get('/', [\Modules\Inventory\Http\Controllers\SupplierController::class, 'index'])
            ->name('index')->middleware('permission:inventory.suppliers.view');
        Route::get('/create', [\Modules\Inventory\Http\Controllers\SupplierController::class, 'create'])
            ->name('create')->middleware('permission:inventory.suppliers.create');
        Route::post('/', [\Modules\Inventory\Http\Controllers\SupplierController::class, 'store'])
            ->name('store')->middleware('permission:inventory.suppliers.create');
        Route::get('/{supplier}/edit', [\Modules\Inventory\Http\Controllers\SupplierController::class, 'edit'])
            ->whereNumber('supplier')->name('edit')->middleware('permission:inventory.suppliers.edit');
        Route::put('/{supplier}', [\Modules\Inventory\Http\Controllers\SupplierController::class, 'update'])
            ->whereNumber('supplier')->name('update')->middleware('permission:inventory.suppliers.edit');
        Route::delete('/{supplier}', [\Modules\Inventory\Http\Controllers\SupplierController::class, 'destroy'])
            ->whereNumber('supplier')->name('destroy')->middleware('permission:inventory.suppliers.delete');
    });

    // 6. Purchase Invoices (فواتير المشتريات)
    Route::prefix('purchases')->as('inventory.purchases.')->group(function () {
        Route::get('/data', [\Modules\Inventory\Http\Controllers\PurchaseInvoiceController::class, 'data'])
            ->name('data')->middleware('permission:inventory.purchases.view');
        Route::get('/', [\Modules\Inventory\Http\Controllers\PurchaseInvoiceController::class, 'index'])
            ->name('index')->middleware('permission:inventory.purchases.view');
        Route::get('/create', [\Modules\Inventory\Http\Controllers\PurchaseInvoiceController::class, 'create'])
            ->name('create')->middleware('permission:inventory.purchases.create');
        Route::post('/', [\Modules\Inventory\Http\Controllers\PurchaseInvoiceController::class, 'store'])
            ->name('store')->middleware('permission:inventory.purchases.create');
        Route::get('/{purchase}', [\Modules\Inventory\Http\Controllers\PurchaseInvoiceController::class, 'show'])
            ->whereNumber('purchase')->name('show')->middleware('permission:inventory.purchases.view');
        Route::post('/{purchase}/pay', [\Modules\Inventory\Http\Controllers\PurchaseInvoiceController::class, 'pay'])
            ->whereNumber('purchase')->name('pay')->middleware('permission:inventory.purchases.pay');
        Route::get('/{purchase}/edit', [\Modules\Inventory\Http\Controllers\PurchaseInvoiceController::class, 'edit'])
            ->whereNumber('purchase')->name('edit')->middleware('permission:inventory.purchases.create');
        Route::put('/{purchase}', [\Modules\Inventory\Http\Controllers\PurchaseInvoiceController::class, 'update'])
            ->whereNumber('purchase')->name('update')->middleware('permission:inventory.purchases.create');
        Route::post('/{purchase}/post', [\Modules\Inventory\Http\Controllers\PurchaseInvoiceController::class, 'post'])
            ->whereNumber('purchase')->name('post')->middleware('permission:inventory.purchases.create');
        Route::delete('/{purchase}', [\Modules\Inventory\Http\Controllers\PurchaseInvoiceController::class, 'destroy'])
            ->whereNumber('purchase')->name('destroy')->middleware('permission:inventory.purchases.create');
    });

    // Sales Invoices (فواتير المبيعات)
    Route::prefix('sales-invoices')->as('inventory.sales.')->controller(SalesInvoiceController::class)->group(function () {
        Route::middleware('permission:inventory.sales.view')->group(function () {
            Route::get('/', 'index')->name('index')->middleware(\Modules\Accounting\Http\Middleware\DefaultToOpenFiscalYear::class);
            Route::get('/{id}', 'show')->whereNumber('id')->name('show');
            Route::get('/{id}/print', 'print')->whereNumber('id')->name('print');
        });
        Route::middleware('permission:inventory.sales.create')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::get('/items', 'items')->name('items');
            Route::get('/students', 'students')->name('students');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}/edit', 'edit')->whereNumber('id')->name('edit');
            Route::put('/{id}', 'update')->whereNumber('id')->name('update');
            Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
        });
        Route::post('/{id}/post', 'post')->whereNumber('id')->name('post')->middleware('permission:inventory.sales.post');
        Route::post('/{id}/cancel', 'cancel')->whereNumber('id')->name('cancel')->middleware('permission:inventory.sales.cancel');
    });

    // 7. Issue and transfer of stock, and 8. stock counts: the same screens with different types
    foreach (['stock-movements' => ['movements', StockMovementController::class], 'stock-counts' => ['counts', StockCountController::class]] as $path => [$name, $controller]) {
        Route::prefix($path)->as("inventory.$name.")->controller($controller)->group(function () use ($name) {
            Route::middleware("permission:inventory.$name.view")->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/data', 'data')->name('data');
                Route::get('/{document}', 'show')->whereNumber('document')->name('show');
                Route::get('/{document}/print', 'print')->whereNumber('document')->name('print');
            });
            Route::middleware("permission:inventory.$name.create")->group(function () use ($name) {
                Route::get('/create', 'create')->name('create');
                Route::get('/items', 'items')->name('items');
                Route::post('/', 'store')->name('store');
                Route::get('/{document}/edit', 'edit')->whereNumber('document')->name('edit');
                Route::put('/{document}', 'update')->whereNumber('document')->name('update');
                Route::delete('/{document}', 'destroy')->whereNumber('document')->name('destroy');

                if ($name === 'counts') {
                    Route::post('/sheet/download', 'downloadSheet')->name('sheet.download');
                    Route::post('/sheet/read', 'readSheet')->name('sheet.read');
                }
            });
            Route::post('/{document}/post', 'post')->whereNumber('document')->name('post')->middleware("permission:inventory.$name.post");
        });
    }

    // 9. Inventory settings (إعدادات المخزون)
    Route::prefix('stock-settings')->as('inventory.stock-settings.')->controller(InventorySettingController::class)->group(function () {
        Route::get('/', 'edit')->name('edit')->middleware('permission:inventory.stock-settings.view');
        Route::middleware('permission:inventory.stock-settings.edit')->group(function () {
            Route::put('/', 'update')->name('update');
            Route::post('/reasons', 'storeReason')->name('reasons.store');
            Route::put('/reasons/{reason}', 'updateReason')->whereNumber('reason')->name('reasons.update');
            Route::delete('/reasons/{reason}', 'destroyReason')->whereNumber('reason')->name('reasons.destroy');
        });
    });
});
