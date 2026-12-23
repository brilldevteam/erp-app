<?php

use Illuminate\Support\Facades\Route;
use Workdo\HrAdvanced\Http\Controllers\TwoFactorController;

// Two-step sign-in for HR Advanced. These routes are exempt from the EnforceHrTwoFactor middleware (route name hra.two-factor.*).
Route::middleware(['web', 'auth', 'verified', 'PlanModuleCheck:HrAdvanced'])->prefix('hr-advanced/two-factor')->name('hra.two-factor.')->group(function () {
    Route::get('/', [TwoFactorController::class, 'setup'])->name('setup');
    Route::post('/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:20,1')->name('confirm');
    Route::get('/challenge', [TwoFactorController::class, 'challenge'])->name('challenge');
    Route::post('/verify', [TwoFactorController::class, 'verify'])->middleware('throttle:20,1')->name('verify');
    Route::get('/admin', [TwoFactorController::class, 'admin'])->name('admin');
    Route::put('/settings', [TwoFactorController::class, 'settings'])->middleware('throttle:30,1')->name('settings');
    Route::post('/reset', [TwoFactorController::class, 'reset'])->middleware('throttle:30,1')->name('reset');
});
