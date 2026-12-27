<?php

use Workdo\Account\Http\Controllers\RevenueCategoriesController;
use Workdo\Account\Http\Controllers\ExpenseCategoriesController;

use Workdo\Account\Http\Controllers\ChartOfAccountController;

use Workdo\Account\Http\Controllers\BankAccountController;

use Illuminate\Support\Facades\Route;
use Workdo\Account\Http\Controllers\AccountTypeController;
use Workdo\Account\Http\Controllers\CostCentreController;
use Workdo\Account\Http\Controllers\FinanceProjectController;
use Workdo\Account\Http\Controllers\DashboardController;
use Workdo\Account\Http\Controllers\SystemSetupController;
use Workdo\Account\Http\Controllers\VendorController;
use Workdo\Account\Http\Controllers\CustomerController;
use Workdo\Account\Http\Controllers\VendorPaymentController;
use Workdo\Account\Http\Controllers\AccountingPeriodController;
use Workdo\Account\Http\Controllers\BankReconciliationController;
use Workdo\Account\Http\Controllers\BankTransactionController;
use Workdo\Account\Http\Controllers\BankTransferController;
use Workdo\Account\Http\Controllers\DebitNoteController;
use Workdo\Account\Http\Controllers\CreditNoteController;
use Workdo\Account\Http\Controllers\CustomerPaymentController;
use Workdo\Account\Http\Controllers\RevenueController;
use Workdo\Account\Http\Controllers\ExpenseController;
use Workdo\Account\Http\Controllers\JournalEntryController;
use Workdo\Account\Http\Controllers\ReportsController;
use Workdo\Account\Models\AccountType;
use Workdo\Account\Http\Controllers\PartyAttachmentController;
use Workdo\Account\Http\Controllers\CurrencyRateController;
use Workdo\Account\Http\Controllers\CustomerWorkspaceController;

