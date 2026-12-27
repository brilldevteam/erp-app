<?php

use Illuminate\Support\Facades\Route;
use Workdo\ProductService\Http\Controllers\DashboardController;
use Workdo\ProductService\Http\Controllers\ProductServiceItemController;
use Workdo\ProductService\Http\Controllers\SystemSetupController;
use Workdo\ProductService\Http\Controllers\CategoryController;
use Workdo\ProductService\Http\Controllers\TaxController;
use Workdo\ProductService\Http\Controllers\UnitController;
use Workdo\ProductService\Http\Controllers\WarehouseStockController;
use Workdo\ProductService\Http\Controllers\RecipeController;
use Workdo\ProductService\Http\Controllers\StockMovementController;
use Workdo\ProductService\Http\Controllers\StockCountController;
use Workdo\ProductService\Http\Controllers\StockOpeningController;

Route::middleware(['web', 'auth', 'verified', 'PlanModuleCheck:ProductService'])->group(function () {

    Route::get('product-service/dashboard', [\Workdo\ProductService\Http\Controllers\InventoryDashboardController::class, 'index'])->name('product-service.dashboard');

    foreach (['products' => 'product', 'services' => 'service'] as $path => $catalogType) {
        Route::prefix("product-service/{$path}")->name("product-service.{$path}.")->group(function () use ($catalogType) {
            Route::get('/', [ProductServiceItemController::class, 'index'])->defaults('catalogType', $catalogType)->name('index');
            Route::get('/create', [ProductServiceItemController::class, 'create'])->defaults('catalogType', $catalogType)->name('create');
            Route::post('/', [ProductServiceItemController::class, 'store'])->defaults('catalogType', $catalogType)->name('store');
            Route::get('/{item}', [ProductServiceItemController::class, 'show'])->defaults('catalogType', $catalogType)->name('show');
            Route::get('/{item}/edit', [ProductServiceItemController::class, 'edit'])->defaults('catalogType', $catalogType)->name('edit');
            Route::put('/{item}', [ProductServiceItemController::class, 'update'])->defaults('catalogType', $catalogType)->name('update');
            Route::delete('/{item}', [ProductServiceItemController::class, 'destroy'])->defaults('catalogType', $catalogType)->name('destroy');
        });
    }

    Route::prefix('product-service/items')->name('product-service.items.')->group(function () {
        Route::get('/', [ProductServiceItemController::class, 'index'])->name('index');
        Route::get('/create', [ProductServiceItemController::class, 'create'])->name('create');
        Route::post('/', [ProductServiceItemController::class, 'store'])->name('store');
        Route::get('/{item}', [ProductServiceItemController::class, 'show'])->name('show');
        Route::get('/{item}/edit', [ProductServiceItemController::class, 'edit'])->name('edit');
        Route::put('/{item}', [ProductServiceItemController::class, 'update'])->name('update');
        Route::delete('/{item}', [ProductServiceItemController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('product-service/recipes')->name('product-service.recipes.')->group(function () {
        Route::get('/', [RecipeController::class, 'index'])->name('index');
        Route::post('/import', [RecipeController::class, 'import'])->name('import');
        Route::get('/{item}', [RecipeController::class, 'edit'])->name('edit');
        Route::put('/{item}', [RecipeController::class, 'update'])->name('update');
    });

    Route::prefix('product-service/stock')->name('product-service.stock.')->group(function () {
        Route::get('/', [ProductServiceItemController::class, 'stockIndex'])->name('index');
        Route::post('/', [ProductServiceItemController::class, 'stockStore'])->name('store');
        Route::get('/movements', [StockMovementController::class, 'index'])->name('movements');
        Route::post('/adjust', [StockMovementController::class, 'adjust'])->name('adjust');
    });

    // Stock counts (Shakir Part C stage C4, provisional). Settings before {stockCount}.
    Route::prefix('product-service/stock-counts')->name('product-service.stock-counts.')->group(function () {
        Route::get('/', [StockCountController::class, 'index'])->name('index');
        Route::get('/create', [StockCountController::class, 'create'])->name('create');
        Route::post('/', [StockCountController::class, 'store'])->name('store');
        Route::get('/settings', [StockCountController::class, 'settings'])->name('settings');
        Route::put('/settings', [StockCountController::class, 'updateSettings'])->name('settings.update');
        Route::put('/costing-switch', [StockCountController::class, 'costingSwitch'])->name('costing-switch');
        // Finance phase 2 E1d (PROVISIONAL): make the cost history drive cost of sales and reports.
        Route::put('/costing-authoritative', [StockCountController::class, 'costingAuthoritative'])->name('costing-authoritative');
        // Finance phase 2 E1c (PROVISIONAL): opening valuation of stock outside the cost history.
        Route::get('/opening', [StockOpeningController::class, 'index'])->name('opening.index');
        Route::post('/opening', [StockOpeningController::class, 'store'])->name('opening.store');
        Route::put('/opening/account', [StockOpeningController::class, 'account'])->name('opening.account');
        Route::put('/opening/{snapshot}/confirm', [StockOpeningController::class, 'confirm'])->whereNumber('snapshot')->name('opening.confirm');
        Route::post('/opening/{snapshot}/suggestions', [StockOpeningController::class, 'suggestions'])->whereNumber('snapshot')->name('opening.suggestions');
        Route::post('/opening/{snapshot}/unknown', [StockOpeningController::class, 'unknown'])->whereNumber('snapshot')->name('opening.unknown');
        Route::post('/opening/{snapshot}/approve', [StockOpeningController::class, 'approve'])->whereNumber('snapshot')->name('opening.approve');
        Route::post('/opening/{snapshot}/cancel', [StockOpeningController::class, 'cancel'])->whereNumber('snapshot')->name('opening.cancel');
        Route::post('/opening/{snapshot}/difference', [StockOpeningController::class, 'difference'])->whereNumber('snapshot')->name('opening.difference');
        Route::get('/{stockCount}', [StockCountController::class, 'show'])->name('show');
        Route::put('/{stockCount}/counts', [StockCountController::class, 'saveCounts'])->name('counts');
        Route::post('/{stockCount}/submit', [StockCountController::class, 'submit'])->name('submit');
        Route::post('/{stockCount}/recount', [StockCountController::class, 'recount'])->name('recount');
        Route::post('/{stockCount}/approve', [StockCountController::class, 'approve'])->name('approve');
        Route::post('/{stockCount}/reverse', [StockCountController::class, 'reverse'])->name('reverse');
        Route::post('/{stockCount}/cancel', [StockCountController::class, 'cancel'])->name('cancel');
    });

    Route::prefix('product-service/item-categories')->name('product-service.item-categories.')->group(function () {
        Route::get('/', [CategoryController::class, 'index'])->name('index');
        Route::post('/', [CategoryController::class, 'store'])->name('store');
        Route::put('/{itemCategory}', [CategoryController::class, 'update'])->name('update');
        Route::delete('/{itemCategory}', [CategoryController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('product-service/taxes')->name('product-service.taxes.')->group(function () {
        Route::get('/', [TaxController::class, 'index'])->name('index');
        Route::post('/', [TaxController::class, 'store'])->name('store');
        Route::put('/{tax}', [TaxController::class, 'update'])->name('update');
        Route::delete('/{tax}', [TaxController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('product-service/units')->name('product-service.units.')->group(function () {
        Route::get('/', [UnitController::class, 'index'])->name('index');
        Route::post('/', [UnitController::class, 'store'])->name('store');
        Route::put('/{unit}', [UnitController::class, 'update'])->name('update');
        Route::delete('/{unit}', [UnitController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('api/product-service')->name('api.product-service.')->group(function () {
        Route::get('/items', [ProductServiceItemController::class, 'apiIndex'])->name('items.index');
    });
});
