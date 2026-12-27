<?php

use Workdo\Assets\Http\Controllers\AssetController;
use Workdo\Assets\Http\Controllers\AssetDisposalController;
use Workdo\Assets\Http\Controllers\CategoryController;
use Workdo\Assets\Http\Controllers\AssetAssignmentController;
use Workdo\Assets\Http\Controllers\AssetLocationController;
use Workdo\Assets\Http\Controllers\AssetMaintenanceController;
use Workdo\Assets\Http\Controllers\AssetDepreciationController;
use Workdo\Assets\Http\Controllers\FixedAssetRegisterController;

use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'PlanModuleCheck:Assets'])->group(function () {

    Route::prefix('assets/categories')->name('assets.categories.')->group(function () {
        Route::get('/', [CategoryController::class, 'index'])->name('index');
        Route::post('/', [CategoryController::class, 'store'])->name('store');
        Route::put('/{category}', [CategoryController::class, 'update'])->name('update');
        Route::delete('/{category}', [CategoryController::class, 'destroy'])->name('destroy');
    });

    // Fixed Asset Register report (before the assets/{asset} routes).
    Route::get('assets/fixed-asset-register', [FixedAssetRegisterController::class, 'index'])->name('assets.fixed-asset-register.index');
    Route::get('assets/fixed-asset-register/print', [FixedAssetRegisterController::class, 'print'])->name('assets.fixed-asset-register.print');
    Route::get('assets/fixed-asset-register/excel', [FixedAssetRegisterController::class, 'excel'])->name('assets.fixed-asset-register.excel');
    // Finance phase 2 stage C5 (Shakir #38, PROVISIONAL): monthly depreciation journals.
    Route::prefix('assets/depreciation-posting')->name('assets.depreciation-posting.')->group(function () {
        Route::get('/', [\Workdo\Assets\Http\Controllers\DepreciationPostingController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\Assets\Http\Controllers\DepreciationPostingController::class, 'toggle'])->name('switch');
        Route::put('/start', [\Workdo\Assets\Http\Controllers\DepreciationPostingController::class, 'start'])->name('start');
        Route::put('/categories/{category}', [\Workdo\Assets\Http\Controllers\DepreciationPostingController::class, 'accounts'])->name('accounts');
        Route::post('/post', [\Workdo\Assets\Http\Controllers\DepreciationPostingController::class, 'post'])->name('post');
        Route::post('/reverse', [\Workdo\Assets\Http\Controllers\DepreciationPostingController::class, 'reverse'])->name('reverse');
        Route::get('/checks/export', [\Workdo\Assets\Http\Controllers\DepreciationPostingController::class, 'exportChecks'])->name('checks.export');
    });

    Route::prefix('assets')->name('assets.assets.')->group(function () {
        Route::get('/', [AssetController::class, 'index'])->name('index');
        Route::post('/', [AssetController::class, 'store'])->name('store');
        Route::put('/{asset}', [AssetController::class, 'update'])->name('update');
        Route::delete('/{asset}', [AssetController::class, 'destroy'])->name('destroy');
        Route::post('/{asset}/dispose', [AssetDisposalController::class, 'store'])->name('dispose');
        Route::delete('/{asset}/dispose', [AssetDisposalController::class, 'destroy'])->name('undo-disposal');
    });

    Route::prefix('assets/asset-assignments')->name('assets.asset-assignments.')->group(function () {
        Route::get('/', [AssetAssignmentController::class, 'index'])->name('index');
        Route::post('/', [AssetAssignmentController::class, 'store'])->name('store');
        Route::put('/{assetAssignment}', [AssetAssignmentController::class, 'update'])->name('update');
        Route::delete('/{assetAssignment}', [AssetAssignmentController::class, 'destroy'])->name('destroy');
        Route::put('/{assetAssignment}/return', [AssetAssignmentController::class, 'returnAsset'])->name('return');
        Route::get('/available-assets', [AssetAssignmentController::class, 'getAvailableAssets'])->name('available-assets');
        Route::get('/users', [AssetAssignmentController::class, 'getUsers'])->name('users');
    });

    Route::prefix('assets/asset-locations')->name('assets.asset-locations.')->group(function () {
        Route::get('/', [AssetLocationController::class, 'index'])->name('index');
        Route::post('/', [AssetLocationController::class, 'store'])->name('store');
        Route::put('/{assetLocation}', [AssetLocationController::class, 'update'])->name('update');
        Route::delete('/{assetLocation}', [AssetLocationController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('assets/asset-maintenance')->name('assets.asset-maintenance.')->group(function () {
        Route::get('/', [AssetMaintenanceController::class, 'index'])->name('index');
        Route::post('/', [AssetMaintenanceController::class, 'store'])->name('store');
        Route::put('/{assetMaintenance}', [AssetMaintenanceController::class, 'update'])->name('update');
        Route::delete('/{assetMaintenance}', [AssetMaintenanceController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('assets/asset-depreciation')->name('assets.asset-depreciation.')->group(function () {
        Route::get('/', [AssetDepreciationController::class, 'index'])->name('index');
        Route::post('/', [AssetDepreciationController::class, 'store'])->name('store');
        Route::put('/{assetDepreciation}', [AssetDepreciationController::class, 'update'])->name('update');
        Route::delete('/{assetDepreciation}', [AssetDepreciationController::class, 'destroy'])->name('destroy');
    });

});
