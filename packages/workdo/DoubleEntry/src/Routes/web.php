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
        Route::post('/{id}/cancel-reversing', [ManualJournalEntryController::class, 'cancelReversing'])->name('cancel-reversing');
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
        Route::post('/rules', [IfrsMappingController::class, 'storeRule'])->name('rules.store');
        Route::delete('/rules/{rule}', [IfrsMappingController::class, 'destroyRule'])->whereNumber('rule')->name('rules.destroy');
    });
    // Shakir Step 5 stage S2 (PROVISIONAL): accrual, prepayment and deferred-revenue schedules. Preview only.
    Route::prefix('double-entry/period-schedules')->name('double-entry.period-schedules.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'toggle'])->name('switch');
        Route::post('/', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'store'])->name('store');
        Route::get('/{schedule}', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'show'])->whereNumber('schedule')->name('show');
        Route::put('/{schedule}', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'update'])->whereNumber('schedule')->name('update');
        Route::post('/{schedule}/cancel', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'cancel'])->whereNumber('schedule')->name('cancel');
        Route::post('/{schedule}/activate', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'activate'])->whereNumber('schedule')->name('activate');
        Route::post('/{schedule}/settle', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'settle'])->whereNumber('schedule')->name('settle');
        Route::post('/run', [\Workdo\DoubleEntry\Http\Controllers\PeriodScheduleController::class, 'run'])->name('run');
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
    // G3 (PROVISIONAL, Shakir #52): full payroll journal, gratuity and pension accrual runs, WPS file. All switches off.
    Route::prefix('double-entry/payroll-posting')->name('double-entry.payroll-posting.')->group(function () {
        $c = \Workdo\DoubleEntry\Http\Controllers\PayrollPostingController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::put('/switch', [$c, 'toggle'])->name('switch');
        Route::put('/settings', [$c, 'saveSettings'])->name('settings');
        Route::put('/accrual-settings', [$c, 'saveAccrualSettings'])->name('accrual-settings');
        Route::put('/opening', [$c, 'saveOpening'])->name('opening');
        Route::post('/accruals/{kind}/post', [$c, 'post'])->whereIn('kind', ['gratuity', 'pension'])->name('post');
        Route::post('/accruals/{kind}/reverse', [$c, 'reverse'])->whereIn('kind', ['gratuity', 'pension'])->name('reverse');
        Route::put('/wps-settings', [$c, 'saveWpsSettings'])->name('wps-settings');
        Route::put('/employees/{employee}/wps', [$c, 'saveEmployeeWps'])->whereNumber('employee')->name('employee-wps');
        Route::get('/wps/{payroll}/export', [$c, 'exportWps'])->whereNumber('payroll')->name('wps-export');
    });
    // Shakir Step 5 stage S8 (PROVISIONAL): customer credit limits and the read-only over-limit preview switch.
    Route::prefix('double-entry/credit-limits')->name('double-entry.credit-limits.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\CreditLimitController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\CreditLimitController::class, 'toggle'])->name('switch');
        Route::put('/control', [\Workdo\DoubleEntry\Http\Controllers\CreditLimitController::class, 'control'])->name('control');
        Route::put('/customers/{customer}', [\Workdo\DoubleEntry\Http\Controllers\CreditLimitController::class, 'update'])->name('update');
    });
    // Finance phase 2 stage C4 (Shakir #25): customer Responsible user (collector) and monthly collection targets.
    Route::prefix('double-entry/collection-targets')->name('double-entry.collection-targets.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\CollectionTargetController::class, 'index'])->name('index');
        Route::put('/customers/{customer}', [\Workdo\DoubleEntry\Http\Controllers\CollectionTargetController::class, 'responsible'])->name('responsible');
        Route::put('/targets', [\Workdo\DoubleEntry\Http\Controllers\CollectionTargetController::class, 'target'])->name('target');
    });
    // Shakir Step 5 stage S9 (PROVISIONAL): loan register and CWIP projects. Previews only: nothing posts or capitalises.
    // Finance phase 2, Planning B1a (Shakir #47): GL budgets. Read-only for the ledger; nothing posts.
    Route::prefix('double-entry/budgets')->name('double-entry.budgets.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\GlBudgetController::class, 'index'])->name('index');
        Route::post('/', [\Workdo\DoubleEntry\Http\Controllers\GlBudgetController::class, 'store'])->name('store');
        Route::post('/copy-legacy', [\Workdo\DoubleEntry\Http\Controllers\GlBudgetController::class, 'copyLegacy'])->name('copy-legacy');
        Route::get('/{budget}', [\Workdo\DoubleEntry\Http\Controllers\GlBudgetController::class, 'edit'])->whereNumber('budget')->name('edit');
        Route::put('/{budget}/lines', [\Workdo\DoubleEntry\Http\Controllers\GlBudgetController::class, 'saveLines'])->whereNumber('budget')->name('lines');
        Route::post('/{budget}/approve', [\Workdo\DoubleEntry\Http\Controllers\GlBudgetController::class, 'approve'])->whereNumber('budget')->name('approve');
        // B1b (Shakir #48): a forecast version made from an approved budget or forecast.
        Route::post('/{budget}/forecast', [\Workdo\DoubleEntry\Http\Controllers\GlBudgetController::class, 'makeForecast'])->whereNumber('budget')->name('forecast');
        Route::put('/{budget}/status', [\Workdo\DoubleEntry\Http\Controllers\GlBudgetController::class, 'status'])->whereNumber('budget')->name('status');
        Route::delete('/{budget}', [\Workdo\DoubleEntry\Http\Controllers\GlBudgetController::class, 'destroy'])->whereNumber('budget')->name('destroy');
    });

    Route::prefix('double-entry/loans')->name('double-entry.loans.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'toggle'])->name('switch');
        Route::post('/', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'store'])->name('store');
        Route::get('/{loan}', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'show'])->whereNumber('loan')->name('show');
        Route::put('/{loan}', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'update'])->whereNumber('loan')->name('update');
        Route::post('/{loan}/cancel', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'cancel'])->whereNumber('loan')->name('cancel');
        Route::post('/{loan}/payments', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'storePayment'])->whereNumber('loan')->name('payments.store');
        Route::delete('/payments/{payment}', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'destroyPayment'])->whereNumber('payment')->name('payments.destroy');
        Route::put('/posting-switch', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'postingSwitch'])->name('posting-switch');
        Route::post('/{loan}/postings', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'post'])->whereNumber('loan')->name('postings.store');
        Route::post('/{loan}/postings/{posting}/cancel', [\Workdo\DoubleEntry\Http\Controllers\FinanceLoanController::class, 'cancelPosting'])->whereNumber(['loan', 'posting'])->name('postings.cancel');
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
        // Finance phase 2 D4a (PROVISIONAL): capitalisation posting behind its own switch.
        Route::put('/capitalisation-switch', [\Workdo\DoubleEntry\Http\Controllers\CwipController::class, 'capitalisationSwitch'])->name('capitalisation-switch');
        Route::post('/{project}/capitalise', [\Workdo\DoubleEntry\Http\Controllers\CwipController::class, 'capitalise'])->whereNumber('project')->name('capitalise');
        Route::post('/{project}/undo-capitalisation', [\Workdo\DoubleEntry\Http\Controllers\CwipController::class, 'undoCapitalisation'])->whereNumber('project')->name('undo-capitalisation');
    });
    // Shakir Step 5 stage S12 (PROVISIONAL): cash-flow forecast switch and scheduled report emails (preview only, nothing is sent).
    Route::prefix('double-entry/report-schedules')->name('double-entry.report-schedules.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\ReportScheduleController::class, 'index'])->name('index');
        Route::put('/forecast-switch', [\Workdo\DoubleEntry\Http\Controllers\ReportScheduleController::class, 'toggleForecast'])->name('forecast-switch');
        Route::post('/assumptions', [\Workdo\DoubleEntry\Http\Controllers\ReportScheduleController::class, 'storeAssumption'])->name('assumptions.store');
        Route::delete('/assumptions/{assumption}', [\Workdo\DoubleEntry\Http\Controllers\ReportScheduleController::class, 'destroyAssumption'])->whereNumber('assumption')->name('assumptions.destroy');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\ReportScheduleController::class, 'toggleSchedules'])->name('switch');
        Route::post('/', [\Workdo\DoubleEntry\Http\Controllers\ReportScheduleController::class, 'store'])->name('store');
        Route::put('/{schedule}', [\Workdo\DoubleEntry\Http\Controllers\ReportScheduleController::class, 'update'])->whereNumber('schedule')->name('update');
        Route::post('/{schedule}/test', [\Workdo\DoubleEntry\Http\Controllers\ReportScheduleController::class, 'testSend'])->whereNumber('schedule')->middleware('throttle:5,1')->name('test');
    });
    // Shakir Step 5 stage S11 (PROVISIONAL): month-end close checklist. Records tasks only; never closes or reopens a month.
    Route::prefix('double-entry/close-checklist')->name('double-entry.close-checklist.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'toggle'])->name('switch');
        Route::post('/tasks', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'storeTask'])->name('tasks.store');
        Route::put('/tasks/{task}', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'updateTask'])->whereNumber('task')->name('tasks.update');
        Route::post('/tasks/{task}/complete', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'complete'])->whereNumber('task')->name('tasks.complete');
        Route::post('/items/{item}/undo', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'undo'])->whereNumber('item')->name('items.undo');
        // Finance phase 2 D4c (PROVISIONAL): module locks.
        Route::put('/module-locks/switch', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'moduleLockSwitch'])->name('module-locks.switch');
        Route::post('/module-locks', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'lockModule'])->name('module-locks.store');
        Route::post('/module-locks/{module}/unlock', [\Workdo\DoubleEntry\Http\Controllers\CloseChecklistController::class, 'unlockModule'])->where('module', '[a-z]+')->name('module-locks.unlock');
    });
    // Shakir Step 5 stage S10 (PROVISIONAL): read-only group report. Selection and sharing grants only; no eliminations.
    Route::prefix('double-entry/group-reporting')->name('double-entry.group-reporting.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\GroupReportingController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\GroupReportingController::class, 'toggle'])->name('switch');
        Route::put('/companies', [\Workdo\DoubleEntry\Http\Controllers\GroupReportingController::class, 'saveSelection'])->name('companies');
        Route::post('/grants', [\Workdo\DoubleEntry\Http\Controllers\GroupReportingController::class, 'storeGrant'])->middleware('throttle:10,1')->name('grants.store');
        Route::post('/grants/{grant}/revoke', [\Workdo\DoubleEntry\Http\Controllers\GroupReportingController::class, 'revokeGrant'])->whereNumber('grant')->name('grants.revoke');
        // Finance phase 2 E2a (PROVISIONAL): intercompany tags, account flag and confirmed document links.
        Route::put('/contacts', [\Workdo\DoubleEntry\Http\Controllers\IntercompanyController::class, 'tagContact'])->name('contacts');
        Route::put('/intercompany-accounts', [\Workdo\DoubleEntry\Http\Controllers\IntercompanyController::class, 'flagAccount'])->name('intercompany-accounts');
        Route::get('/intercompany/{member}', [\Workdo\DoubleEntry\Http\Controllers\IntercompanyController::class, 'documents'])->whereNumber('member')->name('intercompany');
        Route::post('/intercompany/{member}/links', [\Workdo\DoubleEntry\Http\Controllers\IntercompanyController::class, 'confirm'])->whereNumber('member')->name('intercompany.links');
        Route::post('/intercompany/{member}/links/{link}/cancel', [\Workdo\DoubleEntry\Http\Controllers\IntercompanyController::class, 'cancel'])->whereNumber('member')->whereNumber('link')->name('intercompany.links.cancel');
        // Finance phase 2 E2b (PROVISIONAL): translation switch, CTA account and account maps.
        Route::put('/translation', [\Workdo\DoubleEntry\Http\Controllers\GroupTranslationController::class, 'settings'])->name('translation.settings');
        Route::get('/translation/{member}/maps', [\Workdo\DoubleEntry\Http\Controllers\GroupTranslationController::class, 'maps'])->whereNumber('member')->name('translation.maps');
        Route::put('/translation/{member}/maps', [\Workdo\DoubleEntry\Http\Controllers\GroupTranslationController::class, 'saveMap'])->whereNumber('member')->name('translation.maps.save');
        Route::get('/translation/{member}', [\Workdo\DoubleEntry\Http\Controllers\GroupTranslationController::class, 'setup'])->whereNumber('member')->name('translation.setup');
        Route::post('/translation/{member}/rates', [\Workdo\DoubleEntry\Http\Controllers\GroupTranslationController::class, 'storeRate'])->whereNumber('member')->name('translation.rates.store');
        Route::post('/translation/{member}/rates/{rate}/approve', [\Workdo\DoubleEntry\Http\Controllers\GroupTranslationController::class, 'approveRate'])->whereNumber('member')->whereNumber('rate')->name('translation.rates.approve');
        Route::post('/translation/{member}/rates/{rate}/discard', [\Workdo\DoubleEntry\Http\Controllers\GroupTranslationController::class, 'discardRate'])->whereNumber('member')->whereNumber('rate')->name('translation.rates.discard');
        Route::post('/translation/{member}/openings', [\Workdo\DoubleEntry\Http\Controllers\GroupTranslationController::class, 'storeOpening'])->whereNumber('member')->name('translation.openings.store');
        Route::post('/translation/{member}/openings/{opening}/approve', [\Workdo\DoubleEntry\Http\Controllers\GroupTranslationController::class, 'approveOpening'])->whereNumber('member')->whereNumber('opening')->name('translation.openings.approve');
        Route::post('/translation/{member}/closes', [\Workdo\DoubleEntry\Http\Controllers\GroupTranslationController::class, 'prepareClose'])->whereNumber('member')->name('translation.closes.store');
        Route::post('/translation/{member}/closes/{close}/approve', [\Workdo\DoubleEntry\Http\Controllers\GroupTranslationController::class, 'approveClose'])->whereNumber('member')->whereNumber('close')->name('translation.closes.approve');
        // Finance phase 2 E2c (PROVISIONAL): group adjustments, ownership and the group period lock.
        Route::get('/consolidation', [\Workdo\DoubleEntry\Http\Controllers\GroupConsolidationController::class, 'index'])->name('consolidation');
        Route::post('/consolidation/lock', [\Workdo\DoubleEntry\Http\Controllers\GroupConsolidationController::class, 'closePeriod'])->name('consolidation.lock');
        Route::post('/consolidation/lock/reopen', [\Workdo\DoubleEntry\Http\Controllers\GroupConsolidationController::class, 'reopenPeriod'])->name('consolidation.lock.reopen');
        Route::post('/consolidation/ownership', [\Workdo\DoubleEntry\Http\Controllers\GroupConsolidationController::class, 'confirmOwnership'])->name('consolidation.ownership');
        Route::post('/consolidation/adjustments', [\Workdo\DoubleEntry\Http\Controllers\GroupConsolidationController::class, 'storeAdjustment'])->name('consolidation.adjustments.store');
        Route::post('/consolidation/proposals', [\Workdo\DoubleEntry\Http\Controllers\GroupConsolidationController::class, 'propose'])->name('consolidation.proposals');
        Route::post('/consolidation/adjustments/{adjustment}/post', [\Workdo\DoubleEntry\Http\Controllers\GroupConsolidationController::class, 'postAdjustment'])->whereNumber('adjustment')->name('consolidation.adjustments.post');
        Route::post('/consolidation/adjustments/{adjustment}/discard', [\Workdo\DoubleEntry\Http\Controllers\GroupConsolidationController::class, 'discardAdjustment'])->whereNumber('adjustment')->name('consolidation.adjustments.discard');
        Route::post('/consolidation/adjustments/{adjustment}/cancel', [\Workdo\DoubleEntry\Http\Controllers\GroupConsolidationController::class, 'cancelAdjustment'])->whereNumber('adjustment')->name('consolidation.adjustments.cancel');
    });
    Route::prefix('double-entry/expected-credit-loss')->name('double-entry.ecl.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\ExpectedCreditLossController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\ExpectedCreditLossController::class, 'toggle'])->name('switch');
        Route::put('/rates', [\Workdo\DoubleEntry\Http\Controllers\ExpectedCreditLossController::class, 'saveRates'])->name('rates');
        Route::put('/draft-settings', [\Workdo\DoubleEntry\Http\Controllers\ExpectedCreditLossController::class, 'draftSettings'])->name('draft-settings');
        Route::post('/drafts', [\Workdo\DoubleEntry\Http\Controllers\ExpectedCreditLossController::class, 'createDraft'])->name('drafts.store');
    });
    Route::prefix('double-entry/write-offs')->name('double-entry.write-offs.')->group(function () {
        Route::put('/settings', [\Workdo\DoubleEntry\Http\Controllers\InvoiceWriteOffController::class, 'settings'])->name('settings');
        Route::post('/invoices/{salesInvoice}', [\Workdo\DoubleEntry\Http\Controllers\InvoiceWriteOffController::class, 'store'])->whereNumber('salesInvoice')->name('store');
        Route::post('/{writeOff}/cancel', [\Workdo\DoubleEntry\Http\Controllers\InvoiceWriteOffController::class, 'cancel'])->whereNumber('writeOff')->name('cancel');
    });
    Route::prefix('double-entry/fx-revaluation')->name('double-entry.fx-revaluation.')->group(function () {
        Route::get('/', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'index'])->name('index');
        Route::put('/switch', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'toggle'])->name('switch');
        Route::put('/accounts', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'saveAccounts'])->name('accounts');
        Route::post('/rates', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'storeRate'])->name('rates.store');
        Route::delete('/rates/{rate}', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'destroyRate'])->whereNumber('rate')->name('rates.destroy');
        Route::post('/reviews', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'storeReview'])->name('reviews.store');
        Route::delete('/reviews/{review}', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'destroyReview'])->whereNumber('review')->name('reviews.destroy');
        Route::put('/posting-switch', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'postingSwitch'])->name('posting-switch');
        Route::post('/runs', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'post'])->name('runs.store');
        Route::post('/runs/{run}/cancel', [\Workdo\DoubleEntry\Http\Controllers\FxRevaluationController::class, 'cancelRun'])->whereNumber('run')->name('runs.cancel');
    });
});
