<?php

use Illuminate\Support\Facades\Route;
use Workdo\HrAdvanced\Http\Controllers\FormRequestController;
use Workdo\HrAdvanced\Http\Controllers\FormTemplateController;
use Workdo\HrAdvanced\Http\Controllers\SignatureController;

// HR forms (Release 3). Same middleware group as Routes/web.php; contracts are in the controller docblocks.
Route::middleware(['web', 'auth', 'verified', 'PlanModuleCheck:HrAdvanced'])->prefix('hr-advanced/forms')->name('hra.forms.')->group(function () {

    // Static paths first, so they are never mistaken for a {form} id.
    Route::prefix('templates')->name('templates.')->group(function () {
        Route::get('/', [FormTemplateController::class, 'index'])->name('index');
        Route::get('/{template}/edit', [FormTemplateController::class, 'edit'])->whereNumber('template')->name('edit');
        Route::put('/{template}', [FormTemplateController::class, 'update'])->whereNumber('template')->middleware('throttle:30,1')->name('update');
        Route::post('/{template}/publish', [FormTemplateController::class, 'publish'])->whereNumber('template')->middleware('throttle:20,1')->name('publish');
    });

    Route::prefix('signature')->group(function () {
        Route::get('/', [SignatureController::class, 'show'])->name('signature');
        Route::get('/image', [SignatureController::class, 'image'])->name('signature.image');
        Route::post('/', [SignatureController::class, 'save'])->middleware('throttle:20,1')->name('signature.save');
        Route::delete('/', [SignatureController::class, 'destroy'])->middleware('throttle:20,1')->name('signature.destroy');
    });

    Route::get('/create', [FormRequestController::class, 'create'])->name('create');
    Route::get('/lookup', [FormRequestController::class, 'lookup'])->middleware('throttle:60,1')->name('lookup');
    Route::post('/bulk', [FormRequestController::class, 'bulk'])->middleware('throttle:10,1')->name('bulk');
    Route::get('/blank/{template}/print', [FormRequestController::class, 'blankPrint'])->where('template', '[a-z0-9_]+')->name('blank.print');
    Route::get('/blank/{template}/pdf', [FormRequestController::class, 'blankPdf'])->where('template', '[a-z0-9_]+')->middleware('throttle:20,1')->name('blank.pdf');

    Route::get('/', [FormRequestController::class, 'index'])->name('index');
    Route::post('/', [FormRequestController::class, 'store'])->middleware('throttle:30,1')->name('store');

    Route::get('/{form}', [FormRequestController::class, 'show'])->whereNumber('form')->name('show');
    Route::put('/{form}', [FormRequestController::class, 'update'])->whereNumber('form')->middleware('throttle:60,1')->name('update');
    Route::post('/{form}/submit', [FormRequestController::class, 'submit'])->whereNumber('form')->middleware('throttle:30,1')->name('submit');
    Route::post('/{form}/act', [FormRequestController::class, 'act'])->whereNumber('form')->middleware('throttle:60,1')->name('act');
    Route::post('/{form}/cancel', [FormRequestController::class, 'cancel'])->whereNumber('form')->middleware('throttle:30,1')->name('cancel');
    Route::post('/{form}/attachments', [FormRequestController::class, 'attach'])->whereNumber('form')->middleware('throttle:30,1')->name('attach');
    Route::get('/{form}/attachments/{attachment}', [FormRequestController::class, 'attachment'])->whereNumber(['form', 'attachment'])->name('attachment');
    Route::get('/{form}/signatures/{signature}/image', [FormRequestController::class, 'signatureImage'])->whereNumber(['form', 'signature'])->name('signatures.image');
    Route::get('/{form}/print', [FormRequestController::class, 'print'])->whereNumber('form')->name('print');
    Route::get('/{form}/pdf', [FormRequestController::class, 'pdf'])->whereNumber('form')->middleware('throttle:20,1')->name('pdf');
});
