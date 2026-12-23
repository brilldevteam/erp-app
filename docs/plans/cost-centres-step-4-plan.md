# Cost centres (Shakir step 4)

Status: version 2, 2026-12-20. Changed after the review by Codex (section 11). Stage 1 is committed locally; stages 2 and 3 are implemented locally but uncommitted. Stage 4 browser verification remains.

## 1. Goal

A company keeps its own list of cost centres (for example a branch, a department or a project). Income and expenses can be tagged with a cost centre. Profit and loss can then be shown per cost centre, and reports can be filtered by one.

Shakir's list asks for:
- "Filters by entity, branch, cost centre, project, period, currency and account range" on every report;
- a trial balance "by period, entity and cost centre";
- (gap noted in step 2) an expense report split by department.

Shakir never sent the list of cost centres. The user decided on 2026-12-19 to build what Odoo and Zoho have, so each company enters its own list. Odoo calls these analytic accounts; Zoho calls them reporting tags. A branch or a department is entered as a cost centre; HRM branches and departments stay separate (they are for staff, not for the books).

Not in this step:
- splitting one amount over several cost centres by percent (Odoo analytic distribution);
- budgets per cost centre;
- a cost centre per line on sales invoices (the header cost centre applies to the whole invoice);
- tagging old posted entries afterwards (no backfill);
- a cost centre column in the Excel journal import, the Zoho import and the petty cash ledger import.

## 2. Postings that stay "Not assigned"

These write income or expense lines but get no cost centre in this step. Their lines, and the reversals of those lines, have `cost_centre_id` NULL, so they appear in the unfiltered reports exactly as today and in the "Not assigned" column of the new report:

- POS sales, POS returns and their cost of goods sold (`createPosJournal`, `approvePosReturnJournal`, `pos_sale_cogs`, `pos_return_cogs`);
- payroll and salary payments (`createPayrollJournal`);
- commission payments and commission adjustments (`createCommissionPaymentJournal`, `commission_adjustment`, `sales_agent_commission_payment`);
- petty cash spending and its corrections (`petty_cash_expense`, `petty_cash_correction`);
- fixed asset depreciation and disposals;
- bank transactions, bank transfer charges, exchange gains and losses on payments;
- stock transfers, year-end close;
- every industry add-on posting (hotel, laundry, fleet, parking, events, medical, dairy, catering, membership, mobile service, vehicle booking, fee receive, project payment, warranty claim, goals);
- imported journals (Excel, Zoho, petty cash ledger).

The new report therefore does not give complete branch or project profit until these are covered in a later step. The report says so in a note.

## 3. What the code does today

Checked on 2026-12-19.

- There is no cost centre anywhere.
- Every posting line is a `JournalEntryItem` (`journal_entry_id`, `account_id`, `contact_id`, `description`, `debit_amount`, `credit_amount`). `JournalEntryItem::booted` calls `PeriodLock::checkLine` on save and delete.
- Postings are written in `packages/workdo/Account/src/Services/JournalService.php`, one method per document:
  - `createSalesInvoiceJournal` (line 111): one revenue line (`invoiceRevenueAccount`, default 4100), plus A/R and tax.
  - `createServiceInvoiceJournal` (line 245): one service revenue line.
  - `createSalesCOGSJournal` (`sales_invoice_cogs`, about line 1600): COGS and inventory.
  - `createPurchaseInventoryJournal` (line 318): one debit line per account used on the bill lines (`purchaseLineDebits`, which groups the bill lines by account), plus tax and A/P.
  - `createCreditNoteJournal` (line 1094) and the `credit_note_cogs` journal (about line 1823); `createDebitNoteJournal` (line 1025).
  - `createRevenueEntryJournal` (line 707), `createExpenseEntryJournal` (line 775): one P&L line each.
