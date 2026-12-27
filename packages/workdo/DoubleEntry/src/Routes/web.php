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
use Workdo\DoubleEntry\Http\Controllers\IfrsMappingController;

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
    // Shakir Step 5 stage S1 (PROVISIONAL): statement lines and the manual account mapping.
    Route::prefix('double-entry/ifrs-mapping')->name('double-entry.ifrs-mapping.')->group(function () {
        Route::get('/', [IfrsMappingController::class, 'index'])->name('index');
        Route::put('/switch', [IfrsMappingController::class, 'toggle'])->name('switch');
        Route::post('/lines', [IfrsMappingController::class, 'storeLine'])->name('lines.store');
        Route::post('/lines/starter', [IfrsMappingController::class, 'starter'])->name('lines.starter');
        Route::put('/lines/{line}', [IfrsMappingController::class, 'updateLine'])->whereNumber('line')->name('lines.update');
        Route::delete('/lines/{line}', [IfrsMappingController::class, 'destroyLine'])->whereNumber('line')->name('lines.destroy');
        Route::put('/accounts', [IfrsMappingController::class, 'map'])->name('accounts.map');
    });
    // Shakir Step 5 stage S2 (PROVISIONAL): accrual, prepayment and deferred-revenue schedules. Preview only.
    Route::prefix('double-entry/period-schedules')->name('double-entry.period-schedules.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'toggle'])->name('switch');
        Route::post('/', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'store'])->name('store');
        Route::get('/{schedule}', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'show'])->whereNumber('schedule')->name('show');
        Route::put('/{schedule}', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'update'])->whereNumber('schedule')->name('update');
        Route::post('/{schedule}/cancel', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'cancel'])->whereNumber('schedule')->name('cancel');
    });
    // Shakir Step 5 stage S3 (PROVISIONAL): closing rates for the FX revaluation preview. Nothing is posted.
    Route::prefix('double-entry/gratuity')->name('double-entry.gratuity.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\GratuityPreviewController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\GratuityPreviewController::class, 'toggle'])->name('switch');
        Route::put('/formula', [\Workdo\DoubleEntry\Http\Controllers\GratuityPreviewController::class, 'saveFormula'])->name('formula');
    });
    // Shakir Step 5 stage S6 (PROVISIONAL): pension contribution preview settings. No posting, no payroll change.
    Route::prefix('double-entry/pension')->name('double-entry.pension.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\PensionPreviewController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\PensionPreviewController::class, 'toggle'])->name('switch');
        Route::put('/settings', [\Workdo\DoubleEntry\Http\Controllers\PensionPreviewController::class, 'saveSettings'])->name('settings');
    });
    // Shakir Step 5 stage S7 (PROVISIONAL): read-only WPS reconciliation preview switch. No WPS file, no payroll change.
    Route::prefix('double-entry/wps')->name('double-entry.wps.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\WpsReconciliationController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\WpsReconciliationController::class, 'toggle'])->name('switch');
    });
    // Shakir Step 5 stage S8 (PROVISIONAL): customer credit limits and the read-only over-limit preview switch.
    Route::prefix('double-entry/credit-limits')->name('double-entry.credit-limits.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\CreditLimitController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\CreditLimitController::class, 'toggle'])->name('switch');
        Route::put('/customers/{customer}', [\Workdo\DoubleEntry\Http\Controllers\CreditLimitController::class, 'update'])->name('update');
    });
    // Shakir Step 5 stage S9 (PROVISIONAL): loan register and CWIP projects. Previews only: nothing posts or capitalises.
    Route::prefix('double-entry/loans')->name('double-entry.loans.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'toggle'])->name('switch');
        Route::post('/', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'store'])->name('store');
        Route::get('/{loan}', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'show'])->whereNumber('loan')->name('show');
        Route::put('/{loan}', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'update'])->whereNumber('loan')->name('update');
        Route::post('/{loan}/cancel', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'cancel'])->whereNumber('loan')->name('cancel');
        Route::post('/{loan}/payments', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'storePayment'])->whereNumber('loan')->name('payments.store');
        Route::delete('/payments/{payment}', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'destroyPayment'])->whereNumber('payment')->name('payments.destroy');
    });
    Route::prefix('double-entry/cwip')->name('double-entry.cwip.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\CwipController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\CwipController::class, 'toggle'])->name('switch');
        Route::post('/', [\Workdo\DoubleEntry\Http\Controllers\CwipController::class, 'store'])->name('store');
        Route::get('/{project}', [\Workdo\DoubleEntry\Http\Controllers\CwipController::class, 'show'])->whereNumber('project')->name('show');
        Route::put('/{project}', [\Workdo\DoubleEntry\Http\Controllers\CwipController::class, 'update'])->whereNumber('project')->name('update');
        Route::post('/{project}/cancel', [\Workdo\DoubleEntry\Http\Controllers\CwipController::class, 'cancel'])->whereNumber('project')->name('cancel');
        Route::post('/{project}/costs', [\Workdo\DoubleEntry\Http\Controllers\CwipController::class, 'storeCost'])->whereNumber('project')->name('costs.store');
        Route::delete('/costs/{cost}', [\Workdo\DoubleEntry\Http\Controllers\CwipController::class, 'destroyCost'])->whereNumber('cost')->name('costs.destroy');
    });
    // Shakir Step 5 stage S12 (PROVISIONAL): cash-flow forecast switch and scheduled report emails (preview only, nothing is sent).
    Route::prefix('double-entry/report-schedules')->name('double-entry.report-schedules.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\ReportScheduleController::class, 'index'])->name('index');
        Route::put('/forecast-switch', [\Workdo\DoubleEntry\Http\Controllers\ReportScheduleController::class, 'toggleForecast'])->name('forecast-switch');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\ReportScheduleController::class, 'toggleSchedules'])->name('switch');
        Route::post('/', [\Workdo\DoubleEntry\Http\Controllers\ReportScheduleController::class, 'store'])->name('store');
        Route::put('/{schedule}', [\Workdo\DoubleEntry\Http\Controllers\ReportScheduleController::class, 'update'])->whereNumber('schedule')->name('update');
    });
    // Shakir Step 5 stage S11 (PROVISIONAL): month-end close checklist. Records tasks only; never closes or reopens a month.
    Route::prefix('double-entry/close-checklist')->name('double-entry.close-checklist.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'toggle'])->name('switch');
        Route::post('/tasks', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'storeTask'])->name('tasks.store');
        Route::put('/tasks/{task}', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'updateTask'])->whereNumber('task')->name('tasks.update');
        Route::post('/tasks/{task}/complete', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'complete'])->whereNumber('task')->name('tasks.complete');
        Route::post('/items/{item}/undo', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'undo'])->whereNumber('item')->name('items.undo');
    });
    // Shakir Step 5 stage S10 (PROVISIONAL): read-only group report. Selection and sharing grants only; no eliminations.
    Route::prefix('double-entry/group-reporting')->name('double-entry.group-reporting.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\GroupReportingController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\GroupReportingController::class, 'toggle'])->name('switch');
        Route::put('/companies', [\Workdo\DoubleEntry\Http\Controllers\GroupReportingController::class, 'saveSelection'])->name('companies');
        Route::post('/grants', [\Workdo\DoubleEntry\Http\Controllers\GroupReportingController::class, 'storeGrant'])->middleware('throttle:10,1')->name('grants.store');
        Route::post('/grants/{grant}/revoke', [\Workdo\DoubleEntry\Http\Controllers\GroupReportingController::class, 'revokeGrant'])->whereNumber('grant')->name('grants.revoke');
    });
    Route::prefix('double-entry/expected-credit-loss')->name('double-entry.ecl.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\ExpectedCreditLossController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\ExpectedCreditLossController::class, 'toggle'])->name('switch');
        Route::put('/rates', [\Workdo\DoubleEntry\Http\Controllers\ExpectedCreditLossController::class, 'saveRates'])->name('rates');
    });
    Route::prefix('double-entry/fx-revaluation')->name('double-entry.fx-revaluation.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'toggle'])->name('switch');
        Route::put('/accounts', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'saveAccounts'])->name('accounts');
        Route::post('/rates', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'storeRate'])->name('rates.store');
        Route::delete('/rates/{rate}', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'destroyRate'])->whereNumber('rate')->name('rates.destroy');
        Route::post('/reviews', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'storeReview'])->name('reviews.store');
        Route::delete('/reviews/{review}', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'destroyReview'])->whereNumber('review')->name('reviews.destroy');
    });
});
