# Finance phase 2, groups 1 and 2: small fixes and email

Status: BUILT LOCALLY (all 14 stages), not committed, local only on `shakir-finance-phase1` (live = `94efe3b9e`). No commit, push or deploy without the user's approval.
Date: 2026-12-23.
Parent plan: `docs/plans/finance-phase-2-plan.md` (packages S and B2, rules in its section 3).

## Scope

Group 1 (package S): items 12, 14, 21, 24, 26, 38, 46, 50, 52 (subtotals), 66, 67, 70.
Group 2 (package B2): items 22, 65.

Group 1 ships ready to use. Group 2 ships switched off: it can be switched on only after the browser-secrets security fix is live, the live site has a mail account and a queue worker runs on live.

## Stages (one at a time, each with focused smoke tests)

| Stage | Item | What changes | Where | Migration |
|---|---|---|---|---|
| 1 | 67 Arabic | Add the 17 missing finance-report keys | `resources/lang/ar.json` | no |
| 2 | 21, 66 AR aging | Classic invoice aging gets Credit Limit (customer group row) and Salesperson (invoice row) | Account `ReportService::getInvoiceAging`, aging page and print | no |
| 3 | 24, 66 Sales register | New finance report "Sales by Product Line": one row per invoice line with product, quantity, amounts in document currency and in company currency. Sales register gets company-currency columns so totals are not mixed | `ReceivableReports` | no |
| 4 | 46 Gross margin | New reports "Gross Margin by Customer" and "Gross Margin by Cost Centre" (branch = cost centre, parent plan 3.7). Same cost basis as Gross Margin by Product | `AssetInventoryReports` | no |
| 5 | 50 Expense analysis | New report "Expense Analysis": by supplier (bills and expenses), by cost centre (department = cost centre), and a 12-month trend by expense account, all from posted journals | new handler in FinanceReports | no |
| 6 | 52 Payroll cost | New report "Payroll Cost by Department": payroll entries grouped by employee department with subtotals and a grand total; salary figures need the payroll permission | new handler | no |
| 7 | 38 Depreciation | Optional cost centre on each asset; Depreciation Schedule gains a cost-centre view | Assets package, `AssetInventoryReports::depreciationSchedule` | `assets.cost_centre_id` nullable |
| 8 | 26 DSO | Optional customer group on customers; DSO report can split by customer group | Account customers form, `ReceivableReports::dso` | `customers.customer_group` nullable |
| 9 | 14 Payment run | Filter "Pay from bank": the summary shows that bank's balance and any shortfall. Approval column states the posted bill status (no approval step exists: parent plan 3.6 default). The bank is still chosen at payment (Odoo and Zoho) | `PayableReports::paymentRun` | no |
| 10 | 12 Supplier statement | Vendor statement print page, copied from the customer statement | Account vendors | no |
| 11 | 66 Currency | Document currency and foreign amount next to company amount on AP aging, credit notes register, collections, payments made | FinanceReports | no |
| 12 | 70 One ledger | Classic P&L reads posted journals in the period only, like the finance reports (no opening-balance date cut-off, no master opening balance on income and expense accounts). Classic Cash Flow opening cash uses the same as-of balance as the finance reports | DoubleEntry `ProfitLossService`, `ReportService` cash flow | no |
| 13 | 22 Statement email | "Email statement" on the customer statement: HTML statement in the body, Excel attachment; queued; sent with the company's mail settings; recorded in an audit row. Switch `statement_email_enabled`, off, under the server lock | Account customers, new job and mailable | `statement_email_log` table |
| 14 | 65 Scheduled email | Console command `finance:send-report-schedules`, registered daily: sends due schedules, re-checks each recipient at send time (existing refusals), attaches the Excel export, writes one delivery row per schedule and due date (no double send). Works only when `report_schedules_enabled` is on and the server lock allows it | DoubleEntry `ReportSchedules`, new command, `routes/console.php` | `report_schedule_deliveries` table |

PDF attachments are not in scope: the project has no server-side PDF library. Adding one is a separate dependency change.

## Rules

- No change to posted journals, stock or payroll data.
- New report columns show Unknown, never 0, when a value cannot be worked out.
- New migrations add nullable columns or new tables only; rollback drops them.
- Every report keeps screen, print and Excel parity and company isolation, and is covered by a smoke test.
- Tests: `phpunit.smoke.xml` only; never the default suite or `tests/Feature` against `erp_live_copy`.

## Results

All 14 stages built locally on 2026-12-23. Nothing committed, pushed or deployed.

