<?php

/*
 * What the AI Agent chat may say about how to use the ERP (Sithari's review #2).
 *
 * The chat answers "how do I..." questions with the text of these notes only (no AI wording),
 * so it never claims a feature that does not exist. Keep every note true to the code.
 *
 * - module: the note is used only when this add-on is active for the company (null = core).
 * - keywords: pick the note; the best matches win.
 * - parts: sentences of the answer. A sentence is shown only to a user who holds ALL of its
 *   'needs' permissions (the same ones the menu and the page ask for), so never describe two
 *   separately restricted features in one sentence. A part can name its own module too.
 */
return [
    // Sales
    ['module' => null, 'topic' => 'Sales invoices', 'keywords' => ['invoice', 'invoices', 'sales invoice', 'bill a customer', 'delete invoice'], 'parts' => [
        ['needs' => ['manage-sales-invoices'], 'text' => 'Customer invoices are in Sales > Sales Invoices. An invoice starts as a draft and is posted when final.'],
        ['needs' => ['manage-sales-invoices', 'delete-sales-invoices'], 'text' => 'Only draft invoices can be deleted; posted ones stay on record.'],
    ]],
    ['module' => null, 'topic' => 'Sales returns', 'keywords' => ['return', 'returns', 'refund', 'sales return', 'sales returns', 'invoice return', 'invoice returns'], 'parts' => [
        ['needs' => ['manage-sales-return-invoices'], 'text' => 'Sales returns are in Sales > Invoice Returns.'],
    ]],
    ['module' => 'Account', 'topic' => 'Customers', 'keywords' => ['customer', 'customers'], 'parts' => [
        ['needs' => ['manage-customers'], 'text' => 'Customers are in Sales > Customers.'],
    ]],
    ['module' => 'Account', 'topic' => 'Payments received', 'keywords' => ['payment', 'payments', 'payment received', 'payments received', 'customer payment', 'customer payments'], 'parts' => [
        ['needs' => ['manage-customer-payments'], 'text' => 'Payments from customers are in Sales > Payment Received.'],
    ]],

    // Purchases
    ['module' => null, 'topic' => 'Bills (purchase invoices)', 'keywords' => ['bill', 'bills', 'purchase invoice', 'supplier invoice'], 'parts' => [
        ['needs' => ['manage-purchase-invoices'], 'text' => 'Supplier bills are in Purchases > Bills. Each bill line can be posted to an expense account.'],
        ['needs' => ['manage-purchase-invoices', 'delete-purchase-invoices'], 'text' => 'Only draft bills can be deleted.'],
    ]],
    ['module' => null, 'topic' => 'Purchase returns', 'keywords' => ['return', 'returns', 'refund', 'purchase return', 'purchase returns'], 'parts' => [
        ['needs' => ['manage-purchase-return-invoices'], 'text' => 'Purchase returns are in Purchases > Purchase Returns.'],
    ]],
    ['module' => 'Account', 'topic' => 'Vendors', 'keywords' => ['vendor', 'vendors', 'supplier', 'suppliers'], 'parts' => [
        ['needs' => ['manage-vendors'], 'text' => 'Vendors are in Purchases > Vendors.'],
    ]],
    ['module' => 'Account', 'topic' => 'Payments made', 'keywords' => ['payment', 'payments', 'payment made', 'payments made', 'vendor payment', 'vendor payments', 'supplier payment', 'supplier payments'], 'parts' => [
        ['needs' => ['manage-vendor-payments'], 'text' => 'Payments to vendors are in Purchases > Payments Made.'],
    ]],
    ['module' => 'Account', 'topic' => 'Expenses', 'keywords' => ['expense', 'expenses'], 'parts' => [
        ['needs' => ['manage-expenses'], 'text' => 'Company expenses are in Purchases > Expenses.'],
        ['needs' => ['manage-expenses', 'delete-expenses'], 'text' => 'Only draft expenses can be deleted.'],
    ]],

    // Currency
    ['module' => null, 'topic' => 'Multiple currencies', 'keywords' => ['currency', 'currencies', 'exchange rate', 'exchange rates', 'foreign', 'usd', 'multi currency', 'multiple currencies'], 'parts' => [
        ['needs' => ['manage-sales-invoices'], 'text' => 'A sales invoice can be in another currency: pick the currency on the invoice and the exchange rate is saved with it.'],
        ['needs' => ['manage-purchase-invoices'], 'text' => 'A bill can be in another currency: pick the currency on the bill and the exchange rate is saved with it.'],
        ['module' => 'Account', 'needs' => ['manage-expenses'], 'text' => 'An expense can be in another currency: pick the currency on the expense and the exchange rate is saved with it.'],
        ['module' => 'Account', 'needs' => ['manage-customer-payments'], 'text' => 'A customer payment can be in another currency, with its exchange rate.'],
        ['module' => 'Account', 'needs' => ['manage-vendor-payments'], 'text' => 'A vendor payment can be in another currency, with its exchange rate.'],
        ['module' => 'Account', 'needs' => ['manage-account', 'manage-account-types', 'manage-chart-of-accounts'], 'text' => 'Exchange rates are kept in Accounting > System Setup > Currency Rates.'],
    ]],
    ['module' => null, 'topic' => 'Currency display', 'keywords' => ['currency symbol', 'symbol', 'qar', 'currency settings'], 'parts' => [
        ['needs' => ['manage-settings', 'manage-currency-settings'], 'text' => 'The currency symbol shown on every screen (for example QAR) is set in Settings > Currency Settings.'],
    ]],

    // Company
    ['module' => null, 'topic' => 'Bulk import', 'keywords' => ['import', 'upload', 'spreadsheet', 'bulk import', 'csv'], 'parts' => [
        ['needs' => ['view-zoho-migrations'], 'text' => 'Import records from a spreadsheet in Bulk Import: download the template, fill it in, upload it, map the columns and confirm.'],
    ]],
    ['module' => null, 'topic' => 'Users', 'keywords' => ['user', 'users', 'staff', 'access'], 'parts' => [
        ['needs' => ['manage-users'], 'text' => 'Users are in User Management > Users.'],
    ]],
    ['module' => null, 'topic' => 'Roles', 'keywords' => ['role', 'roles', 'permission', 'permissions', 'access'], 'parts' => [
        ['needs' => ['manage-users', 'manage-roles'], 'text' => 'What staff can see and do is set by ticking permissions in User Management > Roles.'],
    ]],

    // Accounting
    ['module' => 'Account', 'topic' => 'Banking', 'keywords' => ['bank', 'banks', 'transfer', 'transfers', 'bank account', 'bank transaction', 'bank transactions'], 'parts' => [
        ['needs' => ['manage-account', 'manage-bank-accounts'], 'text' => 'Bank accounts are in Accounting > Banking > Accounts.'],
        ['needs' => ['manage-account', 'manage-bank-accounts', 'manage-bank-transactions'], 'text' => 'Bank transactions are in Accounting > Banking > Transactions.'],
        ['needs' => ['manage-account', 'manage-bank-accounts', 'manage-bank-transfers'], 'text' => 'Transfers between bank accounts are in Accounting > Banking > Transfers.'],
    ]],
    ['module' => 'Account', 'topic' => 'Journal entries', 'keywords' => ['journal', 'journals', 'journal entry', 'reverse', 'reversal'], 'parts' => [
        ['needs' => ['manage-account', 'manage-journal-entries'], 'text' => 'Manual journals are in Accounting > Journal Entries. A posted journal cannot be deleted.'],
        ['needs' => ['manage-account', 'manage-journal-entries', 'reverse-journal-entries'], 'text' => 'To undo a posted journal use Reverse and give a reason: an opposite journal is recorded and both stay on record.'],
    ]],
    ['module' => 'Account', 'topic' => 'Chart of accounts', 'keywords' => ['chart of accounts', 'account', 'accounts', 'account type', 'account types'], 'parts' => [
        ['needs' => ['manage-account', 'manage-chart-of-accounts'], 'text' => 'Accounts are listed in Accounting > Chart Of Accounts.'],
        ['needs' => ['manage-account', 'manage-account-types'], 'text' => 'Account types are in Accounting > System Setup.'],
    ]],

    // Reports (the Reports menu itself needs manage-double-entry)
    ['module' => 'DoubleEntry', 'topic' => 'Financial reports', 'keywords' => ['report', 'reports', 'trial balance', 'balance sheet', 'balance sheets', 'profit', 'loss', 'p&l', 'cash flow', 'ledger summary', 'general ledger', 'account statement', 'account balance', 'expense report'], 'parts' => [
        ['needs' => ['manage-double-entry', 'manage-ledger-summary'], 'text' => 'Ledger Summary is in Reports > Ledger Summary.'],
        ['needs' => ['manage-double-entry', 'manage-trial-balance'], 'text' => 'Trial Balance is in Reports > Trial Balance.'],
        ['needs' => ['manage-double-entry', 'manage-balance-sheets'], 'text' => 'Balance Sheets are in Reports > Balance Sheets.'],
        ['needs' => ['manage-double-entry', 'manage-profit-loss'], 'text' => 'Profit & Loss is in Reports > Profit & Loss.'],
        ['needs' => ['manage-double-entry', 'manage-double-entry-reports', 'view-general-ledger'], 'text' => 'General Ledger is a tab in Reports > Reports.'],
        ['needs' => ['manage-double-entry', 'manage-double-entry-reports', 'view-account-statement'], 'text' => 'Account Statement is a tab in Reports > Reports.'],
        ['needs' => ['manage-double-entry', 'manage-double-entry-reports', 'view-journal-entry'], 'text' => 'Journal Entry is a tab in Reports > Reports.'],
        ['needs' => ['manage-double-entry', 'manage-double-entry-reports', 'view-account-balance'], 'text' => 'Account Balance is a tab in Reports > Reports.'],
        ['needs' => ['manage-double-entry', 'manage-double-entry-reports', 'view-cash-flow'], 'text' => 'Cash Flow is a tab in Reports > Reports.'],
        ['needs' => ['manage-double-entry', 'manage-double-entry-reports', 'view-expense-report'], 'text' => 'Expense Report is a tab in Reports > Reports.'],
    ]],
    ['module' => 'DoubleEntry', 'topic' => 'Ledger to Excel', 'keywords' => ['excel', 'export', 'download', 'several ledgers', 'multiple ledgers', 'ledger', 'ledgers', 'xlsx'], 'parts' => [
        ['needs' => ['manage-double-entry', 'manage-double-entry-reports', 'view-general-ledger', 'print-general-ledger'], 'text' => 'In Reports > Reports > General Ledger pick an account and dates, then use the download button for PDF or Excel. To export several ledgers at once, use "Several Ledgers to Excel": tick the accounts, choose the dates and download one Excel file with a summary sheet and one sheet per ledger.'],
    ]],
    ['module' => 'Account', 'topic' => 'Aging and balances reports', 'keywords' => ['aging', 'ageing', 'tax summary', 'customer balance', 'vendor balance', 'outstanding'], 'parts' => [
        ['needs' => ['manage-double-entry', 'manage-account-reports', 'view-invoice-aging'], 'text' => 'Invoice Aging is in Reports > Accounting Reports.'],
        ['needs' => ['manage-double-entry', 'manage-account-reports', 'view-bill-aging'], 'text' => 'Bill Aging is in Reports > Accounting Reports.'],
        ['needs' => ['manage-double-entry', 'manage-account-reports', 'view-tax-summary'], 'text' => 'Tax Summary is in Reports > Accounting Reports.'],
        ['needs' => ['manage-double-entry', 'manage-account-reports', 'view-customer-balance'], 'text' => 'Customer Balance is in Reports > Accounting Reports.'],
        ['needs' => ['manage-double-entry', 'manage-account-reports', 'view-vendor-balance'], 'text' => 'Vendor Balance is in Reports > Accounting Reports.'],
    ]],
    ['module' => 'SmartReports', 'topic' => 'HR reports', 'keywords' => ['attendance report', 'payroll report', 'leave report', 'hr report', 'hr reports', 'hrm report', 'hrm reports'], 'parts' => [
        ['module' => 'Hrm', 'needs' => ['manage-double-entry', 'manage-attendance-reports'], 'text' => 'The attendance report is in Reports > HRM Reports.'],
        ['module' => 'Hrm', 'needs' => ['manage-double-entry', 'manage-payroll-reports'], 'text' => 'The payroll report is in Reports > HRM Reports.'],
        ['module' => 'Hrm', 'needs' => ['manage-double-entry', 'manage-leave-reports'], 'text' => 'The leave report is in Reports > HRM Reports.'],
    ]],

    // Other modules
    ['module' => 'Assets', 'topic' => 'Fixed assets', 'keywords' => ['asset', 'assets', 'fixed asset', 'fixed assets', 'depreciation', 'net book value', 'nbv', 'register', 'asset register'], 'parts' => [
        ['needs' => ['manage-asset', 'manage-assets'], 'text' => 'Fixed assets are in Assets > Assets, with supplier and purchase voucher number.'],
        ['needs' => ['manage-asset', 'manage-asset-depreciation'], 'text' => 'Depreciation is set up in Assets > Depreciation.'],
        ['needs' => ['manage-double-entry', 'manage-assets'], 'text' => 'Reports > Fixed Asset Register shows cost, accumulated depreciation and net book value as at any date.'],
    ]],
    ['module' => 'PettyCashManagement', 'topic' => 'Petty cash', 'keywords' => ['petty cash', 'petty', 'cash request', 'reimbursement', 'reimbursements', 'bulk request'], 'parts' => [
        ['needs' => ['manage-petty-cash-management', 'manage-petty-cashes'], 'text' => 'Petty cash funds are in Petty Cash > Petty Cash.'],
        ['needs' => ['manage-petty-cash-management', 'manage-petty-cash-requests'], 'text' => 'Petty cash requests are in Petty Cash > Petty Cash Requests. Staff cannot approve their own request.'],
        ['needs' => ['manage-petty-cash-management', 'manage-petty-cash-requests', 'create-petty-cash-requests'], 'text' => 'To claim several items at once use Bulk Request on that page.'],
        ['needs' => ['manage-petty-cash-management', 'manage-reimbursements'], 'text' => 'Reimbursements are in Petty Cash > Reimbursements.'],
        ['needs' => ['manage-petty-cash-management', 'manage-petty-cash-expenses'], 'text' => 'Approved petty cash spending is listed in Petty Cash > Expenses.'],
    ]],
    ['module' => 'Hrm', 'topic' => 'Employees', 'keywords' => ['employee', 'employees', 'hr', 'hrm'], 'parts' => [
        ['needs' => ['manage-hrm', 'manage-employees'], 'text' => 'Employees are in the HRM menu.'],
    ]],
    ['module' => 'Hrm', 'topic' => 'Attendance', 'keywords' => ['attendance', 'attendances'], 'parts' => [
        ['needs' => ['manage-hrm', 'manage-attendances'], 'text' => 'Attendance is in the HRM menu.'],
    ]],
    ['module' => 'Hrm', 'topic' => 'Leave', 'keywords' => ['leave', 'leaves'], 'parts' => [
        ['needs' => ['manage-hrm', 'manage-leave-applications'], 'text' => 'Leave applications are in HRM > Leave Management.'],
    ]],
    ['module' => 'Hrm', 'topic' => 'Payroll', 'keywords' => ['payroll', 'payslip', 'salary'], 'parts' => [
        ['needs' => ['manage-hrm', 'manage-payrolls'], 'text' => 'Payroll is in the HRM menu.'],
    ]],
    ['module' => 'Pos', 'topic' => 'Point of sale', 'keywords' => ['pos', 'point of sale', 'counter', 'till', 'discount', 'discounts'], 'parts' => [
        ['needs' => ['manage-pos', 'create-pos'], 'text' => 'Sell at the counter in POS > Add POS.'],
        ['needs' => ['manage-pos', 'manage-pos-discounts'], 'text' => 'Discount rules are in POS > Discounts.'],
        ['needs' => ['manage-pos', 'create-pos', 'apply-pos-manual-discount'], 'text' => 'You can also give a manual discount on a line during the sale.'],
    ]],
    ['module' => 'Taskly', 'topic' => 'Projects', 'keywords' => ['project', 'projects', 'task', 'tasks', 'milestone', 'milestones'], 'parts' => [
        ['needs' => ['manage-project'], 'text' => 'Projects are in the Project menu.'],
        ['needs' => ['manage-project', 'manage-project-task'], 'text' => 'Open a project to see its tasks.'],
        ['needs' => ['manage-project', 'manage-project-milestone'], 'text' => 'Open a project to see its milestones.'],
    ]],
    ['module' => 'Lead', 'topic' => 'Leads', 'keywords' => ['lead', 'leads', 'crm'], 'parts' => [
        ['needs' => ['manage-leads'], 'text' => 'Leads are in CRM > Leads.'],
    ]],
    ['module' => 'Lead', 'topic' => 'Deals', 'keywords' => ['deal', 'deals', 'crm'], 'parts' => [
        ['needs' => ['manage-leads', 'manage-deals'], 'text' => 'Deals are in CRM > Deals.'],
    ]],
];
