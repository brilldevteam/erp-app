<?php

/*
 * What the AI Agent chat may say about how to use the ERP (Sithari's review #2).
 *
 * The chat answers "how do I..." questions ONLY from these notes, so it never claims a
 * feature that does not exist. Keep every note true to the code. A note with a module
 * is only offered when that module is active for the company; null means core.
 */
return [
    ['module' => null, 'topic' => 'Sales invoices', 'text' => 'Create and manage customer invoices in Sales > Sales Invoices. An invoice starts as a draft and is posted when final. Only draft invoices can be deleted; posted ones stay on record.'],
    ['module' => null, 'topic' => 'Multiple currencies', 'text' => 'Sales invoices, bills, expenses and customer/vendor payments can be in another currency: pick the currency on the document and the exchange rate is saved with it. Exchange rates are kept in Accounting > System Setup > Currency Rates. Reports are in the company currency.'],
    ['module' => null, 'topic' => 'Bills (purchase invoices)', 'text' => 'Record supplier bills in Purchases > Bills. Only draft bills can be deleted. Each bill line can be posted to an expense account.'],
    ['module' => null, 'topic' => 'Returns', 'text' => 'Sales returns are in Sales > Invoice Returns and purchase returns in Purchases > Purchase Returns.'],
    ['module' => null, 'topic' => 'Bulk import', 'text' => 'Import records from a spreadsheet in Bulk Import: download the template, fill it in, upload it, map the columns and confirm.'],
    ['module' => null, 'topic' => 'Users and roles', 'text' => 'Add staff in User Management > Users and control what they can see in User Management > Roles by ticking permissions.'],
    ['module' => null, 'topic' => 'Currency display', 'text' => 'The currency symbol shown on every screen (for example QAR) is set in Settings > Currency Settings.'],
    ['module' => 'Account', 'topic' => 'Customers and vendors', 'text' => 'Customers are in Sales > Customers and vendors in Purchases > Vendors. Payments received are in Sales > Payment Received and payments made in Purchases > Payments Made.'],
    ['module' => 'Account', 'topic' => 'Expenses', 'text' => 'Record company expenses in Purchases > Expenses. Only draft expenses can be deleted.'],
    ['module' => 'Account', 'topic' => 'Banking', 'text' => 'Bank accounts, bank transactions and transfers between accounts are in Accounting > Banking.'],
    ['module' => 'Account', 'topic' => 'Journal entries', 'text' => 'Manual journals are in Accounting > Journal Entries. A posted journal cannot be deleted; use Reverse, give a reason, and an opposite journal is recorded. Both stay on record.'],
    ['module' => 'Account', 'topic' => 'Chart of accounts', 'text' => 'Accounts are listed in Accounting > Chart Of Accounts; account types are in Accounting > System Setup.'],
    ['module' => 'Account', 'topic' => 'Aging and balances reports', 'text' => 'Invoice aging, bill aging, tax summary, customer balance and vendor balance are in Reports > Accounting Reports.'],
    ['module' => 'DoubleEntry', 'topic' => 'Financial reports', 'text' => 'Ledger Summary, Trial Balance, Balance Sheets and Profit & Loss are in the Reports menu. Reports > Reports has the General Ledger, Account Statement, Journal report, Account Balance, Cash Flow and Expense Report.'],
    ['module' => 'DoubleEntry', 'topic' => 'Ledger to Excel', 'text' => 'In Reports > Reports > General Ledger pick an account and dates, then use the download button for PDF or Excel. To export several ledgers at once, use "Several Ledgers to Excel": tick the accounts, choose the dates and download one Excel file with a summary sheet and one sheet per ledger.'],
    ['module' => 'Assets', 'topic' => 'Fixed assets', 'text' => 'Fixed assets are in Assets > Assets, with supplier and purchase voucher number. Depreciation is set up in Assets > Depreciation. Reports > Fixed Asset Register shows cost, accumulated depreciation and net book value as at any date, checked against the ledger.'],
    ['module' => 'PettyCashManagement', 'topic' => 'Petty cash', 'text' => 'Petty cash funds, requests, reimbursements and expenses are in the Petty Cash menu. A request is approved by someone else in accounts; approved spending is posted to the expense account of its category.'],
    ['module' => 'Hrm', 'topic' => 'HR', 'text' => 'Employees, attendance, leave and payroll are in the HRM menu.'],
    ['module' => 'SmartReports', 'topic' => 'HR reports', 'text' => 'Attendance, payroll and leave reports are in Reports > HRM Reports and in Smart Reports.'],
    ['module' => 'Pos', 'topic' => 'Point of sale', 'text' => 'Sell at the counter in POS. Discounts come from the discount rules; a manual discount at sale needs the "Give Manual Discount At Sale" permission.'],
    ['module' => 'Taskly', 'topic' => 'Projects', 'text' => 'Projects, tasks and milestones are in the Project menu.'],
    ['module' => 'Lead', 'topic' => 'CRM', 'text' => 'Leads and deals are in the CRM menu.'],
];