- They are called from `PostSalesInvoiceListener`, `PostPurchaseInvoiceListener`, `CreditNoteController`, `DebitNoteController`, `RevenueController`, `ExpenseController`, `ConvertSalesRetainerListener`, and from `InvoiceCancellationService` (step 3, stage 6).
- Manual journals are written in two places: `Account/Http/Controllers/JournalEntryController` (request `StoreJournalEntryRequest`, page `Account/JournalEntries/Create.tsx`) and `DoubleEntry/Http/Controllers/ManualJournalEntryController` (request `StoreManualJournalEntryRequest`, pages `DoubleEntry/ManualJournalEntry/Create.tsx` and `Edit.tsx`).
- `JournalReversal::reverse` (line 75) copies `account_id` and `contact_id` of each line to the reversal.
- Document tables: `sales_invoices` (has `revenue_account_id`), `sales_invoice_items` (no account), `purchase_invoices`, `purchase_invoice_items` (has `account_id`), `credit_notes` and `debit_notes` (have `invoice_id`), `expenses`, `revenues`. None has a cost centre.
- Two tests for "income or expense account" exist:
  - `ProfitLossService` and `ReportService::getExpenseReport` use the code range (4000–5999 and 5000–5999);
  - `FinanceReports\LedgerHelper::incomeGroup` (line 187) uses the account category (`revenue` or `expenses`) and type, and falls back to the code (4000–4999 revenue, 5000–6999 expenses).
  - On 2026-12-19 no account of companies 4, 148 and 664 has a category that disagrees with its code range.
- Code that reads journal lines for reports:
  - `DoubleEntry/Services/ProfitLossService::generateProfitLoss` (raw SQL, adds `coa.opening_balance`);
  - `DoubleEntry/Services/TrialBalanceService`: `generateTrialBalance` (line 23), `accountLedger` (line 162), `openingBalance` (line 218);
  - `DoubleEntry/Services/ReportService`: `getGeneralLedger` (line 19), `getOpeningBalance` (line 81), `getJournalEntries`, `getAccountBalances`, `getIncomeStatement`, `getCashFlow`, `getExpenseReport` (line 400);
  - `DoubleEntry/Services/LedgerSummaryService`, `BalanceSheetService`;
  - `FinanceReports\LedgerHelper::periodTotals` (line 102) and `balancesAsOf` (line 122), used by many of the 28 finance reports in `FinanceReportRegistry`;
  - `FinanceReports\DrillDown::ledgerLines` (line 56) and `journal` (line 105);
  - exports: `GeneralLedgerExcelExportService`, `AccountingReportExcelExportService`, and the finance report print/Excel in `FinanceReportController`;
  - outside the accounting reports: `SmartDashboardAnalytics/CompanyFigures` and `FinancialAnalyticsService`, `AIBusinessAdvisor/DataAggregationService`, `BudgetPlanner/BudgetService`, `Assets/FixedAssetRegisterService`, `Goal/GoalService`, `ControlReports`, `BankReconciliationService`. These are left unchanged; they keep counting every line.
- New permissions are added by a migration that gives them to the company role, as in `Account/Database/Migrations/2026_12_17_000004_add_accounting_period_permissions.php`.
- The master records audit trail is listed in `app/Services/Audit/AuditMasterRecords.php`. Document changes are logged through `AuditDocuments` and shown by `AuditPresenter`.

## 4. The rules

1. A cost centre has a code, a name, an optional description and an active flag. Codes are unique per company. Names do not have to be unique.
2. A cost centre belongs to one company (`created_by`). One company can never see, choose or report another company's cost centre. Every lookup, every validation and every report filter checks `created_by = creatorId()` on the server.
3. A cost centre that is used on any journal line or any document cannot be deleted. It can be made inactive. An inactive cost centre cannot be chosen on a new document or a new line. A document or line that already has it keeps it when edited; the server reads that current value from the stored record of the same company, never from the browser. Reports still show inactive cost centres.
4. **One test for "income or expense account"**, used for tagging and for the new cost centre reports: the account category is `revenue` or `expenses`, as `LedgerHelper` decides it (category, with the code fallback). It lives in one place: `CostCentres::carries()`. The existing unfiltered reports keep their own account test and totals; nothing about their grouping changes.
5. Only lines on such accounts carry a cost centre. Bank, customer, supplier, tax, stock and equity lines never do, even when a manual journal line asks for one; the server clears it.
6. The cost centre is optional everywhere. Lines without one show as "Not assigned".
7. The cost centre is set when the line is created, in the same `JournalEntryItem::create` call, inside the posting's transaction. Lines are never tagged afterwards in a second pass.
8. Where it is set:
   - Sales invoices, expenses, revenues, credit notes and debit notes: one cost centre on the header, used for all their income and expense lines.
   - Bills: a cost centre on each bill line, with a header cost centre that fills new lines by default. Each expense debit line of the bill journal gets the cost centre of the bill lines behind it (lines are grouped by account and cost centre, not by account only).
   - Manual journals: per line.
