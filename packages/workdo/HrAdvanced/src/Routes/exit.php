<?php

use Illuminate\Support\Facades\Route;
use Workdo\HrAdvanced\Http\Controllers\ExitCaseController;
use Workdo\HrAdvanced\Http\Controllers\SettlementController;

// Exit cases and final settlement (Release 4). Same middleware group as Routes/forms.php; contracts are in the controller docblocks.
Route::middleware(['web', 'auth', 'verified', 'PlanModuleCheck:HrAdvanced'])->prefix('hr-advanced')->group(function () {

    Route::prefix('exits')->name('hra.exits.')->group(function () {
        // Static paths first, so they are never mistaken for a {case} id.
        Route::get('/', [ExitCaseController::class, 'index'])->name('index');
        Route::get('/create', [ExitCaseController::class, 'create'])->name('create');
        Route::get('/export', [ExitCaseController::class, 'export'])->middleware('throttle:10,1')->name('export');
        Route::post('/import', [ExitCaseController::class, 'import'])->middleware('throttle:10,1')->name('import');
        Route::post('/absconded', [ExitCaseController::class, 'markAbsconded'])->middleware('throttle:30,1')->name('absconded');
        Route::post('/', [ExitCaseController::class, 'store'])->middleware('throttle:30,1')->name('store');

        Route::get('/{case}', [ExitCaseController::class, 'show'])->whereNumber('case')->name('show');
        Route::put('/{case}', [ExitCaseController::class, 'update'])->whereNumber('case')->middleware('throttle:60,1')->name('update');
        Route::post('/{case}/submit-cancellation', [ExitCaseController::class, 'submitCancellation'])->whereNumber('case')->middleware('throttle:30,1')->name('submit-cancellation');
        Route::post('/{case}/open-clearance', [ExitCaseController::class, 'openClearance'])->whereNumber('case')->middleware('throttle:30,1')->name('open-clearance');
        Route::post('/{case}/found', [ExitCaseController::class, 'found'])->whereNumber('case')->middleware('throttle:30,1')->name('found');
        Route::post('/{case}/close', [ExitCaseController::class, 'close'])->whereNumber('case')->middleware('throttle:30,1')->name('close');
        Route::post('/{case}/cancel', [ExitCaseController::class, 'cancel'])->whereNumber('case')->middleware('throttle:30,1')->name('cancel');
        Route::post('/{case}/tasks', [ExitCaseController::class, 'addTask'])->whereNumber('case')->middleware('throttle:60,1')->name('tasks.store');
        Route::post('/{case}/tasks/{task}/complete', [ExitCaseController::class, 'completeTask'])->whereNumber(['case', 'task'])->middleware('throttle:60,1')->name('tasks.complete');
        Route::post('/{case}/handover', [ExitCaseController::class, 'confirmHandover'])->whereNumber('case')->middleware('throttle:30,1')->name('handover');
        Route::get('/{case}/handover/file', [ExitCaseController::class, 'handoverFile'])->whereNumber('case')->name('handover.file');
    });

    Route::prefix('settlements')->name('hra.settlements.')->group(function () {
        Route::post('/calculate/{case}', [SettlementController::class, 'calculate'])->whereNumber('case')->middleware('throttle:30,1')->name('calculate');

        Route::get('/{settlement}', [SettlementController::class, 'show'])->whereNumber('settlement')->name('show');
        Route::post('/{settlement}/lines', [SettlementController::class, 'addLine'])->whereNumber('settlement')->middleware('throttle:60,1')->name('lines.store');
        Route::put('/{settlement}/lines/{line}', [SettlementController::class, 'updateLine'])->whereNumber(['settlement', 'line'])->middleware('throttle:60,1')->name('lines.update');
        Route::delete('/{settlement}/lines/{line}', [SettlementController::class, 'removeLine'])->whereNumber(['settlement', 'line'])->middleware('throttle:60,1')->name('lines.destroy');
        Route::post('/{settlement}/eos-override', [SettlementController::class, 'overrideEos'])->whereNumber('settlement')->middleware('throttle:30,1')->name('eos-override');
        Route::post('/{settlement}/submit', [SettlementController::class, 'submit'])->whereNumber('settlement')->middleware('throttle:30,1')->name('submit');
        Route::post('/{settlement}/act', [SettlementController::class, 'act'])->whereNumber('settlement')->middleware('throttle:60,1')->name('act');
        Route::post('/{settlement}/post', [SettlementController::class, 'post'])->whereNumber('settlement')->middleware('throttle:30,1')->name('post');
        Route::get('/{settlement}/print', [SettlementController::class, 'print'])->whereNumber('settlement')->name('print');
        Route::get('/{settlement}/pdf', [SettlementController::class, 'pdf'])->whereNumber('settlement')->middleware('throttle:20,1')->name('pdf');
    });
});
