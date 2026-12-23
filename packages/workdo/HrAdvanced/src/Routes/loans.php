<?php

use Illuminate\Support\Facades\Route;
use Workdo\HrAdvanced\Http\Controllers\LoanController;
use Workdo\HrAdvanced\Http\Controllers\LoanImportController;
use Workdo\HrAdvanced\Http\Controllers\MoneySettingsController;
use Workdo\HrAdvanced\Http\Controllers\NotificationSettingsController;
use Workdo\HrAdvanced\Http\Controllers\PushController;

// Loans and money settings (Release 4). Same middleware group as Routes/forms.php; contracts are in the controller docblocks.
Route::middleware(['web', 'auth', 'verified', 'PlanModuleCheck:HrAdvanced'])->prefix('hr-advanced')->group(function () {

    Route::prefix('loans')->name('hra.loans.')->group(function () {
        // Static paths first, so they are never mistaken for a {loan} id.
        Route::get('/export', [LoanController::class, 'export'])->middleware('throttle:10,1')->name('export');
        Route::post('/import', [LoanImportController::class, 'analyse'])->middleware('throttle:10,1')->name('import');
        Route::post('/import/confirm', [LoanImportController::class, 'confirm'])->middleware('throttle:5,1')->name('import.confirm');
        Route::get('/employee/{employee}', [LoanController::class, 'employeeSummary'])->whereNumber('employee')->middleware('throttle:60,1')->name('employee');

        Route::get('/', [LoanController::class, 'index'])->name('index');
        Route::get('/{loan}', [LoanController::class, 'show'])->whereNumber('loan')->name('show');
        Route::post('/{loan}/instalments/{instalment}/skip', [LoanController::class, 'skip'])->whereNumber(['loan', 'instalment'])->middleware('throttle:30,1')->name('skip');
        Route::post('/{loan}/instalments/{instalment}/reschedule', [LoanController::class, 'reschedule'])->whereNumber(['loan', 'instalment'])->middleware('throttle:30,1')->name('reschedule');
        Route::post('/{loan}/early-settle', [LoanController::class, 'earlySettle'])->whereNumber('loan')->middleware('throttle:20,1')->name('early-settle');
        Route::post('/{loan}/write-off', [LoanController::class, 'writeOff'])->whereNumber('loan')->middleware('throttle:20,1')->name('write-off');
        Route::post('/{loan}/cancel', [LoanController::class, 'cancel'])->whereNumber('loan')->middleware('throttle:20,1')->name('cancel');
        Route::post('/{loan}/move-to-settlement', [LoanController::class, 'moveToSettlement'])->whereNumber('loan')->middleware('throttle:20,1')->name('move-to-settlement');
    });

    Route::prefix('money-settings')->name('hra.money-settings.')->group(function () {
        Route::get('/', [MoneySettingsController::class, 'index'])->name('index');
        Route::put('/', [MoneySettingsController::class, 'update'])->middleware('throttle:30,1')->name('update');
    });

    // Alert e-mail switches and a test e-mail (same permission as the money settings).
    Route::prefix('notification-settings')->name('hra.notification-settings.')->group(function () {
        Route::get('/', [NotificationSettingsController::class, 'index'])->name('index');
        Route::put('/', [NotificationSettingsController::class, 'update'])->middleware('throttle:30,1')->name('update');
        Route::post('/test', [NotificationSettingsController::class, 'test'])->middleware('throttle:3,1')->name('test');
    });

    // Push notifications on this device: any signed-in member of the company (like the alerts page).
    Route::prefix('push')->name('hra.push.')->group(function () {
        Route::get('/config', [PushController::class, 'config'])->middleware('throttle:60,1')->name('config');
        Route::post('/subscribe', [PushController::class, 'subscribe'])->middleware('throttle:20,1')->name('subscribe');
        Route::delete('/subscribe', [PushController::class, 'unsubscribe'])->middleware('throttle:20,1')->name('unsubscribe');
        Route::post('/test', [PushController::class, 'test'])->middleware('throttle:3,1')->name('test');
    });
});

// The service worker script is public (a service worker is fetched without the page's session on updates); it contains no data.
Route::middleware(['web'])->get('hr-advanced/push-sw.js', [PushController::class, 'worker'])->middleware('throttle:60,1')->name('hra.push.worker');