9. A credit note or debit note created from an invoice or bill takes the cost centre of that invoice or bill by default (for a bill: the header default). The user can change it.
10. A reversal copies the cost centre of every line. Cancelling an invoice or bill (step 3, stage 6) therefore brings that cost centre's figures back to zero, in the month of the cancellation. A reversal of an untagged line stays untagged.
11. Changing the cost centre of a posted document follows the existing rules for changing that document. In a closed month it is refused, as every other change is (`PeriodLock`).
12. **Today's figures do not change.** No old line is tagged. When no cost centre filter is given, every report runs its existing query unchanged.

## 5. Stages

| Stage | What | Commit |
|---|---|---|
| 1 | Cost centre list | 1 local commit |
| 2 | Tag postings | 1 local commit (or one per document group if large) |
| 3 | Reports | 1 local commit |
| 4 | Full check | notes only |

Local progress (2026-12-20): Stages 2 and 3 are implemented on `shakir-finance-phase1`. Focused tests and build pass; full smoke has one pre-existing local-data failure (`PettyCashLedgerImportTest:35`) and two skips. Nothing is pushed or deployed. Stage 4 browser verification remains.

Nothing goes live until all Shakir steps are done and the user says yes.

## 6. Stage 1: Cost centre list

Database:
- Migration `Account 2026_12_20_000001_create_cost_centres_table`: `id`, `code` string(20), `name` string(100), `description` text nullable, `is_active` boolean default true, `creator_id`, `created_by` (indexed), timestamps; unique (`created_by`, `code`).
- Migration `Account 2026_12_20_000002_add_cost_centre_permissions`: `manage-cost-centres`, `create-cost-centres`, `edit-cost-centres`, `delete-cost-centres`; module `cost-centres`; given to the company role; staff roles are ticked by hand. Also added to `PermissionTableSeeder` for new installs.

Code:
- Model `Workdo\Account\Models\CostCentre`: fillable fields, `scopeForCompany`, `scopeActive`, `isUsed()`. In stage 1 nothing can point to a cost centre yet, so `isUsed()` returns false and deleting is allowed. Stage 2 adds the columns, the foreign keys and the full `isUsed()` together.
- `CostCentreController` in the Account package: `index`, `store`, `update`, `destroy`. Every action loads the cost centre with `where('created_by', creatorId())`; a cost centre of another company gives 404. Form requests validate code (required, max 20, unique per company), name (required, max 100), description (max 1000), is_active (boolean).
- `destroy` refuses with "This cost centre is used, so it cannot be deleted. Make it inactive instead." when `isUsed()`.
- Routes `account/cost-centres` named `account.cost-centres.*`, each behind its permission.
- Page `Account/SystemSetup/CostCentres/Index.tsx` with an add/edit dialog, in the style of `SystemSetup/AccountTypes`, and a link in `SystemSetupSidebar.tsx`. Columns: code, name, description, status, actions. Search by code or name.
- Audit trail: `CostCentre` added to `AuditMasterRecords` (type `cost_centre`, number = code, fields code, name, description, is_active) and its label to `AuditLabels`.
- Arabic for every new text.

Tests (`tests/Smoke/CostCentreListTest.php`):
- create, edit, make inactive, delete;
- duplicate code refused in the same company, allowed in another company;
- a user of company A gets 404 for a cost centre of company B on update and delete, and never sees it in the list;
- a user without each permission is refused;
- the audit trail records create, change and delete with before and after values;
- `CostCentre` added to the list in `AuditCompanySeparationTest`.

## 7. Stage 2: Tag postings

Database (migration `Account 2026_12_20_000003_add_cost_centre_columns`, all in one migration):
- `cost_centre_id` nullable, indexed, foreign key to `cost_centres` with restrict on delete, on: `journal_entry_items`, `sales_invoices`, `purchase_invoices`, `purchase_invoice_items`, `credit_notes`, `debit_notes`, `expenses`, `revenues`.
- No data is changed: every existing row stays NULL.
- `CostCentre::isUsed()` checks all eight tables in the same commit.

