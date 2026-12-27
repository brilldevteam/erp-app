# Finance phase 2: Planning (B1 budgets + C1 projects)

Status: IN PROGRESS, 2026-12-24. B1a (stages 1-3), B1b (stages 4-5) and B1c (stage 6) built locally; C1a build order drafted (section 10), waiting for Codex review. Local only. No commit, push or deploy without the user's approval.

Shakir items covered: 47 budget vs actual, 48 rolling forecast, 53 budget commitments, 64 budget and forecast comparatives (B1); 51 project profitability, 63 report filters (C1). Parent plan: `docs/plans/finance-phase-2-plan.md` section 3.7.

Inputs: Odoo 19 budgets and analytic plans, Zoho Books budgets and reporting tags (sources in the parent plan, section 3.7); Codex review of 2026-12-24; read-only mapping of the existing BudgetPlanner and Taskly add-ons (below).

## 1. What already exists

| Area | Today | Gap |
|---|---|---|
| BudgetPlanner add-on | `budget_periods`, `budgets`, `budget_allocations` (one total per GL account per period), `budget_monitorings` (snapshot log). Actual = posted journal lines for the account over the whole period, floored at 0 (`BudgetPlanner/src/Services/BudgetService.php`), refreshed by the `UpdateBudgetSpending` event from 8 places in `JournalService` | No months, versions, cost centre or project. Negative actuals hidden. The service itself does not filter by company. Local data: 1 period and 1 budget, none for company 664; 0 allocations |
| Taskly projects | `projects` (name, category, budget, dates, status Ongoing/Onhold/Finished) | No link to invoice, bill, expense, revenue or journal lines. Posting cannot depend on an add-on that a company may not have |
| Cost centres | Nullable `cost_centre_id` on 8 tables; `CostCentres::forLine()` carries the centre only on revenue and expense accounts; copied into journal lines in every `JournalService` creator, manual journals and depreciation | Pattern to follow for projects, but projects must be on lines (one document can split across projects); sales invoices carry the cost centre on the header only |
| Purchase orders | Status draft, pending_approval, approved, rejected, issued, cancelled, closed; billing status unbilled, partially_billed, billed; billed quantity per PO line from `purchase_order_invoice_items`; saved `currency_code` and `exchange_rate` | PO lines have no account, cost centre or project |
| P&L | `DoubleEntry/Services/ProfitLossService.php`, `FinanceReports/CostCentreReports.php`, comparative income statement in the finance report registry | No budget column |

## 2. Rules (adopted)

| # | Topic | Rule | Basis |
|---|---|---|---|
| R1 | Source of actuals | Actual = posted journal lines only (`journal_entries.status = posted`), signed by the account's normal balance. Negative actuals are shown, never floored at 0 | Codex; Odoo "Achieved" |
| R2 | Budget line | GL account x month, optional cost centre, optional project (project from stage C1a). Any account can be budgeted; reports focus on P&L accounts | Parent plan 3.7; Odoo budget lines |
| R3 | Budget columns | Budget, Actual, Variance (Actual − Budget), Variance % (blank when budget is 0), Outstanding commitment, and "Actual + commitment" as a separately labelled total | Odoo Achieved / Committed; Codex point 4 |
| R4 | Outstanding commitment | For each line of an approved or issued PO (not cancelled, rejected or closed): (ordered qty − billed qty) x net unit price (after line discount, before tax). A receipt alone does not release it. Over-billed lines count 0 and are flagged | Codex point 4; Odoo Committed |
| R5 | Commitment account | Stock products: 1200 Inventory (the account a bill would use). Services: no account yet, shown on a separate "Committed, no account" row and in the flag list; never guessed | Matches `JournalService::purchaseLineDebits` |
| R6 | Commitment month and currency | Month = PO expected delivery date, else order date. Converted at the PO's saved exchange rate; missing or 0 rate (or rate 1 on a non-base currency) is shown as Unknown and flagged, not treated as QAR | Codex point 4 |
| R7 | Unlinked bills | Bills not linked to a PO line are actuals only; a note lists them as "not matched to a PO" so commitments are not double counted by hand | Codex point 4 |
| R8 | Forecast | A forecast is a copy of a budget with its own version name. Months inside a closed accounting period take the actual and lock; open months stay editable. The original budget is never changed | Parent plan 3.7 (own design) |
| R9 | Budget status | Draft, Approved, Archived. Only approved budgets and forecasts appear in reports by default; approver must differ from the last editor (same maker-checker as journal approval) | Odoo budget states; C3 pattern |
| R10 | Legacy BudgetPlanner | Left unchanged and still reachable. Its budgets are never mixed into the new totals. A one-way "Copy to GL budget" creates a draft GL budget, spreading each allocation evenly over the months of its period; the original stays untouched | Codex point 1 |
| R11 | Project list | Finance-owned `finance_projects` per company (code, name, status active/closed, optional `taskly_project_id`). Posting never needs Taskly. Linking or importing a Taskly project checks company ownership both ways | Codex point 2 |
| R12 | Project on lines | `project_id` on journal lines (authoritative), sales invoice lines, purchase bill lines, credit and debit note lines, expenses, revenues and manual-journal lines. Carried only on revenue and expense accounts, like cost centres. One document may split across projects | Codex point 3; Odoo analytic plans |
| R13 | Posting safety | Project changes go through the existing posting, reversal, period-lock and audit paths. Reversals copy the project. Cross-company project ids are refused on the server. A closed project can stay on old lines but cannot be picked for new ones | Codex point 3 |
| R14 | Branch | Branch = cost centre. No new branch dimension | Parent plan 3.7 |
| R15 | No switch needed | Budgets and project reports are read-only; project tagging changes no amounts or accounts. No provisional switch. Existing documents and journals are not back-filled | Parent plan |

## 3. Stages (smallest useful release first)

| Stage | Package | What | Days |
|---|---|---|---|
| 1 | B1a | Tables `gl_budgets` (name, kind budget/forecast, source budget, fiscal year start, status, approved_by, last_edited_by) and `gl_budget_lines` (budget, account, month, cost centre, amount; unique per budget/account/month/centre). Permissions `manage-gl-budgets`, `approve-gl-budgets` | 1 |
| 2 | B1a | Accounting → Budgets: list, account x 12-month grid, spread a yearly total evenly, copy last year's actuals, approve, archive, audit trail. "Copy to GL budget" from a BudgetPlanner budget | 2–3 |
| 3 | B1a | Finance report "Budget vs Actual": filters budget, period, cost centre; Budget, Actual, Variance, %; drill-down to journal lines; screen, print, Excel; reconciles to the trial balance for the same period | 2 |
| 4 | B1b | Outstanding commitment column and flags (R4–R7) | 2 |
| 5 | B1b | Forecast versions (R8): copy, lock closed months to actuals, edit open months; forecast selectable in Budget vs Actual | 1–2 |
| 6 | B1c | Budget and forecast column on P&L and the comparative income statement, only when a budget is chosen; test that totals equal Budget vs Actual | 1 |
| 7 | C1a | `finance_projects` table, Accounting → Projects page, Taskly link/import | 1 |
| 8 | C1a | `project_id` columns (R12) and propagation in every `JournalService` creator, sales COGS, manual journals, `JournalReversal`, `AuditDocuments`; sales invoice revenue split by line project | 3–4 |
| 9 | C1a | Project pickers on invoice, bill, note, expense, revenue and manual-journal line forms; bulk import columns | 2 |
| 10 | C1b | Finance report "Project Profitability": revenue, direct cost, gross profit, margin %, budget by project, drill-down; screen, print, Excel | 2 |
| 11 | C1b | Report filters (item 63): project on P&L, GL and journal reports; account range on GL and TB; currency on registers | 1–2 |

Total about 18–24 working days. Each stage: focused smoke tests, then the full safe smoke suite at the end of each package, Vite build, local browser check (English and Arabic), screen/print/Excel parity, company isolation, permissions, audit and closed-period checks. Only `phpunit.smoke.xml`.

## 4. Tests to write

- Budget vs Actual equals posted journal totals per account and month, including negative actuals, reversed journals and imported history.
- Cost centre and project filters; another company's budget, account, centre or project refused (404/422).
- Commitment: partial billing, full billing, over-billing, cancelled and closed POs, foreign-currency PO at its saved rate, missing rate, service lines without an account, unlinked bills.
- Forecast: closed months lock to actuals, reopening a period does not silently change an approved forecast, original budget unchanged.
- Projects: split invoice across two projects posts two revenue lines; reversal keeps projects; closed-period edit refused; closed project not selectable; Taskly disabled still works; Taskly link to another company refused.
- Budget column on P&L equals Budget vs Actual.

