<?php

use Illuminate\Support\Facades\Route;
use Workdo\DoubleEntry\Http\Controllers\AuditTrailController;
use Workdo\DoubleEntry\Http\Controllers\BalanceSheetController;
use Workdo\DoubleEntry\Http\Controllers\LedgerSummaryController;
use Workdo\DoubleEntry\Http\Controllers\ProfitLossController;
use Workdo\DoubleEntry\Http\Controllers\TrialBalanceController;
use Workdo\DoubleEntry\Http\Controllers\ReportController;
use Workdo\DoubleEntry\Http\Controllers\ManualJournalEntryController;
use Workdo\DoubleEntry\Http\Controllers\FinanceReportController;

Route::middleware(['web', 'auth', 'verified', 'PlanModuleCheck:DoubleEntry'])->group(function () {

    Route::prefix('double-entry/balance-sheets')->name('double-entry.balance-sheets.')->group(function () {
        Route::get('/', [BalanceSheetController::class, 'index'])->name('index');
        Route::get('/list', [BalanceSheetController::class, 'list'])->name('list');
        Route::get('/comparisons', [BalanceSheetController::class, 'comparisons'])->name('comparisons');
        Route::post('/', [BalanceSheetController::class, 'store'])->name('store');
        Route::get('/{id}', [BalanceSheetController::class, 'show'])->name('show');
        Route::get('/comparison/print', [BalanceSheetController::class, 'comparisonPrint'])->name('comparison.print');
        Route::get('/comparison/excel', [BalanceSheetController::class, 'comparisonExcel'])->name('comparison.excel');
        Route::get('/{id}/print', [BalanceSheetController::class, 'print'])->name('print');
        Route::get('/{id}/excel', [BalanceSheetController::class, 'excel'])->name('excel');
        Route::post('/{id}/finalize', [BalanceSheetController::class, 'finalize'])->name('finalize');
        Route::post('/{id}/notes', [BalanceSheetController::class, 'addNote'])->name('add-note');
        Route::delete('/{balanceSheetId}/notes/{noteId}', [BalanceSheetController::class, 'deleteNote'])->name('delete-note');
        Route::post('/compare', [BalanceSheetController::class, 'compare'])->name('compare');
        Route::get('/comparison/{id}', [BalanceSheetController::class, 'showComparison'])->name('comparison');
        Route::post('/year-end-close', [BalanceSheetController::class, 'yearEndClose'])->name('year-end-close');
        Route::delete('/{id}', [BalanceSheetController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('double-entry/ledger-summary')->name('double-entry.ledger-summary.')->group(function () {
        Route::get('/', [LedgerSummaryController::class, 'index'])->name('index');
        Route::get('/print', [LedgerSummaryController::class, 'print'])->name('print');
        Route::get('/excel', [LedgerSummaryController::class, 'excel'])->name('excel');
    });

    Route::prefix('double-entry/profit-loss')->name('double-entry.profit-loss.')->group(function () {
        Route::get('/', [ProfitLossController::class, 'index'])->name('index');
        Route::get('/print', [ProfitLossController::class, 'print'])->name('print');
        Route::get('/excel', [ProfitLossController::class, 'excel'])->name('excel');
    });

    Route::prefix('double-entry/trial-balance')->name('double-entry.trial-balance.')->group(function () {
        Route::get('/', [TrialBalanceController::class, 'index'])->name('index');
        Route::get('/print', [TrialBalanceController::class, 'print'])->name('print');
        Route::get('/excel', [TrialBalanceController::class, 'excel'])->name('excel');
    });

    Route::prefix('double-entry/reports')->name('double-entry.reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/general-ledger', [ReportController::class, 'generalLedger'])->name('general-ledger');
        Route::get('/general-ledger/print', [ReportController::class, 'printGeneralLedger'])->name('general-ledger.print');
        Route::get('/general-ledger/excel', [ReportController::class, 'exportGeneralLedger'])->name('general-ledger.excel');
        Route::get('/general-ledger/excel-multi', [ReportController::class, 'exportGeneralLedgerMulti'])->name('general-ledger.excel-multi');
        Route::get('/account-statement', [ReportController::class, 'accountStatement'])->name('account-statement');
        Route::get('/account-statement/print', [ReportController::class, 'printAccountStatement'])->name('account-statement.print');
        Route::get('/account-statement/excel', [ReportController::class, 'exportAccountStatement'])->name('account-statement.excel');
        Route::get('/journal-entry', [ReportController::class, 'journalEntry'])->name('journal-entry');
        Route::get('/journal-entry/options', [ReportController::class, 'journalEntryOptions'])->name('journal-entry.options');
        Route::get('/journal-entry/print', [ReportController::class, 'printJournalEntry'])->name('journal-entry.print');
        Route::get('/journal-entry/excel', [ReportController::class, 'exportJournalEntry'])->name('journal-entry.excel');
        Route::get('/account-balance', [ReportController::class, 'accountBalance'])->name('account-balance');
        Route::get('/account-balance/print', [ReportController::class, 'printAccountBalance'])->name('account-balance.print');
        Route::get('/account-balance/excel', [ReportController::class, 'exportAccountBalance'])->name('account-balance.excel');
        Route::get('/cash-flow', [ReportController::class, 'cashFlow'])->name('cash-flow');
        Route::get('/cash-flow/print', [ReportController::class, 'printCashFlow'])->name('cash-flow.print');
        Route::get('/cash-flow/excel', [ReportController::class, 'exportCashFlow'])->name('cash-flow.excel');
        Route::get('/expense-report', [ReportController::class, 'expenseReport'])->name('expense-report');
        Route::get('/expense-report/print', [ReportController::class, 'printExpenseReport'])->name('expense-report.print');
        Route::get('/expense-report/excel', [ReportController::class, 'exportExpenseReport'])->name('expense-report.excel');

        Route::get('/drill', [FinanceReportController::class, 'drill'])->name('drill');
        Route::get('/drill/journals/{id}', [FinanceReportController::class, 'journal'])->whereNumber('id')->name('drill.journal');
        Route::get('/finance', [FinanceReportController::class, 'catalogue'])->name('finance.catalogue');
        Route::get('/finance/{report}', [FinanceReportController::class, 'show'])->where('report', '[a-z0-9-]+')->name('finance.show');
        Route::get('/finance/{report}/print', [FinanceReportController::class, 'print'])->where('report', '[a-z0-9-]+')->name('finance.print');
        Route::get('/finance/{report}/excel', [FinanceReportController::class, 'excel'])->where('report', '[a-z0-9-]+')->name('finance.excel');
    });

    // Read only: there is no route that changes or deletes an audit record.
    Route::prefix('double-entry/audit-trail')->name('double-entry.audit-trail.')->group(function () {
        Route::get('/', [AuditTrailController::class, 'index'])->name('index');
        Route::get('/list', [AuditTrailController::class, 'list'])->name('list');
        Route::get('/print', [AuditTrailController::class, 'print'])->name('print');
        Route::get('/excel', [AuditTrailController::class, 'excel'])->name('excel');
        Route::get('/{id}', [AuditTrailController::class, 'show'])->whereNumber('id')->name('show');
    });

    Route::prefix('double-entry/ledger-summary/manual-journal-entries')->name('double-entry.manual-journal-entries.')->group(function () {
        Route::get('/create', [ManualJournalEntryController::class, 'create'])->name('create');
        Route::post('/', [ManualJournalEntryController::class, 'store'])->name('store');
        Route::get('/', [ManualJournalEntryController::class, 'index'])->name('index');
        Route::get('/{id}/edit', [ManualJournalEntryController::class, 'edit'])->name('edit');
        Route::get('/{id}', [ManualJournalEntryController::class, 'show'])->name('show');
        Route::put('/{id}', [ManualJournalEntryController::class, 'update'])->name('update');
        Route::delete('/{id}', [ManualJournalEntryController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/post', [ManualJournalEntryController::class, 'post'])->name('post'); 
    });
});
