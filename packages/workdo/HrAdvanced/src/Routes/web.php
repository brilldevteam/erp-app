<?php

use Illuminate\Support\Facades\Route;
use Workdo\HrAdvanced\Http\Controllers\AlertController;
use Workdo\HrAdvanced\Http\Controllers\AuditLogController;
use Workdo\HrAdvanced\Http\Controllers\DocumentController;
use Workdo\HrAdvanced\Http\Controllers\DocumentTypeController;
use Workdo\HrAdvanced\Http\Controllers\EmployeeProfileController;
use Workdo\HrAdvanced\Http\Controllers\EstablishmentController;
use Workdo\HrAdvanced\Http\Controllers\HrDashboardController;
use Workdo\HrAdvanced\Http\Controllers\ImportController;
use Workdo\HrAdvanced\Http\Controllers\LeaveBalanceController;
use Workdo\HrAdvanced\Http\Controllers\LeaveCalendarController;
use Workdo\HrAdvanced\Http\Controllers\LeavePolicyController;
use Workdo\HrAdvanced\Http\Controllers\LeaveRequestController;
use Workdo\HrAdvanced\Http\Controllers\MasterController;
use Workdo\HrAdvanced\Http\Controllers\OnLeaveController;
use Workdo\HrAdvanced\Http\Controllers\PassportCustodyController;
use Workdo\HrAdvanced\Http\Controllers\RejoinController;
use Workdo\HrAdvanced\Http\Controllers\UserEstablishmentController;