One helper, `Workdo\Account\Services\CostCentres`:
- `options(?int $keepId = null): array`: the active cost centres of the company for forms (id, code, name), plus `$keepId` if it is inactive and belongs to the company.
- `resolve(?int $requested, ?int $storedId = null): ?int`: returns NULL for empty; returns the id when it belongs to the company and is active; returns it when it equals `$storedId`. `$storedId` is always read by the caller from the stored, company-scoped record being edited (locked when the edit runs in a transaction), never from the request. Anything else throws a validation error ("The selected cost centre is not available.").
- `carries(ChartOfAccount|int $account): bool`: rule 4.
- `forLine(ChartOfAccount|int $account, ?int $costCentreId): ?int`: the value to store on a new journal line: the id when `carries()` is true, otherwise NULL.

Postings (the cost centre is added to the `JournalEntryItem::create` payload of each income or expense line through `forLine`):
- `createSalesInvoiceJournal`, `createServiceInvoiceJournal`, `createSalesCOGSJournal`: the invoice's cost centre.
- `createPurchaseInventoryJournal`: `purchaseLineDebits` groups by account and cost centre; each debit line gets its group's cost centre (inventory lines get NULL through `forLine`). The rounding fix still goes to the largest group.
- `createCreditNoteJournal` and the `credit_note_cogs` journal, `createDebitNoteJournal`: the note's cost centre.
- `createRevenueEntryJournal`, `createExpenseEntryJournal`: the revenue's or expense's cost centre.
- Both manual journal controllers and both form requests: accept `items.*.cost_centre_id`, pass it through `resolve` (for an edit, the stored value of that line) and `forLine`.
- `JournalReversal::reverse`: copies `cost_centre_id` with `account_id` and `contact_id`.
- `InvoiceCancellationService`: the credit or debit note it creates takes the invoice's or bill's cost centre; the note's journal lines follow the note.
- Imports and every posting in section 2 are not changed; they never accept a cost centre.

Forms (an optional "Cost Centre" select; the list from `options()`):
- Sales invoice create and edit (`resources/js/pages/Sales`): header.
- Bill create and edit (`resources/js/pages/Purchase`): header default plus a column on each line.
- Expense, revenue, credit note and debit note create and edit (`Account/Expenses`, `Account/Revenues`, `Account/CreditNotes`, `Account/DebitNotes`): header; credit and debit notes default from the linked invoice or bill.
- Manual journal create and edit (both pages): a column on each line, enabled only for income and expense accounts.
- View and print pages show the cost centre code and name: sales invoice, bill (header and lines), expense, revenue, credit note, debit note, journal entry (per line).
- Controllers save `cost_centre_id` only after `resolve`.

Audit trail:
- `cost_centre_id` added to the fields that `AuditDocuments` logs for these documents, bill lines and journal lines. `AuditPresenter` shows "code – name" instead of the id, also for an inactive cost centre, and "(deleted)" if the cost centre no longer exists.

Tests (`tests/Smoke/CostCentrePostingTest.php`, every write wrapped in `AuditAssertions::call` like the step 3 tests):
- each document type posts its income or expense lines with the cost centre and leaves A/R, A/P, bank, tax and inventory lines NULL;
- a bill with two lines on the same expense account but different cost centres posts two debit lines that add up to the bill;
- a sales invoice with stock posts the COGS line with the cost centre;
- a manual journal line on a bank account loses the cost centre; a line on an expense account keeps it;
- an inactive cost centre is refused on a new document and kept on an edited one that already had it;
- sending the id of an inactive cost centre that belongs to a different document is refused;
- another company's cost centre id is refused on create, edit and post, for every document type and the manual journal;
- reversing a manual journal and cancelling an invoice and a bill copy the cost centre, so the cost centre's net is zero; reversing an untagged journal leaves NULL;
- a closed month refuses a change of cost centre on a posted document;
- a document without a cost centre posts exactly the same lines and amounts as before;
- a POS sale and a payroll posting keep NULL;
- deleting a used cost centre is refused.

## 8. Stage 3: Reports

