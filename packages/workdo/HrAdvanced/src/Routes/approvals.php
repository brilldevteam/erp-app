<?php

use Illuminate\Support\Facades\Route;
use Workdo\HrAdvanced\Http\Controllers\ApprovalChainController;
use Workdo\HrAdvanced\Http\Controllers\ApprovalDelegationController;
use Workdo\HrAdvanced\Http\Controllers\ApprovalInboxController;
use Workdo\HrAdvanced\Http\Controllers\ApprovalRequestController;
use Workdo\HrAdvanced\Http\Controllers\ApprovalSettingsController;

// Release 3 approval engine. Inbox and delegations need no permission (a user only sees what is theirs); monitor,
// chains and settings are permission-gated inside the controllers.
Route::middleware(['web', 'auth', 'verified', 'PlanModuleCheck:HrAdvanced'])->prefix('hr-advanced')->name('hra.')->group(function () {
    Route::prefix('approvals')->name('approvals.')->group(function () {
        Route::get('/', [ApprovalInboxController::class, 'index'])->name('inbox');
        Route::post('/notifications/read', [ApprovalInboxController::class, 'markRead'])->middleware('throttle:60,1')->name('notifications.read');

        Route::get('/requests', [ApprovalRequestController::class, 'index'])->name('requests');
        Route::get('/requests/{approvalRequest}/timeline', [ApprovalRequestController::class, 'timeline'])->whereNumber('approvalRequest')->middleware('throttle:120,1')->name('timeline');

        Route::get('/chains', [ApprovalChainController::class, 'index'])->name('chains.index');
        Route::get('/chains/{chain}', [ApprovalChainController::class, 'edit'])->whereNumber('chain')->name('chains.edit');
        Route::put('/chains/{chain}', [ApprovalChainController::class, 'update'])->whereNumber('chain')->middleware('throttle:30,1')->name('chains.update');
        Route::post('/chains/{chain}/toggle', [ApprovalChainController::class, 'toggle'])->whereNumber('chain')->middleware('throttle:30,1')->name('chains.toggle');
        Route::post('/chains/{chain}/steps', [ApprovalChainController::class, 'storeStep'])->whereNumber('chain')->middleware('throttle:30,1')->name('chains.steps.store');
        Route::post('/chains/{chain}/steps/reorder', [ApprovalChainController::class, 'reorder'])->whereNumber('chain')->middleware('throttle:30,1')->name('chains.steps.reorder');
        Route::put('/chains/{chain}/steps/{step}', [ApprovalChainController::class, 'updateStep'])->whereNumber(['chain', 'step'])->middleware('throttle:30,1')->name('chains.steps.update');
        Route::delete('/chains/{chain}/steps/{step}', [ApprovalChainController::class, 'destroyStep'])->whereNumber(['chain', 'step'])->middleware('throttle:30,1')->name('chains.steps.destroy');

        Route::get('/settings', [ApprovalSettingsController::class, 'index'])->name('settings');
        Route::put('/settings', [ApprovalSettingsController::class, 'update'])->middleware('throttle:30,1')->name('settings.update');
        Route::put('/settings/department-heads', [ApprovalSettingsController::class, 'heads'])->middleware('throttle:30,1')->name('settings.heads');

        Route::get('/delegations', [ApprovalDelegationController::class, 'index'])->name('delegations');
        Route::post('/delegations', [ApprovalDelegationController::class, 'store'])->middleware('throttle:30,1')->name('delegations.store');
        Route::post('/delegations/{delegation}/revoke', [ApprovalDelegationController::class, 'revoke'])->whereNumber('delegation')->middleware('throttle:30,1')->name('delegations.revoke');
    });
});