Route::middleware(['web', 'auth', 'verified', 'PlanModuleCheck:Account'])->group(function () {
    Route::get('/account', [DashboardController::class, 'index'])->name('account.index');
    Route::get('account/currency-rates/latest', [CurrencyRateController::class, 'latest'])->name('account.currency-rates.latest');
    Route::get('account/currency-rates', [CurrencyRateController::class, 'index'])->name('account.currency-rates.index');
    Route::post('account/currency-rates', [CurrencyRateController::class, 'store'])->name('account.currency-rates.store');
    Route::put('account/currency-rates/exchange-accounts', [CurrencyRateController::class, 'updateExchangeAccounts'])->name('account.currency-rates.exchange-accounts');
    Route::delete('account/currency-rates/{currencyRate}', [CurrencyRateController::class, 'destroy'])->name('account.currency-rates.destroy');
    Route::resource('account/vendors', VendorController::class, ['as' => 'account']);
    Route::get('account/customers/{customer}/workspace/statement.csv', [CustomerWorkspaceController::class, 'statementCsv'])->name('account.customers.workspace.statement-csv');
    Route::get('account/customers/{customer}/workspace/statement.pdf', [CustomerWorkspaceController::class, 'statementPdf'])->name('account.customers.workspace.statement-pdf');
    Route::post('account/customers/{customer}/workspace/statement-email', [CustomerWorkspaceController::class, 'statementEmail'])->name('account.customers.workspace.statement-email');
    Route::put('account/customers/statement-email-switch', [CustomerWorkspaceController::class, 'statementEmailSwitch'])->name('account.customers.statement-email-switch');
    Route::get('account/customers/{customer}/workspace', [CustomerWorkspaceController::class, 'show'])->name('account.customers.workspace');
    Route::resource('account/customers', CustomerController::class, ['as' => 'account']);
    Route::post('account/customers/{customer}/attachments', [PartyAttachmentController::class, 'storeCustomer'])->name('account.customers.attachments.store');
    Route::get('account/customers/{customer}/attachments/{attachment}', [PartyAttachmentController::class, 'downloadCustomer'])->name('account.customers.attachments.download');
    Route::delete('account/customers/{customer}/attachments/{attachment}', [PartyAttachmentController::class, 'destroyCustomer'])->name('account.customers.attachments.destroy');
    // Finance phase 2 stage C2 (Shakir #20): vendor bank accounts with a trust step.
    Route::prefix('account/vendor-bank-accounts')->name('account.vendor-bank-accounts.')->group(function () {
        Route::get('/', [\Workdo\Account\Http\Controllers\VendorBankAccountController::class, 'index'])->name('index');
        Route::post('/vendors/{vendor}', [\Workdo\Account\Http\Controllers\VendorBankAccountController::class, 'store'])->name('store');
        Route::put('/{account}', [\Workdo\Account\Http\Controllers\VendorBankAccountController::class, 'update'])->name('update');
        Route::post('/{account}/trust', [\Workdo\Account\Http\Controllers\VendorBankAccountController::class, 'trust'])->name('trust');
        Route::put('/{account}/active', [\Workdo\Account\Http\Controllers\VendorBankAccountController::class, 'active'])->name('active');
    });
    Route::post('account/vendors/{vendor}/attachments', [PartyAttachmentController::class, 'storeVendor'])->name('account.vendors.attachments.store');
    Route::get('account/vendors/{vendor}/attachments/{attachment}', [PartyAttachmentController::class, 'downloadVendor'])->name('account.vendors.attachments.download');
    Route::delete('account/vendors/{vendor}/attachments/{attachment}', [PartyAttachmentController::class, 'destroyVendor'])->name('account.vendors.attachments.destroy');

    Route::prefix('account/bank-accounts')->name('account.bank-accounts.')->group(function () {
        Route::get('/', [BankAccountController::class, 'index'])->name('index');
        Route::post('/', [BankAccountController::class, 'store'])->name('store');
        Route::get('/{bankaccount}/edit', [BankAccountController::class, 'edit'])->name('edit');
        Route::put('/{bankaccount}', [BankAccountController::class, 'update'])->name('update');
        Route::delete('/{bankaccount}', [BankAccountController::class, 'destroy'])->name('destroy');
        Route::get('/api/list', [BankAccountController::class, 'bankAccounts'])->name('api.list');
    });

    Route::prefix('account/account-types')->name('account.account-types.')->group(function () {
        Route::get('/', [AccountTypeController::class, 'index'])->name('index');
        Route::post('/', [AccountTypeController::class, 'store'])->name('store');
        Route::put('/{accounttype}', [AccountTypeController::class, 'update'])->name('update');
        Route::delete('/{accounttype}', [AccountTypeController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('account/cost-centres')->name('account.cost-centres.')->group(function () {
        Route::get('/', [CostCentreController::class, 'index'])->name('index');
        Route::post('/', [CostCentreController::class, 'store'])->name('store');
        Route::put('/{costCentre}', [CostCentreController::class, 'update'])->name('update');
        Route::delete('/{costCentre}', [CostCentreController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('account/finance-projects')->name('account.finance-projects.')->group(function () {
        Route::get('/', [FinanceProjectController::class, 'index'])->name('index');
        Route::post('/', [FinanceProjectController::class, 'store'])->name('store');
        Route::post('/import-taskly', [FinanceProjectController::class, 'importTaskly'])->name('import-taskly');
        Route::put('/{financeProject}', [FinanceProjectController::class, 'update'])->name('update');
        Route::delete('/{financeProject}', [FinanceProjectController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('account/chart-of-accounts')->name('account.chart-of-accounts.')->group(function () {
        Route::get('/{account}/transactions/export', \Workdo\Account\Http\Controllers\AccountTransactionExportController::class)->name('transactions');
        Route::get('/', [ChartOfAccountController::class, 'index'])->name('index');
        Route::post('/', [ChartOfAccountController::class, 'store'])->name('store');
        Route::get('/{chartofaccount}', [ChartOfAccountController::class, 'show'])->name('show');
        Route::get('/{chartofaccount}/edit', [ChartOfAccountController::class, 'edit'])->name('edit');
        Route::put('/{chartofaccount}', [ChartOfAccountController::class, 'update'])->name('update');
        Route::delete('/{chartofaccount}', [ChartOfAccountController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('account/vendor-payments')->name('account.vendor-payments.')->group(function () {
        Route::get('/', [VendorPaymentController::class, 'index'])->name('index');
        Route::post('/store', [VendorPaymentController::class, 'store'])->name('store');
        Route::get('/{vendorPayment}/voucher', [VendorPaymentController::class, 'voucher'])->name('voucher');
        Route::delete('/{vendorPayment}', [VendorPaymentController::class, 'destroy'])->name('destroy');
        Route::get('/vendors/{vendorId}/outstanding', [VendorPaymentController::class, 'getOutstandingInvoices'])->name('vendors.outstanding');
        Route::post('/{vendorPayment}/update-status', [VendorPaymentController::class, 'updateStatus'])->name('update-status');
    });

    Route::prefix('account/bank-transactions')->name('account.bank-transactions.')->group(function () {
        Route::get('/', [BankTransactionController::class, 'index'])->name('index');
        Route::get('/export', [BankTransactionController::class, 'export'])->name('export');
        Route::post('/{id}/mark-reconciled', [BankTransactionController::class, 'markReconciled'])->name('mark-reconciled');
    });

    Route::prefix('account/bank-reconciliations')->name('account.bank-reconciliations.')->group(function () {
        Route::get('/', [BankReconciliationController::class, 'index'])->name('index');
        Route::get('/create', [BankReconciliationController::class, 'create'])->name('create');
        Route::get('/items', [BankReconciliationController::class, 'items'])->name('items');
        Route::post('/', [BankReconciliationController::class, 'store'])->name('store');
        Route::get('/{id}', [BankReconciliationController::class, 'show'])->whereNumber('id')->name('show');
        Route::post('/{id}/undo', [BankReconciliationController::class, 'undo'])->whereNumber('id')->name('undo');
    });

    Route::prefix('account/accounting-periods')->name('account.accounting-periods.')->group(function () {
        Route::get('/', [AccountingPeriodController::class, 'index'])->name('index');
        Route::get('/{month}/check', [AccountingPeriodController::class, 'check'])->name('check');
        Route::post('/close', [AccountingPeriodController::class, 'close'])->name('close');
        Route::post('/reopen', [AccountingPeriodController::class, 'reopen'])->name('reopen');
    });

    Route::prefix('account/bank-transfers')->name('account.bank-transfers.')->group(function () {
        Route::get('/', [BankTransferController::class, 'index'])->name('index');
        Route::post('/', [BankTransferController::class, 'store'])->name('store');
        Route::put('/{banktransfer}', [BankTransferController::class, 'update'])->name('update');
        Route::delete('/{banktransfer}', [BankTransferController::class, 'destroy'])->name('destroy');
        Route::post('/{banktransfer}/process', [BankTransferController::class, 'process'])->name('process');
    });

    Route::prefix('account/debit-notes')->name('account.debit-notes.')->group(function () {
        Route::get('/', [DebitNoteController::class, 'index'])->name('index');
        Route::get('/create', [DebitNoteController::class, 'create'])->name('create');
        Route::post('/', [DebitNoteController::class, 'store'])->name('store');
        Route::post('/{debitNote}/approve', [DebitNoteController::class, 'approve'])->name('approve');
        Route::put('/{debitNote}/accounts', [DebitNoteController::class, 'accounts'])->name('accounts');
        Route::delete('/{debitNote}', [DebitNoteController::class, 'destroy'])->name('destroy');
        Route::get('/{debitNote}', [DebitNoteController::class, 'show'])->name('show');
    });

    Route::prefix('account/credit-notes')->name('account.credit-notes.')->group(function () {
        Route::get('/', [CreditNoteController::class, 'index'])->name('index');
        Route::get('/create', [CreditNoteController::class, 'create'])->name('create');
        Route::post('/', [CreditNoteController::class, 'store'])->name('store');
        Route::post('/{creditNote}/approve', [CreditNoteController::class, 'approve'])->name('approve');
        Route::delete('/{creditNote}', [CreditNoteController::class, 'destroy'])->name('destroy');
        Route::get('/{creditNote}', [CreditNoteController::class, 'show'])->name('show');
    });

    Route::prefix('account/journal-entries')->name('account.journal-entries.')->group(function () {
        Route::post('/{journalEntry}/attachments', [\Workdo\Account\Http\Controllers\JournalAttachmentController::class, 'store'])->name('attachments.store');
        Route::get('/{journalEntry}/attachments/{attachment}', [\Workdo\Account\Http\Controllers\JournalAttachmentController::class, 'download'])->name('attachments.download');
        Route::delete('/{journalEntry}/attachments/{attachment}', [\Workdo\Account\Http\Controllers\JournalAttachmentController::class, 'destroy'])->name('attachments.destroy');
        Route::get('/', [JournalEntryController::class, 'index'])->name('index');
        Route::get('/create', [JournalEntryController::class, 'create'])->name('create');
        Route::post('/', [JournalEntryController::class, 'store'])->name('store');
        Route::get('/{journalEntry}', [JournalEntryController::class, 'show'])->name('show');
        Route::delete('/{journalEntry}', [JournalEntryController::class, 'destroy'])->name('destroy');
        Route::post('/{journalEntry}/reverse', [JournalEntryController::class, 'reverse'])->name('reverse');
        Route::post('/{journalEntry}/approve', [JournalEntryController::class, 'approve'])->name('approve');
        Route::put('/approval-setting', [JournalEntryController::class, 'approvalSetting'])->name('approval-setting');
    });

    Route::prefix('account/customer-payments')->name('account.customer-payments.')->group(function () {
        Route::get('/', [CustomerPaymentController::class, 'index'])->name('index');
        Route::post('/', [CustomerPaymentController::class, 'store'])->name('store');
        Route::get('/{customerPayment}/receipt', [CustomerPaymentController::class, 'receipt'])->name('receipt');
        Route::delete('/{customerPayment}', [CustomerPaymentController::class, 'destroy'])->name('destroy');
        Route::get('/customers/{customerId}/outstanding', [CustomerPaymentController::class, 'getOutstandingInvoices'])->name('outstanding-invoices');
        Route::patch('/{customerPayment}/update-status', [CustomerPaymentController::class, 'updateStatus'])->name('update-status');
        Route::post('/{customerPayment}/apply-deposit', [CustomerPaymentController::class, 'applyDeposit'])->name('apply-deposit');
    });

    Route::prefix('account/revenue-categories')->name('account.revenue-categories.')->group(function () {
        Route::get('/', [RevenueCategoriesController::class, 'index'])->name('index');
        Route::post('/', [RevenueCategoriesController::class, 'store'])->name('store');
        Route::get('/{revenuecategories}/edit', [RevenueCategoriesController::class, 'edit'])->name('edit');
        Route::put('/{revenuecategories}', [RevenueCategoriesController::class, 'update'])->name('update');
        Route::delete('/{revenuecategories}', [RevenueCategoriesController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('account/expense-categories')->name('account.expense-categories.')->group(function () {
        Route::get('/', [ExpenseCategoriesController::class, 'index'])->name('index');
        Route::post('/', [ExpenseCategoriesController::class, 'store'])->name('store');
        Route::get('/{expensecategories}/edit', [ExpenseCategoriesController::class, 'edit'])->name('edit');
        Route::put('/{expensecategories}', [ExpenseCategoriesController::class, 'update'])->name('update');
        Route::delete('/{expensecategories}', [ExpenseCategoriesController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('account/revenues')->name('account.revenues.')->group(function () {
        Route::get('/', [RevenueController::class, 'index'])->name('index');
        Route::post('/', [RevenueController::class, 'store'])->name('store');
        Route::get('/{revenue}', [RevenueController::class, 'show'])->name('show');
        Route::put('/{revenue}', [RevenueController::class, 'update'])->name('update');
        Route::delete('/{revenue}', [RevenueController::class, 'destroy'])->name('destroy');
        Route::post('/{revenue}/approve', [RevenueController::class, 'approve'])->name('approve');
        Route::post('/{revenue}/post', [RevenueController::class, 'post'])->name('post');
    });

    Route::prefix('account/expenses')->name('account.expenses.')->group(function () {
        Route::get('/', [ExpenseController::class, 'index'])->name('index');
        Route::post('/', [ExpenseController::class, 'store'])->name('store');
        Route::get('/{expense}', [ExpenseController::class, 'show'])->name('show');
        Route::put('/{expense}', [ExpenseController::class, 'update'])->name('update');
        Route::delete('/{expense}', [ExpenseController::class, 'destroy'])->name('destroy');
        Route::post('/{expense}/approve', [ExpenseController::class, 'approve'])->name('approve');
        Route::post('/{expense}/post', [ExpenseController::class, 'post'])->name('post');
    });

    Route::prefix('account/reports')->name('account.reports.')->group(function () {
        Route::get('/', [ReportsController::class, 'index'])->name('index');
        Route::get('/invoice-aging', [ReportsController::class, 'invoiceAging'])->name('invoice-aging');
        Route::get('/invoice-aging/print', [ReportsController::class, 'printInvoiceAging'])->name('invoice-aging.print');
        Route::get('/bill-aging', [ReportsController::class, 'billAging'])->name('bill-aging');
        Route::get('/bill-aging/print', [ReportsController::class, 'printBillAging'])->name('bill-aging.print');
        Route::get('/tax-summary', [ReportsController::class, 'taxSummary'])->name('tax-summary');
        Route::get('/tax-summary/print', [ReportsController::class, 'printTaxSummary'])->name('tax-summary.print');
        Route::get('/customer-balance', [ReportsController::class, 'customerBalance'])->name('customer-balance');
        Route::get('/customer-balance/print', [ReportsController::class, 'printCustomerBalance'])->name('customer-balance.print');
        Route::get('/vendor-balance', [ReportsController::class, 'vendorBalance'])->name('vendor-balance');
        Route::get('/vendor-balance/print', [ReportsController::class, 'printVendorBalance'])->name('vendor-balance.print');
        Route::get('/customer/{customer}', [ReportsController::class, 'customerDetail'])->name('customer-detail');
        Route::get('/customer/{customer}/print', [ReportsController::class, 'printCustomerDetail'])->name('customer-detail.print');
        Route::get('/vendor/{vendor}', [ReportsController::class, 'vendorDetail'])->name('vendor-detail');
        Route::get('/vendor/{vendor}/print', [ReportsController::class, 'printVendorDetail'])->name('vendor-detail.print');
        Route::get('/vendor/{vendor}/statement', [ReportsController::class, 'vendorStatement'])->name('vendor-statement');
    });
});