The filter:
- One value `cost_centre`: empty (all, as today), a cost centre id, or `none` ("Not assigned").
- `CostCentres::filter(?string $value): ?CostCentreFilter` turns the request value into an immutable object (`id` or `none`) after checking the id belongs to the company. An unknown or foreign id gives a filter that matches no lines and no name, so nothing about another company is shown.
- `CostCentreFilter::apply($query, string $itemsAlias)` adds the condition to a query on `journal_entry_items`.
- The filter object is passed as an argument to the calculation that needs it. No service or helper keeps it as state, so a filtered request can never change a later unfiltered one.
- When the filter is NULL, every report runs its current query unchanged (rule 12).
- With a filter, opening balances are left out (they cannot belong to a cost centre). Screen, PDF and Excel show: "Filtered by cost centre. Only income and expense lines carry a cost centre, so opening balances and balance sheet accounts are left out. POS, payroll, petty cash, assets and add-on postings have no cost centre yet."

Reports that get the filter (screen, print/PDF and Excel all take the same validated filter):
- Profit & Loss: `ProfitLossService::generateProfitLoss`, `ProfitLossController` (`index`, `print`, `excel`), page `DoubleEntry/ProfitLoss/Index.tsx`. With a filter, a separate filtered query is used; the unfiltered SQL stays as it is.
- General Ledger: `DoubleEntry/Services/ReportService::getGeneralLedger` and `getOpeningBalance`, `ReportController` (`generalLedger`, `printGeneralLedger`, `exportGeneralLedger`, `exportGeneralLedgerMulti`), `GeneralLedgerExcelExportService`; and `TrialBalanceService::accountLedger` and `openingBalance` where the ledger opens from the trial balance. With a filter, the opening balance counts only the tagged lines before the start date. A "Cost Centre" column is added to the lines in all cases.
- Expense report: `ReportService::getExpenseReport` and its print and export, with the filter and an option "Split by cost centre" (one column per cost centre, "Not assigned" and total; same column limit as below).

The Trial Balance itself is not filtered. It stays the real trial balance of the whole company.

New finance reports (registered in `FinanceReportRegistry` under `statements`, filter `period` plus `cost_centre`, through the existing finance report screen, print and Excel in `FinanceReportController`):
1. **Profit & Loss by Cost Centre** (`CostCentreReports::profitLossByCostCentre`):
   - Rows: income statement groups and accounts as `LedgerHelper::incomeGroup` gives them (revenue, other income, cost of sales, operating expenses, finance costs, tax), group totals, net profit.
   - Columns: one per cost centre with lines in the period (inactive ones included, marked), "Not assigned", "Total".
   - Up to 8 cost centre columns are shown side by side. With more than 8, the report switches to a row layout: one block per cost centre with its accounts and net profit, then "Not assigned", then the total. Screen, PDF and Excel use the same layout, so every value is kept and A4 stays readable.
   - The "Total" equals the income and expense movements of the period from the same `LedgerHelper` without a filter, to the cent. Opening balances on income and expense accounts, if any, are listed in a note, not added.
   - Every amount drills down to its lines.
   - This report always shows every centre; it has no single-centre selector. Use Cost Centre Movements for one centre.
2. **Cost Centre Movements** (`StatementReports::costCentreMovements`): what Shakir's "trial balance by cost centre" asks for. For one cost centre (or "Not assigned"): each income and expense account with debit, credit and net for the period. The title says "Cost Centre Movements", not "Trial Balance". Screen, PDF and Excel show a warning: "This is not a trial balance. Only income and expense lines carry a cost centre, so debits and credits do not balance."

Drill-down:
- `DrillDown::ledger` instructions carry the cost centre (id or `none`) next to accounts, period and side.
- `DrillDown::ledgerLines` and `journal` apply the same `CostCentreFilter`, rebuilt and checked on the server from the request on every drill, print and Excel call. A forged id of another company gives no lines and no name.
- `FinanceReportController` keeps its permission checks; the new reports use the same permission as the other statements.

Left unchanged on purpose: Trial Balance, Balance Sheet, Ledger Summary, Cash Flow, the other finance reports, the dashboards (`SmartDashboardAnalytics`, `AIBusinessAdvisor`), budgets, goals and the asset register. None of them gets a cost centre filter in this step.