## 5. Migrations (planned)

1. DoubleEntry `create_gl_budgets_tables` + permissions.
2. Account `create_finance_projects_table` + permissions.
3. Account `add_project_columns` (nullable FK `restrictOnDelete`, same rerun guard as the cost-centre migration).

Rollback: code-only rollback is safe (all columns nullable, new tables unused by old code). Never `migrate:rollback` on live.

## 6. Out of scope

Budget approval workflows with several levels, budget alerts or blocking of purchases, project timesheets or labour costing, project billing (Taskly claims stay as they are), PO line account picker (service commitments stay "no account" until a later request).

## 7. Results

| Stage | Result | Evidence |
|---|---|---|
| Before start | Full safe smoke suite OK: 809 tests, 19,305 assertions, 2 skipped | Run on 2026-12-24 after the controls batch |
| 1-3 (B1a) | Built locally. Migration `DoubleEntry 2026_12_24_000301_create_gl_budgets_tables` (tables `gl_budgets`, `gl_budget_lines`; permissions `manage-gl-budgets`, `approve-gl-budgets`). Accounting > Budgets list and account x month grid (spread, copy last year's actuals, cost centre, approve with maker-checker, back to draft, archive, delete draft, audit type `gl_budget`). Copy from Budget Planner (even spread, last month takes rounding, original unchanged). Finance report `budget-vs-actual` with Budget and Cost Centre filters, drill-down on Actual, print and Excel | `GlBudgetsTest` 5/5 (56 assertions); related regression 40 tests OK (GlBudgets, AuditCompanySeparation, FinanceReportsStep2, BankNameMask, AuditMasterRecords, CostCentre); Vite build OK |
| 1-3 browser (local Brill) | Budget created from 2025 actuals: every row equals its 2025 actual except the one changed by Spread (5200: 151,557.55 replaced by 1,200 = 100.00 x 12). Creator's Approve refused with the maker-checker message. Budget vs Actual 2026: Actual Net Profit -19,097.45, equal to the comparative income statement; 2025 actual -111,892.13 equal to its prior year. Print 200, Excel 200. Arabic pages RTL with the new text translated. Test budget, audit rows and session removed; language back to English | Screenshot of the report screen with filters |
| 4 (B1b commitments) | Built locally, no migration. `PoCommitments` (rules in section 8), Budget vs Actual columns Outstanding commitment / Actual + commitment / Remaining budget, rows "1200 (commitment: provisional stock mapping)" and "Committed, no account", Unknown row for missing rates, notes for header amounts, flags and unlinked bills; drill kind `po_commitments` (stock, none, unknown, all). Cost-centre filter shows "Excluded". Cancelled bills are left out of the unlinked count. 21 Arabic keys | `GlBudgetCommitmentsTest` 4/4 (52 assertions): partial, full and over-billing, draft bill not releasing, cancelled bill link removed, draft/cancelled/closed/deleted/out-of-period POs, foreign rate, missing rate, rate 1 flag, stock vs service, header amounts, unlinked bill with reference, cost-centre exclusion, print/Excel, company 4 isolation |
| 5 (B1b forecasts) | Built locally. Migration `DoubleEntry 2026_12_24_000302_add_actual_snapshot_to_gl_budget_lines` (nullable `actual_locked_at`; 000301's rerun check accepts it). `ForecastActuals`; route `double-entry.budgets.forecast`; closed months (from `accounting_period_locks`) take posted actuals on create, draft save and approval, and are refused server-side in the save transaction; an approved forecast cannot go back to draft; changed actuals flagged on the grid and in the report; report shows "Original budget" and "Forecast" columns. 16 Arabic keys | `GlForecastTest` 3/3 (70 assertions): closed months take actuals and refuse edits, source unchanged, open months save, maker-checker, approved kept, changed actual flagged, new version picks up the new actual, draft-source refusal, permission 403, other company 404 |
| 4-5 regression | OK: 56 tests, 7,699 assertions (budgets, commitments, forecasts, finance reports step 2, company separation, bank-name mask, cost centres, finance reports, period closing, purchase orders, audit master records). `npm run build` OK. Full safe smoke suite not rerun yet (planned at the end of B1) | 2026-12-24 |
| 4-5 browser (local Brill) | Temporary approved budget, issued PO (stock 10 x 100 less 50, service 2 x 200, shipping 15) and lock to 2026-11-30. Budget vs Actual: 1200 commitment 950, remaining 545; no-account row 400; total 1,350; note "15.00 net" header amounts; drill lists both PO lines with links; print and Excel 200. "Make forecast" made a draft forecast: months 2026-01 to 2026-11 read-only with the closed-month banner, 2026-12 editable, no "Move back to draft" once approved. Forecast report: Original budget 4,000 / Forecast 2,000 / Actual 1,250 for 4010. Arabic: right to left, new text translated. All temporary rows, audit row and session removed; lock back to empty; language back to English | 2026-12-24 |
| 6 (B1c) | Built locally, no migration. Optional Budget/Forecast and "Variance to budget" columns on Income Statement (Comparative), only when a budget is picked (registry `'budget' => 'optional'`, filter label "No budget column"). Shared read-only `BudgetAmounts` extracted from `BudgetReports`. Classic P&L page left out (codes 4000-5999 only). 4 Arabic keys | `GlBudgetStatementTest` 2/2 (29 assertions): unchanged by default, columns and variances, budget-only account row, all cost centres, budget net profit and actual net profit equal Budget vs Actual, forecast label, draft and other-company budgets 422, print and Excel. Regression 63 OK; build OK. Browser (local Brill, temporary budget removed): Dec 2026 budgeted net profit 1,550 on both reports, actual -525 on both, print/Excel 200, filter shows "No budget column" by default |

Notes from the browser check: the existing vendor Arabic uses "ميزانية" for Budget and "خلق" for Create; the new strings use "موازنة". Not changed (vendor translations).

## 8. B1b detailed design (reviewed by Codex 2026-12-24)

Stages 4 and 5 go in one local batch: both are read-only reports or budget data, neither posts a journal or changes stock, and both reuse the B1a tables and the Budget vs Actual report. They are built and tested as two separate stages so either can be held back.

Local data gap: Brill (664) has 1 purchase order (cancelled) and no PO-to-bill links (`purchase_order_invoice_items` is empty for every company). Tests create their own POs; the browser check needs temporary test POs, removed afterwards.

### Stage 4, Outstanding commitment (revised after Codex review, 2026-12-24)

| Point | Rule |
|---|---|
| Source | `purchase_orders` with `order_status` approved or issued, `deleted_at` null, same company. Draft, pending_approval, rejected, cancelled and closed POs commit nothing |
| Line amount | Net line value = `subtotal − discount_amount` (`subtotal` is gross, `PurchaseOrderCalculator.php:28`). Label: "net line commitment before document discount, shipping, adjustment and tax". The report shows the difference to PO grand totals as its own line, never allocated |
| Posted billed quantity | Sum of `purchase_order_invoice_items.quantity` for the line, joined to bills with status posted, partial, paid or overdue. Draft bills create links at conversion (`PurchaseOrderToInvoiceService.php:22`) but do not release the commitment. Named "posted billed quantity", because `PurchaseOrderItem::billed_quantity` and the PO billing status count all links and will differ by design |
| Outstanding | max(0, ordered − posted billed) / ordered x net line value. Over-billed lines: 0 and flagged. Partial receipts do not release anything |
| Account | The PO line has no purchase account, so the final GL account is not knowable. Stock products show under 1200 Inventory labelled "provisional stock mapping" (bills fall back to 1200 only when the bill line has no account, `JournalService.php:421`). Services and lines without a product show on "Committed, no account". A PO line account picker is a later release |
| Cost centre | PO lines and headers have no reliable cost centre. Commitments show only under "All cost centres". A filtered report shows the commitment column as "Excluded" with the note "commitments excluded because PO cost centres are unknown", never 0, and Remaining budget is marked incomplete |
| Month | `expected_delivery_date`, else `order_date`. Only months inside the report period |
| Currency | Base = line value x PO `exchange_rate` (foreign x rate = base, as `JournalService.php:23`). Missing or non-positive rate: Unknown, totals "known values only". Rate 1 on a non-base currency: counted but flagged "rate needs review". A later bill's rate is never used |
| Unlinked bills | Counts only: posted bills with no PO line link in the period, and separately those carrying a `purchase_order_reference` text but no line link ("possible match, review"). Never called a mismatch |
| Columns | Budget, Actual, Variance, Variance %, Outstanding commitment, Actual + commitment, Remaining budget = Budget − (Actual + commitment) |
| Drill | Commitment cell lists PO lines: PO number (link), item, ordered, posted billed, outstanding qty, amount, rate, flag |
| Exports | Same columns, flags and notes on screen, print and Excel |

### Stage 5, Forecast versions

| Point | Draft rule |
|---|---|
| Create | "Make forecast" on an approved budget: new `gl_budgets` row, kind forecast, `source_budget_id` set, status draft, its own name. The budget is not changed |
| Closed months | A month is closed when it falls inside the company's `accounting_period_locks` range (one contiguous range per company; reopening removes only the last month, `PeriodLock.php:168`). On create, and on save of a draft, closed months take posted actuals per account, month and cost centre, with the snapshot date stored. Edits to closed months are refused server-side inside the save transaction, not only in the grid |
| Open months | Start as a copy of the budget, editable in the same grid |
| Reopened month or changed actuals | An approved forecast is never rewritten. The report flags months whose actual now differs from the snapshot. To revise, the user makes a new draft version |
| Approval | Same maker-checker as budgets |
| Report | The Budget select in Budget vs Actual lists budgets and forecasts, labelled. A forecast report also shows "Original budget" so the user sees budget, forecast and actual side by side |
| Audit | Create, save, approve, archive recorded as `gl_budget` events with kind |

### Tests planned
Partial billing, full billing, over-billing, draft and cancelled bills not releasing, cancelled and closed POs, foreign-currency PO at saved rate, missing and rate-1 foreign rate, service line without account, stock line to 1200, month from delivery date and from order date, unlinked bill note, cost centre filter note, company isolation (other company's PO never counted), drill list, print and Excel parity. Forecast: closed months take actuals and refuse edits, open months editable, original budget unchanged, reopened month flagged but unchanged, maker-checker, forecast in report next to original budget.

### No migration expected
Stage 4 reads existing tables. Stage 5 uses `gl_budgets.kind` and `source_budget_id`, already created in B1a.

## 9. B1c + C1a detailed design (reviewed by Codex 2026-12-25)

B1c (stage 6) and C1a (stages 7-9) go in one local batch but stay separate stages. B1c only reads (a budget column on a statement); C1a changes shared posting paths. They touch different code, so either can be held back.

### Stage 6, budget column on the comparative income statement (B1c, Shakir #64)

| Point | Rule |
|---|---|
| Where | Finance report "Income Statement (Comparative)" only (`StatementReports::incomeStatementComparative`). The classic Profit & Loss page is left out for now: it limits accounts to codes 4000-5999 (`ProfitLossService.php:36`) while budgets use account category/type (`LedgerHelper`), so its totals could not match Budget vs Actual |
| How it appears | Only when the user picks a budget or forecast in the "Budget" filter (default none, so the report is unchanged). Adds "Budget" (or "Forecast") and "Variance to budget" for the current period only |
| Amounts | One shared read-only service, `BudgetAmounts`, extracted from `BudgetReports` and used by both reports: natural sign, every month the period touches, cost-centre filter respected. Accounts with a budget but no actual get a row |
| Rule | Budget Net Profit on the statement equals Budgeted Net Profit on Budget vs Actual for the same budget, period and cost centre; a test asserts it |
| Exports | Print and Excel show the same columns |
| Not included | Balance sheet budget column; commitments; classic P&L page |

### Stages 7-9, finance projects (C1a, first half of Shakir #51)

| Point | Rule |
|---|---|
| Project list | Table `finance_projects`: company (`created_by`), `code` (unique per company), `name`, `status` active/closed, optional `taskly_project_id` (unique per company), `creator_id`, timestamps; indexes (created_by, code) and (created_by, status). Page Accounting > Projects; permission `manage-finance-projects`. Taskly link/import only when Taskly is available to the company (`Industry.php:93`), checking both companies, uniqueness and stale links. Posting never queries Taskly |
| Columns | Nullable `project_id` (FK restrict) on `journal_entry_items` (index project_id, journal_entry_id), `sales_invoice_items`, `purchase_invoice_items`, `credit_note_items`, `debit_note_items`, `expenses`, `revenues`. Project table migrates before the FK columns. No backfill |
| Propagation rule | A project is carried only from a verified project-tagged source line onto its P&L journal line. AR, AP, bank, tax, inventory, GRNI and clearing lines stay null. Every other journal writer (retainers, commissions, POS, payroll, bookings, project payments, depreciation, GRNI, stock counts, Zoho import, balance-sheet service) stays unassigned: shown as "Not assigned", never guessed |
| Sales invoices | Revenue today is one credit per account using invoice-level subtotal and discount (`JournalService.php:156`, service `:289`). It becomes one credit per account + project + cost centre, from per-line net revenue; document discount and FX rounding are allocated deterministically (largest line takes the residual). AR and tax stay unsplit. Test: grouped credits equal the old journal totals to the cent |
| COGS | COGS today is one debit per invoice (`JournalService.php:1685`). It is split by the sales invoice line's project. Profitability is labelled recognised P&L, not project procurement cost |
| Stock bills | A 1200 Inventory debit keeps no project; stock bought for a project but not sold stays inventory and is outside project profit. The report says so |
| Notes and returns | Notes from returns copy the project through `original_invoice_item_id` (`PurchaseReturnItem.php:15`; listeners `CreateCreditNoteFromReturn.php:38`, `CreateDebitNoteFromReturn.php:38`). Cancellation notes copy it from the invoice line (`InvoiceCancellationService.php:185`, `:212`). No original line link: left unassigned and flagged, never a header guess |
| Reversals | `JournalReversal.php:75` copies `project_id`, as it does `cost_centre_id`. Tested on every reversal and cancellation path, COGS reversal included. Period-lock calls unchanged |
| Edits | Project changes only on drafts (bills: `PurchaseInvoiceController.php:400`; manual journals: `ManualJournalEntryController.php:114`; each document controller checked). Posted lines never edited; corrections by correction journal |
| Server checks | Company ownership and active status validated at save, import and posting. A closed project stays on historical lines and reversals |
| Audit | Project code in `AuditDocuments` snapshots, invoice and note lines included |
| Import | Journal bulk import (`JournalEntryDefinition`) optional `project_code` |
| Forms | Project picker on invoice, bill, credit note, debit note, expense, revenue and manual journal line forms; hidden when the company has no active project |

### Tests planned
B1c: column absent by default; present with a budget or forecast; budget net profit equals Budget vs Actual; budget-only account row; cost-centre filter; print and Excel. C1a: project CRUD, code unique per company, Taskly link of another company refused; multi-project sales invoice: revenue per project, totals equal the old journal to the cent, discount and FX residual; COGS per project; bill expense project and stock line null; notes from returns and cancellations copy the project, missing link flagged; expense and revenue; manual journal P&L line accepted, balance-sheet line refused; every reversal copies; draft-only edits; closed project refused for new lines; cross-company id refused at save, import and posting; audit snapshot; import column; "Not assigned" for untagged writers; existing documents unchanged; full-year project P&L timing.

### Migrations expected
`finance_projects` table plus permission, then `project_id` columns on the seven tables. B1c needs none.

## 10. C1a build order (reviewed by Codex 2026-12-25)

C1a follows the section 9 rules, as changed below. It is built in sub-stages, each with its own tests, so any one can be held back. When no line of a document has a project, the existing posting path runs unchanged, so the journal is line-for-line what it is today. That is the main regression guard, and it is tested by full journal-line snapshots on every changed source path.

### Facts found in the code
- Sales invoice lines (`sales_invoice_items`) have no account and no cost centre; the cost centre is on the invoice header. Discounts are per line (fixed or percentage), summed by `SalesLineAmounts::totals()` (`app/Services/SalesLineAmounts.php:34`, `:61`); there is no separate header discount. Revenue is one credit to 4100 (product invoice, `JournalService.php:157`) or the service revenue account (`:289`).
- Bill lines already group per account + cost centre in `purchaseLineDebits` (`JournalService.php:396`) with a rounding target at `:439`.
- Debit notes group per account + header cost centre (`:1099`). Credit notes post one aggregated sales credit (`:1204`); `credit_note_items` has no account and no invoice-line link.
- Expenses and revenues are single-line documents with a header cost centre (`:853`, `:795`).
- Return lines carry `original_invoice_item_id` (sales and purchase).
- Draft invoice edits delete and recreate lines (`SalesInvoiceController.php:397`); manual journal edits do the same (`ManualJournalEntryController.php:114`).

### Rules added by the review
1. **Eligible accounts:** the same revenue and expense categories as `CostCentres::carries` (`CostCentres.php:56`), COGS included when classified as expense. Generated balance-sheet lines (AR, AP, bank, tax, inventory, GRNI, clearing) get null. A project entered explicitly on an ineligible manual-journal line is refused with a message, not silently dropped.
2. **Sales split:** each line's net before tax (after its own fixed or percentage discount, as `SalesLineAmounts` computes it) goes to its account + project + header cost centre group. Groups are converted to base currency; only the FX rounding residual goes to the last group, so credits equal the old single credit to the cent. Tax and AR unchanged. COGS splits the same way.
3. **Credit notes:** cancellation copies the project while it creates each note line (`InvoiceCancellationService.php:186`), never by position later. Return-generated notes follow `original_invoice_item_id` (`CreateCreditNoteFromReturn.php:39`, `CreateDebitNoteFromReturn.php:39`). A manual note stays unassigned unless the user picks a project. The aggregated revenue and COGS credit splits only when at least one note line has a project.
4. **Bills and debit notes:** project joins the ordinary debit group key; GRNI, variance and Inventory lines stay null even when the bill line has a project; the existing rounding target is kept. Debit notes get the same grouped-total and residual tests.
5. **Every other writer stays null, on purpose:** year-end closing (`BalanceSheetService.php:389`), Zoho history (`ZohoJournalWriter.php:49`), POS and POS COGS, payroll, retainers, commissions, bookings and module payments, project payments, depreciation, stock count, GRNI, stock transfer, customer and vendor payments, bank transfers. Each is listed in the tests as "Not assigned". Journal bulk import (`JournalEntryDefinition.php:81`) takes an optional explicit `project_code`; no inference anywhere.
6. **Edits that recreate lines** (draft invoice edit, manual journal edit, invoice duplicate `SalesInvoiceController.php:679`, shared creation `SalesInvoiceService.php:128`, PO-to-bill conversion `PurchaseOrderToInvoiceService.php:25`) carry the project through. A closed project already on an unchanged draft line is kept; assigning a closed project anew is refused.
7. **Migration B:** time it on erp_live_copy (production-sized) and check lock behaviour before release; split per table if slow. No `ALGORITHM=INPLACE` assumption. Code works with every `project_id` null, so a failed release needs no rollback of data.

### Sub-stages

| # | What | Main files | Tests |
|---|---|---|---|
| 7 | Project list: migration A (`finance_projects`, permission `manage-finance-projects`), model, controller, Accounting > Projects page (create, edit, close, reopen), optional Taskly link (only when Taskly is available for the company; both sides same company; one finance project per Taskly project), audit rows | new DoubleEntry migration, `FinanceProject`, `FinanceProjectController`, `Projects/Index.tsx`, routes, menu, `AuditPresenter`, ar.json | CRUD; code unique per company; other company's project and Taskly project refused; closed project hidden from pickers; permission 403 |
| 8a | Columns and plumbing: migration B (nullable `project_id`, FK restrict, seven tables; index `journal_entry_items(project_id, journal_entry_id)`), `Projects::forLine()` helper (rule 1), `JournalReversal` copies `project_id`, `AuditDocuments` shows project code | new migration, `Projects` helper, `JournalReversal.php:75`, `AuditDocuments.php` | reversal keeps project (closed too); balance-sheet line drops it; audit snapshot; migration timing on erp_live_copy |
| 8b | Sales invoices and their forms together: project picker on `Sales/Create` and `Sales/Edit` lines, `Store/UpdateSalesInvoiceRequest` validation, duplicate and shared creation carry it; revenue, service revenue and COGS split (rule 2); cancellation notes copy it (rule 3) | `JournalService` sales, service, COGS creators; `SalesInvoiceController`, `SalesInvoiceService`, requests, Sales pages; `InvoiceCancellationService` | no-project snapshot identical (product, service, foreign currency); fixed vs percent discount; tax; FX residual; zero and net-negative groups; edit and duplicate keep project; cancellation reverses per project |
| 8c | Bills and debit notes with their forms (`Purchase/Create`, `Purchase/Edit`, debit note Create; `Store/UpdatePurchaseInvoiceRequest`, note request), PO conversion, purchase return listener (rule 4) | `purchaseLineDebits`, debit note creator, `PurchaseInvoiceController`, `PurchaseOrderToInvoiceService`, `CreateDebitNoteFromReturn`, pages and requests | no-project snapshot; GRNI and Inventory stay null; rounding target; debit-note residual |
| 8d | Credit notes, expenses, revenues, manual journals, import with their forms (credit note Create; expense and revenue Create and Edit; both manual journal Create/Edit; `Store/UpdateExpenseRequest`, `Store/UpdateRevenueRequest`, `StoreJournalEntryRequest`, `Store/UpdateManualJournalEntryRequest`), sales return listener, credit-note COGS | matching creators, controllers, pages, requests, `CreateCreditNoteFromReturn`, `JournalEntryDefinition` | no-project snapshots; note from return keeps project; manual note unassigned; manual journal ineligible line refused; edit keeps project; import unknown or other-company code refused |
| 9 | Server checks sweep: cross-company and closed-project ids refused at request and at service level on every path; every other writer confirmed null; full safe smoke suite | all of the above | cross-company at both boundaries; "Not assigned" list for other writers |

### Order and safety
- Migration A before B. No backfill; every existing row keeps `project_id` null, so all current reports are unchanged.
- Period-lock and posting checks are not touched; a project never opens a path to edit a posted line.
- Rollback: migration B down (drop columns), then migration A down (table and permission).
- Single nullable project per line. Odoo's percentage distribution across several projects is not in this release.

### Results so far (2026-12-25)
| Sub-stage | Result |
|---|---|
| 7 Project list | Built in the Account package next to cost centres (System Setup > Projects): migration `2026_12_25_000401` (table + 4 permissions), `FinanceProject`, `FinanceProjectController`, `FinanceProjectRequest`, `FinanceProjects` (Taskly options only when Taskly is active for the company), pages, audit type `finance_project`, deletion through `DeletionGuard` (a used project can only be closed), 18 Arabic texts. `FinanceProjectListTest` 7 tests pass. Browser: page opens, a project was created through the dialog, Taskly column shows for Brill; test row, audit row and session removed |
| 8a Columns and plumbing | Migration `2026_12_25_000402` adds `project_id` (FK restrict) to the 7 tables plus index `journal_entry_items_project_entry_index`; locally 2.4 s; rollback and rerun tested (the down drops the foreign keys before the index). `Projects` helper (`forLine`, `forEnteredLine`, `resolve`, `options`); `JournalReversal` copies `project_id`; audit snapshots show `project_id` on invoice, bill, note, journal lines and expense/revenue; `AuditLabels` names it from `finance_projects`, with a `cwip_cost` override to `cwip_projects`. `FinanceProjectPostingTest` 5 tests pass. Regression (Audit, CostCentre, Reversal, ManualJournal, JournalApproval, FinanceProject): 179 tests OK. Build OK |
| 8b Sales invoices | Built 2026-12-26 (section 11): `projectGroups` / `salesRevenueGroups` split in `JournalService` (product, service, COGS), untagged path unchanged; tagged header/line mismatch, negative line or zero total refused; line project saved in `SalesInvoiceService::createItems` and the draft edit (closed project only on its own line id); request rules; duplicate refused with a closed project; recurring copy keeps only active projects; cancellation note lines copy the project; picker on Create/Edit; project code on View/Print; 7 Arabic texts. `FinanceProjectSalesTest` 13 tests pass. Regression (Sales, Invoice, Cancellation, Recurring, CostCentre, Audit, CreditNote, FinanceProject, Repair, PostingAllOrNothing) 260 tests OK. Build and type check of changed pages OK. Browser: picker shows on the invoice form with the company's active projects and a choice sticks; temporary projects and session removed. View/Print display not browser-checked |
| 8b gaps closed | 2026-12-26: real proposal and retainer conversions give invoice lines with no project; an ordinary sales return gives a credit note and journal with no project (8d adds it); `FinanceProjectSalesTest` 14 tests OK. Browser: the invoice View page shows "Project: QA-VIEW"; Brill prints with its custom invoice template, which by rule 11 does not show the project (the default print layout does). Temporary project, invoice and session removed. |
| 8c Bills and debit notes | Built 2026-12-26 (section 12, Codex review adopted): project joins the bill group key (account + cost centre + project) and the debit-note key (account + header cost centre + project); untagged keys, rounding target, largest-group residual and the GRNI/variance array unchanged; GRNI, price variance, Inventory 1200, tax and A/P stay unassigned. Bill form and edit (closed project kept only on the same line id), manual debit note form (project refused on a non-expense account or another company), return-to-debit-note copies the original line project, bill cancellation note keeps it, the draft account repair refuses moving a tagged line to an account without projects. View and print show the project. Imports write no project. `FinanceProjectPurchaseTest` 11 tests + 1 GRNI test OK; regression 303 tests OK; tsc clean for changed pages; build OK. Browser: bill and debit note forms show the picker and keep the choice (temporary project and session removed). Existing defect found: debit notes in a foreign currency posted document amounts unconverted; **fixed 2026-12-26** at the user's request (see the log). |
| 8d-9 | 8d planned (section 13), waiting for the Codex review |

### Not in C1a (goes to C1b)
Project profitability report, project filter on existing reports (#63), Taskly import of many projects at once, BOQ claim paths (checked in C1b).

## 11. Sub-stage 8b detailed plan: projects on sales invoices (reviewed by Codex 2026-12-26)

8b is the only C1a step that changes how an existing journal is built. Everything else in it is a form field or a copied column.

### What the code does today
- Product invoices post through `createSalesInvoiceJournal` (`JournalService.php:111`), service invoices through `createServiceInvoiceJournal` (`:246`). Each posts: Dr 1100 AR (total), one Cr revenue line (`invoiceRevenueAccount`, header subtotal minus header discount, header cost centre), one Cr 2210 tax line. All in base currency through `baseAmount()`.
- The revenue account is chosen per invoice, not per line, so the only new split key is the project (the cost centre is a header field).
- Header `discount_amount` is the sum of line discounts (`SalesLineAmounts::totals`, `app/Services/SalesLineAmounts.php:61`); there is no separate document discount. Zoho-imported invoices may not follow this.
- COGS (`createSalesCOGSJournal`, `:1679`) is one Dr 5100 / Cr 1200 pair; the amount is quantity x product purchase price summed without rounding.
- Lines are saved in three places: `SalesInvoiceService::createItems` (`app/Services/SalesInvoiceService.php:128`, used by store and conversions), `SalesInvoiceController::createInvoiceItems` (`:447`, used by draft edit, which deletes and recreates lines at `:396`), and `duplicate` (`:679`, `replicate()` of each line).
- Cancellation (`InvoiceCancellationService::sales`) reverses the posted journals with `JournalReversal` (which now copies `project_id`) and creates an applied credit note whose lines are copied at `:186`.
- Other callers of the two creators: `ConvertSalesRetainerListener.php:21` (retainer to invoice) and `RepairDoubleEntryReports.php:101`.

### Rules
1. **No project, no change.** When no line of the invoice has a project, the creators run exactly the current code path. A test compares the full journal (account, cost centre, project, debit, credit, description per line, in order) before and after for a product, a service and a foreign-currency invoice.
2. **Revenue split.** When at least one line has a project: target = `baseAmount(header subtotal - header discount)` (the same total as today). Group lines by project (null is its own group, "Not assigned"); a group's weight is the sum of its lines' net before tax (quantity x price - line discount). Each group gets target x weight / total weight, rounded to 2 decimals; the last group in a fixed order (projects by id, null last) takes the residual, so the credits equal the old single credit to the cent. Each group keeps the header cost centre and the same description.
3. **Edge cases.** If the total weight is 0 or the groups have mixed signs (one positive, one negative), the invoice posts on the current single-line path, unassigned, and nothing is guessed. If header discount differs from the sum of line discounts (an imported invoice), the split still goes ahead: each group gets its share of the header target, so the total stays right; a test covers this case.
4. **COGS split.** Same rule: total = today's total; groups by line project; weight = quantity x purchase price; rounding residual to the last group. Inventory 1200 stays one unassigned credit.
5. **Unchanged lines.** AR, tax and inventory lines never carry a project.
6. **Project check at posting.** `Projects::forLine()` on each revenue and COGS line (a project of another company stops the posting; a closed project already on a draft line posts).
7. **Saving lines.** `project_id` is saved in both line writers. The request (`StoreSalesInvoiceRequest`, `UpdateSalesInvoiceRequest`) accepts `items.*.project_id` as nullable integer; the controller/service passes each through `Projects::resolve($value, $keepIds)` where `$keepIds` is the projects the draft already had (so a closed one may stay on an unchanged line; a new choice must be active). Another company's id is refused at the request (exists rule scoped to the company) and again in `resolve`.
8. **Duplicate** keeps an active project and drops a closed one (a duplicate is a new choice).
9. **Conversions.** Quotation-to-invoice and retainer-to-invoice lines have no project (quotations and retainers have no project field); unchanged.
10. **Cancellation.** The reversal copies each line's project (already done in 8a). The credit note lines copy `project_id` from the invoice lines when they are created.
11. **Forms.** `Sales/Create.tsx` and `Sales/Edit.tsx` (line table `components/InvoiceItemsTable.tsx`) get a Project column with a select, shown only when the company has at least one active project or the draft already has one. Edit passes `Projects::options($keepIds)`. `View.tsx` and `Print.tsx` show the project code on a line when it has one.

### Tests (new file `FinanceProjectSalesTest`)
- no-project journal snapshot identical for product, service and foreign-currency invoices (rule 1);
- two projects plus an unassigned line: revenue credits sum to the old credit to the cent; each group right; fixed and percent discounts; tax line unchanged;
- foreign currency with a rate that produces a rounding residual;
- zero-weight and mixed-sign invoice falls back to one unassigned line;
- header discount different from the line sum (imported shape);
- COGS split and residual; inventory line unassigned;
- store and update: another company's project refused (request and service); closed project refused as a new choice, kept on an unchanged draft line;
- draft edit and duplicate keep projects (duplicate drops a closed one);
- cancellation: reversal lines carry the same projects and amounts; credit note lines carry the project;
- posting refuses another company's project placed directly on a line.

### Files
`JournalService.php` (two revenue creators, COGS creator, one private helper for the split), `SalesInvoiceService.php`, `SalesInvoiceController.php` (store, edit props, update, duplicate, show/print props), `StoreSalesInvoiceRequest.php`, `UpdateSalesInvoiceRequest.php`, `SalesInvoiceItem` model fillable, `InvoiceCancellationService.php`, `Sales/Create.tsx`, `Sales/Edit.tsx`, `components/InvoiceItemsTable.tsx`, `types.ts`, `View.tsx`, `Print.tsx`, ar.json.

### Changes after the Codex review (2026-12-26)
These replace the matching rules above where they differ.
- **Rule 1:** the untagged path stays inside an `if (no tagged lines)` branch with the same writes, order and amounts. The repair command (`RepairDoubleEntryReports.php:88`) can recreate a missing revenue journal; it is tested on a tagged invoice.
- **Rule 2:** the allocation target is the existing rounded revenue amount (`baseAmount(subtotal - discount_amount)`); weights are each stored line's net after its own discount; residual to the last group (projects by id, unassigned last); AR is checked to equal the revenue groups plus the existing tax line.
- **Rule 3 (replaced):** a tagged invoice is refused at posting, with a clear message, when the header does not match its lines (header subtotal or discount differs from the line sums by more than 0.01, the imported Zoho shape at `ZohoSalesInvoiceService.php:321`), when any line net is negative, or when the total net is 0. Nothing falls back to an unassigned line silently. Groups worth 0 are skipped. Zoho history journals are never rewritten.
- **Rule 4:** the COGS target for a tagged invoice is today's total rounded to 2 decimals; groups rounded, residual to the last group. The untagged COGS path is unchanged.
- **Rule 7:** `Projects::resolve()` runs inside `SalesInvoiceService::createItems()` and inside the draft-update transaction before the old lines are deleted. A closed project may stay only on the same line: the edit form sends each line's `id`; a closed project is accepted only when that line id belongs to this invoice and already had that project. Moving a closed project to another line is refused.
- **Other writers** (proposal conversion `SalesProposalController.php:310`, retainer conversion `RetainerController.php:516`, bulk and Zoho imports) create lines without a project; tested to stay null. Recurring invoices (`RecurringScheduleService.php:147`) copy a project only when it is active and of the same company; a closed one is left empty on the new invoice.
- **Rule 8 (replaced):** duplicating an invoice whose lines have a closed project is refused, with a message naming the project; the user changes the lines first.
- **Rule 10:** cancellation keeps the split through `JournalReversal`; note lines copy the project. Ordinary sales returns still post the aggregated credit-note journal until 8d, so project profit is not net of returns until then; the C1b report must say so if 8d is not done.
- **Rule 11:** Edit keeps each line's `id` and `project_id` in form state. Custom print templates are left unchanged; only the default view and print show the project code.
- **Added tests:** repair recreating a tagged revenue journal; recurring copy of a closed project; moving a closed project to another line; proposal and retainer conversion stay null; Zoho-shape mismatch refused; zero-value group skipped; cancellation versus an ordinary return; exact stored amounts and order for untagged invoices.

## 12. Sub-stage 8c plan: projects on bills and debit notes (reviewed by Codex 2026-12-26)

### What the code does today
- Bills already post one debit per **account + line cost centre** (`JournalService::purchaseLineDebits`, about line 489), each line's net after its own discount, converted with `baseAmount()`, and the rounding difference goes to the **largest** group. GRNI and price-variance lines (C2, switched off) are fixed amounts added separately.
- Debit notes post one credit per **account + header cost centre** (`createDebitNoteJournal`, about line 1158), same largest-group rounding, no currency conversion.
- So unlike 8b, no single-line path has to be split: adding the project to the group key is enough, and an untagged document keeps exactly today's keys, amounts and order.

### Rules
1. **Group key:** bills `account + cost centre + project`, debit notes `account + header cost centre + project`. The project goes through `Projects::forLine`, so a line falling back to Inventory 1200 (a balance-sheet account) gets no project.
2. **Rounding:** keep the existing rule (residual to the largest group). With no project on any line the groups, amounts and order are identical to today; tested with a full line snapshot.
3. **Stays unassigned:** A/P, tax, Inventory 1200, GRNI and price-variance lines, even when the source bill line has a project.
4. **Bill save paths:**
   - `StorePurchaseInvoiceRequest` / `UpdatePurchaseInvoiceRequest`: `items.*.project_id` nullable, exists in `finance_projects` of the company.
   - `PurchaseInvoiceController::createInvoiceItems`: `Projects::resolve()` per line inside the existing transaction; on edit, a closed project is kept only on the same original line id (as for cost centres, `$oldLines` keyed by line id), never moved.
   - Create/Edit pages pass `projects` to the shared `InvoiceItemsTable` (the picker already exists from 8b).
   - PO conversion (`PurchaseOrderToInvoiceService.php:25`) creates lines with no project: PO lines have none. Tested null.
   - Recurring purchase copies already drop a closed or foreign project (8b).
   - Bills have no duplicate action (checked: no route or controller method), so no duplicate rule is needed.
5. **Debit note save paths:**
   - Manual debit note (`DebitNoteController` store, about line 243): optional project per line from the request; no project unless the user picks one.
   - Return to debit note (`CreateDebitNoteFromReturn.php:39`): copy `project_id` from `originalInvoiceItem`, the same way it already copies `account_id`. No original line means no project.
   - Bill cancellation (`InvoiceCancellationService.php:213`): add `project_id` to the copied fields. Closed-month cancellation reverses through `JournalReversal`, which already copies the project.
   - The line-account fix on a draft debit note (`DebitNoteController.php:327`) changes only the account; the project stays.
6. **Server checks:** another company's project is refused at the request and in `Projects::resolve()`/`forLine()`; a closed project can't be newly chosen.
7. **Audit:** bill and debit-note line snapshots already include `project_id` (8a).

### Tests (new `FinanceProjectPurchaseTest`)
- Untagged bill and untagged debit note: full journal snapshot identical to today (stock line to 1200, service lines to expense accounts, tax, foreign currency).
- Tagged bill: two projects plus one untagged service line, split per account + project; stock line on 1200 stays unassigned; totals equal to the cent; residual on the largest group; foreign currency.
- Debit note: manual with a project; from a purchase return copying the original line's project; untagged when the original line has none.
- Bill cancellation: reversal per project (closed month) and the cancellation debit note keeps the projects.
- Edit keeps a closed project on its own line and refuses moving it; another company's project refused on store, update and at posting.
- PO conversion gives lines with no project.
- C2 GRNI on (test only): GRNI and variance lines stay unassigned while the remaining expense line keeps its project.

### Changes after the Codex review (2026-12-26)
- **Bills:** the project joins only the ordinary group key. The target, the largest-group choice and the GRNI/variance `fixed` array (its merge and residual) stay exactly as they are. Tests check line order and stored amounts, including a foreign-currency rounding tie and a fully GRNI-matched bill.
- **Debit notes in a foreign currency:** `createDebitNoteJournal` posts the document amounts without converting them, although the form takes a currency and rate. This is an **existing defect**, recorded separately and not fixed in 8c; foreign-currency debit-note posting is not treated as verified.
- **GRNI price variance stays unassigned**, even when its account is an expense account. A fully matched project bill can therefore end with no project-tagged expense; C1b's profitability report must say so.
- **Imports stay unassigned:** bulk bill import (`PurchaseInvoiceDefinition.php:87`), Zoho bills (`ZohoBillService.php:262`), bulk debit-note import (`DebitNoteDefinition.php:156`) and Zoho vendor credits (`ZohoVendorCreditService.php:94`) write no project. Recurring purchase copies drop closed or foreign projects (tested for purchase too). No POS purchase writer exists.
- **Bill edit:** `$oldLines` loads each old line's cost centre **and project**. A closed project is allowed only when the same submitted line id already held it. Projects are resolved before the old lines are deleted, inside the transaction.
- **Draft debit-note account repair** (`DebitNoteController.php:327`): changing a line that has a project to an account that can't carry one (for example Inventory 1200) is refused with a message, so the project is never silently lost at posting.
- **Added tests:** account repair to Inventory on a tagged line; imports stay untagged; recurring bill with a closed project; duplicate and foreign old line ids; partly and fully GRNI-matched tagged bills; negative variance; largest-group rounding tie; foreign-currency debit note documented as the existing defect.

### Out of 8c
Credit notes from returns, credit-note COGS, expenses, revenues, manual journals and imports (8d); project reports (C1b).

## 13. Sub-stage 8d plan: credit notes, expenses, revenues, manual journals (reviewed by Codex 2026-12-26)

### What the code does today
- **Credit note journal** (`JournalService::createCreditNoteJournal`, about line 1276): one revenue debit to 4100 for `subtotal - discount` with the header cost centre, one tax debit, one A/R credit. No per-line split, and **no currency conversion** although the form takes a currency and rate (the same defect just fixed for debit notes; the local live copy has no foreign-currency credit notes).
- **Credit note COGS** (`createCreditNoteCOGSJournal`, about line 2000): one 5100 debit and one 1200 credit of `sum(quantity x purchase_price)`, unrounded.
- **Expense / revenue** (`createExpenseEntryJournal` about 911, `createRevenueEntryJournal` about 842): one record = one expense or revenue line plus one bank line, already converted with `baseAmount`; the cost centre is on the record.
- **Manual journals:** two writers, `ManualJournalEntryController` (DoubleEntry; edit deletes and recreates lines with `$oldLines` cost centres, about line 112) and `JournalEntryController::store` (Account, about line 119).
- **Credit note lines** are written by `CreditNoteController` store (about line 230), `CreateCreditNoteFromReturn` (no project today) and invoice cancellation (copies the project since 8b).

### Rules
1. **Credit note revenue split:** same pattern as 8b. If no line has a project, keep today's single 4100 line unchanged. Otherwise split the revenue debit per project with `projectGroups()` on each line's net (`quantity x unit_price - discount_amount`), header cost centre on every group, residual to the last group; refuse a tagged note whose line sums do not match its header (as in 8b).
2. **Credit note COGS split:** untagged keeps the single 5100 debit; tagged splits the 5100 debit per line project with the rounded total as target; Inventory stays one credit.
3. **Credit note currency:** fix the same defect as debit notes in the same change (convert with `baseAmount`, A/R = total x rate, tax = tax x rate, revenue takes the rest, currency snapshot on the journal); a note in the company currency posts the same amounts as before. Ask Codex whether to do it here or as a separate step.
4. **Return to credit note** (`CreateCreditNoteFromReturn`): copy `project_id` from `originalInvoiceItem`; no original line means no project. Also copy the invoice's currency and rate, as now done for debit notes.
5. **Manual credit note:** optional project per line from the form; validated with `Projects::resolve()`; empty unless the user picks one.
6. **Expenses and revenues:** one `project_id` on the record (column exists since 8a). Create and Edit get a project picker; `Projects::resolve()` with the record's own current project as the only kept closed project; the journal's expense or revenue line gets `Projects::forLine()`, the bank line never does.
7. **Manual journals:** `items.*.project_id` on both writers; `Projects::forEnteredLine()` refuses a project on a balance-sheet line; DoubleEntry edit keeps a closed project only on the same original line id (load `$oldLines` projects too, as for bills).
8. **Imports and other writers stay unassigned:** bulk credit-note, expense, revenue and journal imports, Zoho credit notes, Zoho journals, year-end closing, payroll, POS, depreciation, stock counts, payments.
9. **Audit:** expense, revenue, credit note and journal line snapshots already include `project_id` (8a).

### Tests (new `FinanceProjectOtherTest`)
- Untagged credit note, expense, revenue and manual journal: journal lines identical to today (full line snapshot).
- Tagged credit note: revenue and COGS split per project, totals to the cent, residual rule; mismatch refused.
- Return credit note copies the original line project; the 8b return test changes from "no project until 8d" to "project copied".
- Foreign-currency credit note posts in the company currency; company-currency note unchanged.
- Expense and revenue: project saved on create and edit, closed project kept only on the same record, foreign project refused, journal line tagged and bank line not.
- Manual journal: project on an expense line saved and posted; refused on a bank line; closed project kept on the same line id on edit and refused when moved; both writers.
- Imports untagged (static check, as in 8c).

### Changes after the Codex review (2026-12-26)
- **Order:** the credit-note currency fix is built and tested first, on its own; the project split is layered on top. Note `total_amount`, `balance_amount` and applications stay in the document currency; only the journal amounts and its currency snapshot become company currency. Tests include a foreign note applied to a customer payment and the A/R ledger-to-subledger check.
- **Revenue account of credit notes (existing mismatch, not changed):** credit notes always debit 4100, even when the invoice used another revenue account. History and untagged notes are not changed. Tagged notes also keep 4100; the C1b profitability report must flag notes whose invoice used a different revenue account, so account-level project profit is not presented as exact.
- **Credit-note COGS:** split on the rounded stored total, residual to the last group, Inventory one credit. It uses the product's current purchase price (as today), not the original sale's cost; C1b must say so. Tests: fractional and zero-cost items.
- **Return notes:** project from each return line's `originalInvoiceItem`; currency, base currency and rate from the tenant-scoped original invoice. Cancellation stays separate (reversal). Both routes tested.
- **Expenses and revenues:** resolve the project on create/edit; an explicit project on a GL account that can't carry one is refused (`forEnteredLine`), not silently dropped; the same check runs again at posting in case the account changed. Only the P&L line is tagged, never the bank line.
- **Manual journals:** DoubleEntry edit loads each old line's project by id before deleting, refuses duplicate or foreign line ids, keeps a closed project only on the same line id. Account `JournalEntryController::store` also uses `resolve()` + `forEnteredLine()`. C3 approval and posting keep the saved project; reversal keeps it.
- **Imports:** the optional journal `project_code` promised in section 10 is **deferred** (open item for C1b); bulk journal import writes no project today. Credit-note, expense, revenue and Zoho writers stay null; tests run a real import where a test harness exists, otherwise check the written rows.
- **Added tests:** linked note with a non-4100 invoice revenue account (stays 4100, untouched); foreign note applied to a payment; return from a foreign invoice; cancellation versus normal return; fractional and zero COGS; tagged expense or revenue moved to a balance-sheet account; duplicate manual line ids; C3 approval then posting; a real import run.

### Results (2026-12-26, local, not committed)
- **Built:** credit-note currency fix (journal in company currency at the note's rate; the note keeps its own currency); credit-note revenue and COGS split per project, untagged notes unchanged; return notes copy the project from the original invoice line and the currency/rate from the tenant-scoped invoice; project picker on manual credit notes, expenses, revenues (Create and Edit) and both manual-journal forms; posting re-checks the expense/revenue account.
- **Tests:** new `FinanceProjectOtherTest` (16): untagged note/expense/revenue/journal unchanged; tagged note split to the cent; mismatch refused; foreign note in company currency; foreign note applied to a payment (invoice settled, A/R nets to zero); return from a USD invoice keeps USD 3.64 and the project; return note on an invoice with another revenue account still debits 4100; expense/revenue tag only the P&L line, foreign/closed/balance-sheet refused, closed kept on the same record, posting refuses a changed account; manual journals on both writers, closed project kept only on the same line id, duplicate ids refused; C3 approval then posting keeps the project; imports write no project. `FinanceProjectSalesTest` return test now expects the project copied (14 pass).
- **Existing defect found, not fixed:** `credit_note_items.quantity` and `sales_invoice_items.quantity` are `int`, while the forms accept 0.01. A fractional quantity is cut on save while the header keeps the fraction. An untagged note then posts the header totals; a tagged note is refused by the mismatch check. Needs its own fix (decimal column plus a data check), not part of 8d.
- **Regression and browser:** regression group 394 tests OK (13.5 min, no browser activity). Browser on local Brill with temporary project QA-8D: the picker shows and keeps the choice on Credit Note Create, the Expense and Revenue dialogs, Account Journal Create and DoubleEntry draft journal (after choosing account 5200). Nothing saved; project, session and server removed.
- **Type check:** the changed package pages raise only errors that already existed before (`usePage<CreateProps>` and a date `instanceof`); `npm run build` passes.

### Out of 8d
Project profitability report and report filters (C1b); Taskly import of many projects (C1b).

## 13a. Stage 9 results: server-check sweep and full smoke (2026-12-26, local, not committed)
- **Full safe smoke suite before the fixes:** 880 tests OK, 2 skipped (the usual two), 0 failures; page check opened 437 pages, 0 server errors.
- **Read-only review of every project writer** found two defects, both fixed:
  1. Sales invoice edit did not refuse a line id sent twice or a line id of another invoice, so a closed project could be copied onto a second line. Now refused ("The selected invoice line is not available."), as for bills and manual journals.
  2. A project on a bill line posting to Inventory (stock line without an account) or another balance-sheet account was accepted and then silently dropped at posting. Now refused on save, and posting stops with an error if such a project is still there. The 8c test now expects the refusal.
- Everything else passed the review: company scoping of every project lookup and request rule, closed-project rule, credit/debit notes, expenses/revenues, both journal writers, reversals, cancellations, return listeners, duplicate and recurring copies, imports, mass assignment, Projects page (no IDOR, delete refused when used).
- **After the fixes:** 3 new tests; focused project tests 60 OK; regression group (sales, purchases, GRNI, three-way, invoices, bills, audit, cost centres, returns, recurring, debit notes, period locks) 319 OK. Arabic messages added.

## 14. C1b plan: project profitability and report filters (reviewed by Codex 2026-12-26)

Shakir items: #51 project profitability (second half), #63 report filters. Starts after stage 9 (server-check sweep and the full safe smoke suite on C1a).

### Facts found in the code
- Projects reach the ledger only as `journal_entry_items.project_id`, on income and expense lines (8a-8d). Balance-sheet, tax, A/R, A/P, Inventory and GRNI lines never carry one.
- `CostCentreReports::profitLossByCostCentre` already builds a P&L matrix by dimension (centres as columns when there are 8 or fewer, otherwise rows), with "Not assigned", drill-down via `DrillDown::ledgerLines(..., $costCentre)` and the `LedgerHelper::incomeGroup()` classification shared with the finance income statement.
- The registry marks dimension reports with `'cost_centres' => true`; the filter value is validated in `FinanceReportRegistry` (about line 149).
- `gl_budget_lines` has `cost_centre_id` but **no project**. Budget by project is not possible without a new column.
- Classic Trial Balance / General Ledger (`TrialBalanceService`) show the line cost centre; finance registers (`sales-register`, `credit-notes-register`, `payments-made`) have no currency filter.

### Stage 10: Project Profitability report (finance report, section Statements)
1. **Source:** posted journal lines with a project, company-scoped, journal date in the period. Reversals and cancellations net out naturally.
2. **Layout:** one row per project plus "Not assigned"; columns Revenue, Cost of sales, Other direct costs, Gross profit, Margin %. Groups use `LedgerHelper::incomeGroup()`, the same classification as the finance income statement. Margin % is "n/a" when revenue is 0, never a division by zero.
3. **Filters:** period, project (all or one), cost centre, "include closed projects" (default yes, since history matters).
4. **Totals check:** sum of project rows + Not assigned = the finance income statement's revenue, cost and net profit for the same period and cost centre. Tested.
5. **Drill-down:** each amount opens the journal lines (extend `DrillDown::ledgerLines` with an optional project), and from there the source document.
6. **Disclosures shown on screen, print and Excel** (each with a count for the period where it can be counted):
   - credit notes debit 4100 even when the invoice used another revenue account (count of tagged notes whose invoice had another revenue account);
   - credit-note cost of sales uses the product's current purchase price, not the original sale's cost;
   - bill lines matched to GRNI post to GRNI/Inventory, so their cost has no project (count of tagged bill lines with a GRNI match);
   - stock bought for a project and not yet sold stays in Inventory and is not in project cost;
   - POS, payroll, depreciation, payments, year-end closing, Zoho history and anything posted before C1a show under Not assigned;
   - credit-note and invoice quantities are whole numbers (existing defect found in 8d).
7. **Budget by project:** not built. `gl_budget_lines` has no project. Shown as a note ("Budget by project is not available yet"). Adding `project_id` to budget lines is a separate decision.
8. Screen, print and Excel parity; Arabic; permission `manage-double-entry-reports` like the other finance reports; another company's project id refused.

### Stage 11: report filters (#63)
1. **Project filter** (`'projects' => true` in the registry, validated like `cost_centre`): Income Statement (Comparative), P&L by Cost Centre, Cost Centre Movements, Budget vs Actual (actual only; budget has no project, so the budget column shows "not available with a project filter"), and the drill-down.
2. **Account range** (from code / to code) on the classic Trial Balance and General Ledger; empty range = today's report.
3. **Currency filter** on Sales Invoice Register, Credit Notes Register and Payments Made Register (document currency); totals stay in company currency.
4. Every new filter is optional; with no value each report returns exactly what it returns today (tested by comparing output).

### Also in C1b (small)
- **Taskly import:** "Import from Taskly" on the Projects page creates finance projects for this company's Taskly projects that are not linked yet (code from Taskly, duplicates skipped, both companies checked). Only when Taskly is on.
- **Bulk journal `project_code`** (deferred from 8d): optional column; resolved to this company's active project; refused on a balance-sheet line with `Projects::forEnteredLine()`; unknown code is an import error, not a silent null.

### Tests planned (new `FinanceProjectReportTest`)
Totals equal the income statement (with and without a cost-centre filter); Not assigned row; reversal nets to zero; closed project included or excluded by the filter; margin n/a at zero revenue; drill-down lines sum to the cell; disclosure counts; another company's project refused (422/404); permission; print and Excel parity; Arabic labels. Filters: each report unchanged with no filter; project filter on income statement and P&L by centre; Budget vs Actual budget column marked with a project filter; account range on TB and GL; currency filter on the three registers. Taskly import: duplicates skipped, other company's Taskly project ignored. Bulk import: valid code, unknown code, balance-sheet line refused.

### Changes after the Codex review (2026-12-26)
- **Full income-statement groups:** the report shows every `LedgerHelper::incomeGroup()` group per project (revenue, cost of sales, other income, operating expenses, finance costs, tax), with gross profit, net profit and margin %. Only then does "projects + Not assigned = finance income statement" hold, and it is tested per group. A reversal nets out only when both entries fall in the period; year-end closing entries stay in Not assigned.
- **Separate `ProjectReports` class:** existing cost-centre aggregation is not touched. Only `DrillDown::ledgerLines` gains an optional project filter, validated as this company's project.
- **Disclosures:** measured counts only where reliable: distinct posted, tagged bill lines with a GRNI match. The 4100 credit-note rule, credit-note cost price, unsold project stock and why lines are unassigned are shown as **limitations** (text), not counts. No count of "notes on another revenue account".
- **Budget vs Actual:** the project filter is **refused** there for now (budget lines have no project), with a message. No mixed project-actual vs all-project budget view.
- **Project filter on comparative reports:** applied to every period column and to the drill-down.
- **Account range on Trial Balance:** a ranged TB is labelled "Partial: accounts X to Y" and does not show the full-ledger balance check as passed.
- **Currency filter on registers:** selects documents before totalling; totals stay in company currency. No-filter output compared on screen, print and Excel, not only the service result.
- **Taskly import:** reports code collisions (a finance project already uses the code, or the Taskly project is already linked) as a list; never links by name and never skips silently.
- **Bulk journal `project_code`:** a row creates two lines; the code goes on the **debit side only when it is an income/expense account, otherwise the credit side if that one is**; if neither side can carry a project the row is refused. Update mode replaces the lines; it keeps the project only when the row gives the same code, and a blank code clears it (tested).
- **Performance:** aggregate in SQL, batch the disclosure lookups; run `EXPLAIN` and timings on company 664 for all projects and one project over a full year before adding any index.
- **Tests added:** every income-statement group; reversal straddling the period; year-end close in Not assigned; foreign-currency base amounts; project + cost-centre filters together; drill-down totals; partial TB label; Budget vs Actual project refusal; Taskly code collisions; bulk import debit/credit side, refusal and update behaviour.

### Migrations
None expected. Budget by project would need one and is not in C1b.

### Results (2026-12-26, local, not committed)
- **Stage 10, Project Profitability** (Reports > Statements): new `ProjectReports` class. One row per project plus Not assigned and a Total row; every income-statement group, gross profit, gross margin % (n/a without revenue) and net profit; drill-down per cell; cost-centre filter; closed projects shown with "(Closed)". The Total row equals the ledger per group and the income statement's net profit. Disclosure count: distinct posted, tagged bill lines matched to goods receipts. Other limitations (credit notes always debit 4100, credit-note cost at today's purchase price, unsold project stock, why a line is unassigned) are notes, not counts. Company 664 timing: 2026 in 141 ms, 2021-2026 in 46 ms, "Not assigned" in 81 ms; `EXPLAIN` uses the existing indexes, so no index was added.
- **Stage 11, project filter:** Income Statement (Comparative), P&L by Cost Centre and Cost Centre Movements. Applied to every period column and every drill-down; a note names the filter. Budget column plus project filter is refused (422, "budget lines have no project"). Budget vs Actual does not offer the filter.
- **Stage 11, account range:** classic Trial Balance only (From account / To account, compared as text in report order). A ranged report shows "Partial: accounts X to Y" on screen, print and Excel, has no balance check (`is_balanced` null, no "Balanced" in Excel) and the same figures per account as the full report. Reversed or invalid codes are refused. **Not done for the General Ledger:** the classic GL is a one-account report, so a range does not apply; the finance-report drill-downs already filter by account.
- **Stage 11, currency filter:** Sales Invoice Register, Credit Notes Register and Payments Made Register (`CurrencyFilter`). Selects documents by their own currency; a document with no currency code counts as company currency; company-currency totals cover only the chosen documents; a note says so. Invalid codes refused.
- **Taskly import:** "Import from Taskly" on the Projects page (create permission, only when Taskly is on). Creates `TSK-<Taskly id>` projects linked to this company's unlinked Taskly projects; skips and lists already-linked ones and code collisions; never links by name; audit record per project.
- **Bulk journal `project_code`:** debit line if it can carry a project, otherwise the credit line, otherwise the row is refused; unknown or other-company code refused; a closed project only when the same journal already carries it; update with a blank code clears it. The 8d static check now covers only the Zoho journal writer.
- **Tests:** `FinanceProjectReportTest` 15 (9 stage 10, 6 stage 11), `FinanceProjectListTest` +1 (Taskly import), `FinanceProjectOtherTest` +1 (bulk journal) with the static check updated. Existing report tests (FinanceReports, GlBudgetStatement, cost-centre, BankNameMask) unchanged: 38 OK. Type check and build pass. Not tested separately: year-end close lines landing in Not assigned, and foreign-currency base amounts in the project report (both come from posted journal lines in company currency).
- **Regression and browser:** C1b regression group 182 OK (no browser activity during the run). Local Brill browser check: Project Profitability shows the project and cost-centre filters, a Not assigned row and net profit -19,097.45 (equals the income statement; Brill has no projects yet); Income Statement shows the project filter beside the budget column; Budget vs Actual shows no project filter; Payments Made shows the currency filter; Trial Balance 4000-5999 shows "Partial: accounts 4000 to 5999" and no balance warning; the Projects page shows Import from Taskly (not clicked, so no data was created). Arabic was not opened in the browser.
- **Arabic:** all new labels, notes and messages added to `resources/lang/ar.json`.
- **Migrations:** none.