| Stage | Result | What was built (differences from the table above in **bold**) | Test |
|---|---|---|---|
| 1 | Done | 17 keys first; at the end every new label of stages 2-14 got Arabic too (`resources/lang/ar.json`, 153 lines added in total) | JSON check, build |
| 2 | Done | Invoice Aging: Credit Limit on the customer row ("Not set" when empty), Salesperson and Document Amount ("USD 100.00", or Unknown) on invoice rows; print accepts the 3 columns | `FinancePhase2Group1Test` (2 tests) |
| 3 | Done | Sales register: Total and Balance in company currency; own-currency totals blank when currencies are mixed. New report `sales-by-product-line` | 1 test |
| 4 | Done | `gross-margin-by-customer`, `gross-margin-by-cost-centre`. **Found and fixed:** Gross Margin by Product did not convert foreign-currency revenue | 1 test |
| 5 | Done | **Two reports instead of one:** `expenses-by-supplier` (supplier from the bill or debit note behind each journal, including imported Zoho bills) and `expense-trend` (12 months). Department = cost centre: already covered by P&L by Cost Centre (stated in a note) | 1 test |
| 6 | Done | `payroll-cost-by-department`: processing and completed runs, department subtotals, employee rows; needs the payroll right plus employee access ("own" scope filters) | 1 test |
| 7 | Done | Migration `Assets 2026_12_23_000101` (`assets.cost_centre_id`, nullable); centre picker on asset create and edit; `depreciation-by-cost-centre` sums to the schedule | 2 tests |
| 8 | Done | Migration `Account 2026_12_23_000102` (`customers.customer_group`, nullable); field in the customer form (Billing preferences); `dso-by-customer-group` | 2 tests |
| 9 | Partly | Payment run: Approval column ("Approved (posted)") and **"Usually Paid From" (bank of the vendor's latest payment, masked for report-only users). The "Pay from bank" filter with balance and shortfall was NOT built** | 1 test |
| 10 | Done | **Statement on the supplier report page, not the vendor list:** "Statement PDF" button on Vendor Detail; route `account.reports.vendor-statement`; template print page. Bills raise, cleared payments and non-draft debit notes lower; returns left out (each makes a debit note); 0-value payments (debit-note applications) left out. Needs the vendor report right; other company's vendor gives 404 | 1 test |
| 11 | Done | Payments Made: Currency, Amount (own) and Amount (company currency); own total blank when mixed; **Total Paid now in company currency (it added mixed currencies before)**. Credit Notes Register: Currency and two company-currency columns; Total Credited in company currency. Collections: Collected now in company currency, plus "Received in Foreign Currency". AP Aging: "Open in Foreign Currency" | 1 test |
| 12 | Done | Classic P&L: period journals only. Classic Cash Flow and Account Balance: opening balance + all posted journals, as `LedgerHelper` (**the old code read columns opening_balances does not have, so it always started from 0**); beginning cash = day before the period; cash accounts found as the finance reports do | 1 test on Brill real data, 3 periods (2021-2026, 2026, Dec 2026) |
| 13 | Done | Migration `Account 2026_12_23_000103` (`statement_email_logs`). "Email statement" button on the customer Statement tab, shown only while on; owner-only switch, refused while the server lock is closed. Queued job `SendCustomerStatementEmail` (claims the row, re-checks switch, customer and address, sends HTML + .xlsx). Duplicate request refused while one waits. Audit row (`statement_email`) and customer activity entry | `StatementEmailTest` 3 tests |
| 14 | Done | Migration `DoubleEntry 2026_12_23_000104` (`report_schedule_deliveries`, unique schedule + due date + recipient). Command `finance:send-report-schedules`, scheduled daily 06:00. Job `SendScheduledReport` re-checks recipient rights, builds the report as the recipient, attaches the Excel. The finance Excel writer moved to `FinanceReportExcel` (same output). `ReportSchedules::DELIVERY_BUILT` is now true | `ReportScheduleDeliveryTest` 4 tests |

Other test updates (expected changes, not product bugs): `InvoiceCancellationTest` closed-month snapshot also ignores `balance_base` and the DSO-by-group report (both use today's unpaid balance on purpose); `AuditCompanySeparationTest` lists `StatementEmailLog` as reached only through its customer's route; `ReportSchedulesTest` expects `DELIVERY_BUILT` true.

Found, not changed: the classic Vendor Detail report counts debit notes with status approved/completed, but `completed` does not exist and applied/partial notes are left out.

Browser check (local Brill 664, 2026-12-24): Invoice Aging shows Salesperson, Credit Limit ("Not set" when empty) and Document Amount; 14 new or changed finance reports open on screen, print and Excel (valid .xlsx); Vendor Detail has "Statement PDF" and the supplier statement shows a correct running balance; customer Statement tab hides the email buttons while the server lock is closed; classic Cash Flow ending cash 5,916.74 equals Cash Position; classic P&L net loss 19,097.45 equals the finance P&L (classic shows 4300 Other Income 100 inside Revenue, the finance P&L shows it in its own section: presentation only); Arabic pages translated. Fixed during the check: the supplier statement heading said "Customer Statement"; the statement document now takes an optional title (default unchanged). Found, not changed: the shared statement document has English column labels in Arabic mode (also customer statements); Invoice Aging logs a React hook-order warning from the existing formatCurrency use (same at HEAD).

Deploy notes: 4 new migrations (above), all nullable columns or new tables. Live keeps both email features off: the server lock is closed. Before switching email on: browser-secrets fix live, mail account set, queue worker for the `emails` queue, and the Laravel scheduler (cron) running.