Tests (`tests/Smoke/CostCentreReportsTest.php`):
- before stage 3 is built, capture the unfiltered results (screen data, print and Excel totals) of Profit & Loss, General Ledger, expense report and the comparative income statement for companies 4 and 664; after the change they must be identical;
- an unfiltered request made right after a filtered one gives the same result as a fresh unfiltered request;
- every old journal line still has `cost_centre_id` NULL;
- with a filter, Profit & Loss equals the sum of the tagged lines;
- in Profit & Loss by Cost Centre the cost centre columns plus "Not assigned" add up to "Total", and "Total" equals the unfiltered movements;
- the layout switch at 9 cost centres keeps every value; zero cost centres gives only "Not assigned" and "Total"; an inactive cost centre with lines is shown;
- drill-down from a cell lists exactly the lines behind it;
- another company's cost centre id gives no rows and no name on screen, drill-down, print and Excel;
- Cost Centre Movements shows the warning;
- print and Excel routes return 200 with a filter.

## 9. Stage 4: Full check

- Run the related smoke groups, then the full smoke suite (`phpunit.smoke.xml`). Compare with the last result (573 tests, 1 known failure, 2 skipped).
- `npx tsc --noEmit -p .`
- On demo company 5928, with temporary data that is removed afterwards:
  - create three cost centres, one of them made inactive later;
  - post a sales invoice, a bill with two cost centres on its lines, an expense, a revenue, a credit note, a debit note and a manual journal;
  - cancel one invoice and one bill; reverse one manual journal;
  - close the month (rolled back afterwards) and check that a change of cost centre is refused.
- Browser in English and Arabic: the cost centre page, every form and view page that changed, the filtered reports, both new reports with drill-down, PDF and Excel, and the row layout with more than 8 cost centres.
- Brill (664) and Aadhil (4): every report without a filter is unchanged.
- Update `docs/modules/accounting.md`, `docs/log/2026-12.md`, `AGENTS.md`, this plan and memory.

## 10. Checks for every stage

- Smoke tests with `phpunit.smoke.xml` only. Never `php artisan test`, never `tests/Feature`, never `RefreshDatabase` (it wipes the local database).
- `npx tsc --noEmit -p .`
- Company separation: one company never sees or uses another company's cost centre.
- `python -m graphify update .` after code changes.

## 11. Review by Codex (2026-12-19) and what changed

Codex: "ready with changes". All 12 points are taken.

| # | Codex point | Change in version 2 |
|---|---|---|
| 1 | Bill-level tagging puts a two-project bill into one cost centre | Bills get a cost centre per line with a header default; bill debits are grouped by account and cost centre (rule 8, stage 2). Sales invoices stay header-only, stated in section 1 |
| 2 | Code range and `LedgerHelper` category can disagree | One test, `CostCentres::carries()`, based on the `LedgerHelper` category, for tagging and the new reports; unfiltered reports keep their own test (rule 4). No disagreeing account exists today |
| 3 | POS, payroll, commissions and add-ons are not covered | Listed in section 2 as "Not assigned"; report note says so; tests check POS and payroll stay NULL |
| 4 | Tag at line creation, not in a second pass | Rule 7; `forLine()` in each `JournalEntryItem::create`; reversal copies it |
| 5 | Foreign key is not tenant ownership; `$current` can be forged | `resolve()` takes the stored value from the company-scoped record, never from the request; cross-company tests for every write path |
| 6 | A filtered trial balance does not balance | Trial Balance stays unfiltered; new "Cost Centre Movements" report with a clear warning |
| 7 | Report references wrong or incomplete | Section 3 and stage 3 now name the DoubleEntry `ReportService`, `TrialBalanceService::accountLedger`/`openingBalance`, exports and the dashboards (left unchanged) |
| 8 | A mutable `LedgerHelper` filter can leak into other reports | Immutable `CostCentreFilter` passed as an argument; test that unfiltered after filtered is unchanged |
| 9 | Drill-down and exports need the same filter | Drill instructions carry the cost centre; rechecked on the server on every drill, print and Excel call |
| 10 | `isUsed()` cannot work before the columns exist | Stage 1 allows deleting; stage 2 adds all columns, foreign keys and the full `isUsed()` in one migration and commit; audit shows inactive and deleted names |
| 11 | Too many cost centre columns break A4 | Up to 8 columns, then a row layout, same on screen, PDF and Excel; tests for 0, inactive and 9 cost centres |
| 12 | Keep today's figures | Rule 12; unfiltered queries unchanged; before/after comparison for companies 4 and 664; old lines stay NULL |
