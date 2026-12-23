<?php

use Illuminate\Support\Facades\Route;
use Workdo\HrAdvanced\Http\Controllers\ReportController;

// HR reports (Release 4). Same middleware group as Routes/exit.php; contracts are in the ReportController docblock.
Route::middleware(['web', 'auth', 'verified', 'PlanModuleCheck:HrAdvanced'])->prefix('hr-advanced')->group(function () {
    Route::prefix('reports')->name('hra.reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/{report}/export', [ReportController::class, 'export'])->where('report', '[a-z_]+')->middleware('throttle:10,1')->name('export');
        Route::get('/{report}', [ReportController::class, 'show'])->where('report', '[a-z_]+')->name('show');
    });
});