Route::middleware(['web', 'auth', 'verified', 'PlanModuleCheck:HrAdvanced'])->prefix('hr-advanced')->name('hra.')->group(function () {

    Route::get('/', [HrDashboardController::class, 'index'])->name('dashboard');

    Route::prefix('establishments')->name('establishments.')->group(function () {
        Route::get('/', [EstablishmentController::class, 'index'])->name('index');
        Route::post('/', [EstablishmentController::class, 'store'])->name('store');
        Route::put('/{establishment}', [EstablishmentController::class, 'update'])->whereNumber('establishment')->name('update');
        Route::delete('/{establishment}', [EstablishmentController::class, 'destroy'])->whereNumber('establishment')->name('destroy');
    });

    Route::prefix('masters')->name('masters.')->group(function () {
        Route::get('/', [MasterController::class, 'index'])->name('index');
        Route::post('/', [MasterController::class, 'store'])->name('store');
        Route::put('/{master}', [MasterController::class, 'update'])->whereNumber('master')->name('update');
        Route::delete('/{master}', [MasterController::class, 'destroy'])->whereNumber('master')->name('destroy');
    });

    Route::prefix('document-types')->name('document-types.')->group(function () {
        Route::get('/', [DocumentTypeController::class, 'index'])->name('index');
        Route::post('/', [DocumentTypeController::class, 'store'])->name('store');
        Route::put('/{documentType}', [DocumentTypeController::class, 'update'])->whereNumber('documentType')->name('update');
        Route::delete('/{documentType}', [DocumentTypeController::class, 'destroy'])->whereNumber('documentType')->name('destroy');
    });

    Route::prefix('employees')->name('employees.')->group(function () {
        Route::get('/', [EmployeeProfileController::class, 'index'])->name('index');
        Route::get('/create', [EmployeeProfileController::class, 'create'])->name('create');
        Route::get('/export', [EmployeeProfileController::class, 'export'])->middleware('throttle:10,1')->name('export');
        Route::post('/', [EmployeeProfileController::class, 'store'])->name('store');
        Route::get('/{employee}', [EmployeeProfileController::class, 'show'])->whereNumber('employee')->name('show');
        Route::get('/{employee}/edit', [EmployeeProfileController::class, 'edit'])->whereNumber('employee')->name('edit');
        Route::put('/{employee}', [EmployeeProfileController::class, 'update'])->whereNumber('employee')->name('update');
        Route::post('/{employee}/salary-history', [EmployeeProfileController::class, 'storeSalaryHistory'])->whereNumber('employee')->name('salary-history.store');
        Route::post('/{employee}/performance-reviews', [EmployeeProfileController::class, 'storePerformanceReview'])->whereNumber('employee')->name('reviews.store');
    });

    Route::prefix('documents')->name('documents.')->group(function () {
        Route::get('/', [DocumentController::class, 'index'])->name('index');
        Route::get('/missing', [DocumentController::class, 'missing'])->name('missing');
        Route::post('/', [DocumentController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::post('/{document}/renew', [DocumentController::class, 'renew'])->whereNumber('document')->middleware('throttle:30,1')->name('renew');
        Route::get('/{document}/download', [DocumentController::class, 'download'])->whereNumber('document')->middleware('throttle:60,1')->name('download');
        Route::delete('/{document}', [DocumentController::class, 'destroy'])->whereNumber('document')->name('destroy');
    });

    Route::prefix('passport-custody')->name('passport.')->group(function () {
        Route::get('/', [PassportCustodyController::class, 'index'])->name('index');
        Route::post('/', [PassportCustodyController::class, 'store'])->name('store');
        Route::get('/{employee}', [PassportCustodyController::class, 'history'])->whereNumber('employee')->name('history');
    });

    Route::get('/alerts', [AlertController::class, 'index'])->name('alerts.index');
    Route::post('/alerts/read', [AlertController::class, 'read'])->name('alerts.read');

    Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit.index');

    Route::prefix('user-establishments')->name('user-establishments.')->group(function () {
        Route::get('/', [UserEstablishmentController::class, 'index'])->name('index');
        Route::put('/{user}', [UserEstablishmentController::class, 'update'])->whereNumber('user')->name('update');
    });

    Route::prefix('import')->name('import.')->group(function () {
        Route::get('/', [ImportController::class, 'index'])->name('index');
        Route::get('/template', [ImportController::class, 'template'])->name('template');
        Route::post('/analyse', [ImportController::class, 'analyse'])->middleware('throttle:10,1')->name('analyse');
        Route::post('/confirm', [ImportController::class, 'confirm'])->middleware('throttle:5,1')->name('confirm');
    });

    // ---- Release 2: Leave ----
    Route::prefix('leave')->name('leave.')->group(function () {
        Route::get('/', [LeaveRequestController::class, 'index'])->name('index');
        Route::get('/create', [LeaveRequestController::class, 'create'])->name('create');
        Route::get('/preview', [LeaveRequestController::class, 'preview'])->middleware('throttle:120,1')->name('preview');
        Route::post('/', [LeaveRequestController::class, 'store'])->middleware('throttle:30,1')->name('store');

        Route::get('/on-leave', [OnLeaveController::class, 'index'])->name('on-leave');
        Route::post('/alerts/read', [OnLeaveController::class, 'read'])->name('alerts.read');
        Route::get('/calendar', [LeaveCalendarController::class, 'index'])->name('calendar');

        Route::prefix('policies')->name('policies.')->group(function () {
            Route::get('/', [LeavePolicyController::class, 'index'])->name('index');
            Route::post('/', [LeavePolicyController::class, 'store'])->name('store');
            Route::put('/{policy}', [LeavePolicyController::class, 'update'])->whereNumber('policy')->name('update');
            Route::delete('/{policy}', [LeavePolicyController::class, 'destroy'])->whereNumber('policy')->name('destroy');
        });

        Route::prefix('balances')->name('balances.')->group(function () {
            Route::get('/', [LeaveBalanceController::class, 'index'])->name('index');
            Route::post('/accrual', [LeaveBalanceController::class, 'accrual'])->middleware('throttle:10,1')->name('accrual');
            Route::get('/{employee}', [LeaveBalanceController::class, 'show'])->whereNumber('employee')->name('show');
            Route::post('/{employee}/adjust', [LeaveBalanceController::class, 'adjust'])->whereNumber('employee')->middleware('throttle:30,1')->name('adjust');
        });

        Route::get('/{leave}', [LeaveRequestController::class, 'show'])->whereNumber('leave')->name('show');
        Route::post('/{leave}/approve', [LeaveRequestController::class, 'approve'])->whereNumber('leave')->middleware('throttle:30,1')->name('approve');
        Route::post('/{leave}/reject', [LeaveRequestController::class, 'reject'])->whereNumber('leave')->middleware('throttle:30,1')->name('reject');
        Route::post('/{leave}/cancel', [LeaveRequestController::class, 'cancel'])->whereNumber('leave')->middleware('throttle:30,1')->name('cancel');
        Route::put('/{leave}/hr', [LeaveRequestController::class, 'updateHr'])->whereNumber('leave')->middleware('throttle:30,1')->name('hr.update');
        Route::post('/{leave}/handover/confirm', [LeaveRequestController::class, 'confirmHandover'])->whereNumber('leave')->name('handover.confirm');
        Route::post('/{leave}/handover-items/{item}/confirm', [LeaveRequestController::class, 'confirmHandoverItem'])->whereNumber(['leave', 'item'])->name('handover-items.confirm');
        Route::get('/{leave}/certificate', [LeaveRequestController::class, 'certificate'])->whereNumber('leave')->middleware('throttle:60,1')->name('certificate');

        Route::get('/{leave}/rejoin', [RejoinController::class, 'form'])->whereNumber('leave')->name('rejoin.form');
        Route::get('/{leave}/rejoin/preview', [RejoinController::class, 'preview'])->whereNumber('leave')->name('rejoin.preview');
        Route::post('/{leave}/rejoin', [RejoinController::class, 'store'])->whereNumber('leave')->middleware('throttle:30,1')->name('rejoin.store');
        Route::put('/{leave}/rejoin/items/{item}', [RejoinController::class, 'item'])->whereNumber('leave')->name('rejoin.item');
    });
});
