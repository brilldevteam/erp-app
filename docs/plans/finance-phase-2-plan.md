# Finance phase 2 plan: Shakir's remaining requirements

Status: PLAN ONLY, waiting for approval. No code has been written for it.
Date: 2026-12-23 (revised the same day: questions replaced by adopted rules).
Live baseline: `shakir-finance-phase1` at `94efe3b9e`, deployed 2026-12-23, every provisional switch off.
Source requirement: Shakir's PDF "Finance reporting requirements for the new ERP" (13 Dec 2026), 61 named reports plus 10 report-wide requirements.
Related: `docs/plans/shakir-part-c-and-step-5-plan.md` (phase 1 record), `docs/log/2026-12.md` (23 Dec audit lines).

Decision basis (user, 2026-12-23): no questions go to Shakir. Every open accounting or workflow choice follows the documented behaviour of Odoo 19 and/or Zoho Books, Zoho Inventory and Zoho Payroll. This replaces the 13 phase 1 questions and the 8 questions in the first version of this plan. Where Odoo and Zoho differ, section 3 names the one followed and why. Where neither documents a behaviour, the rule is marked OWN and kept as close to them as possible. Where Qatar law sets the rule (payroll), the law and Zoho Payroll's Qatar edition are followed, because Odoo 19 has no official Qatar payroll localization.

## 1. How the open items are counted

Two counts were reported, and both are right for what they count.

| Count | What it counts | Basis |
|---|---|---|
| 36 | Named reports (of 61) that the phase 1 plan labelled Partial (19), Blocked (13) or Not built (4) | Plan section 1, written before the live audit |
| 48 | All 71 rows (61 named + 10 report-wide) not classified COMPLETE in the 23 Dec live audit | Live click-through, code check, timing |

The 36 becomes 48 in four steps, with no item counted twice:

1. Start with the plan's 36 unfinished named items.
2. Minus 4 that the live audit proved complete: 1 Trial balance, 30 Credit notes register, 49 Management pack, 55 Subledger to GL summary.
3. Plus 8 that the plan called Built but the audit found not finished:
   - not proven on live: 12 Supplier statement, 34 Petty cash, 37 Fixed asset register, 39 Asset movement, 44 Slow-moving stock
   - small fixes: 14 Payment run (no bank or approval column), 24 Sales register (no product split)
   - larger build: 42 Inventory valuation (latest cost only, no costing method)
   - That gives 40 open named items.
4. Plus 8 open report-wide rows: 63 Filters, 64 Comparatives, 65 Scheduled email, 66 Currency, 67 Arabic, 68 IFRS mapping, 69 Role security, 70 Opening balances and history. Row 62 Drill-down and row 71 Performance are complete.

Total: 40 + 8 = 48. Of these, 9 need live verification only (3, 12, 16, 34, 37, 39, 40, 44, 69) and 39 need code.

Report-wide rows are not double counted. Where a report-wide gap is caused by a named item, the work is counted once, in the named item. Example: 64 Comparatives needs a budget column, which is built in package B1 under item 47.

## 2. Rules that bind every package

- Never post into another company. Each company's data stays isolated.
- Posted journals are never changed. Corrections are new, dated journals.
- Closed months stay closed. No retroactive revaluation or back-posting.
- Every feature that posts journals, moves stock, creates payroll amounts or sends email ships behind its switch (off) and the server lock `FINANCE_PROVISIONAL_FEATURES`. It is switched on per company only after its package passes focused tests, the full safe smoke suite, a browser check and a staging run.
- Amounts that cannot be computed show Unknown, never 0.
- Accounts are chosen in settings, never hard-coded by id.

## 3. Adopted rules (replace all questions)

Sources are official documentation pages unless marked "(search summary)": those were found through search results because the page could not be loaded, and must be re-read before the package is built.

Odoo base: `https://www.odoo.com/documentation/19.0/applications/`. Zoho Books base: `https://www.zoho.com/us/books/help/`.

### 3.1 Purchasing and inventory (items 17, 18, 42, 45)

| Topic | Odoo 19 | Zoho | Adopted rule | Change to our build |
|---|---|---|---|---|
| Journal at goods receipt | None in periodic valuation; the bill posts | None; the bill posts | **No journal at receipt.** The receipt moves quantity only. The bill posts Dr the PO line's account / Cr AP, as today | **C2 redesign:** remove the receipt posting (Dr Inventory / Cr GRNI). C2 is off on live, so nothing live changes |
| GRNI | Month-end "Bills to Receive" accrual to a GRNI account, reversed after the period | Not documented | **Month-end accrual** for received-not-billed lines: Dr PO line account / Cr GRNI, dated period end, auto-reversed on day 1 of the next period. Shown in the GRNI report with source receipts | Replace C2 postings with an accrual run (preview, then post) |
| Bill control | "Received quantities" for goods, "Ordered quantities" for services | Bill quantity above ordered quantity is refused | **Goods bill on received quantity, services on ordered quantity. A bill above the ordered quantity is refused (Zoho). Other mismatches post but are flagged "To check" (Odoo). Tolerance 0** | C3 already warns; add the over-order refusal and the goods/services control setting |
| Bill before receipt | Blocked for goods under received-quantity control | Allowed | **Blocked for stocked goods (Odoo); allowed for services.** A setting per vendor can allow it | New check in bill posting, behind the switch |
| Price difference | Separate account for standard cost only; AVCO/FIFO take the bill price | Bill price sets cost | **No price-variance account.** The bill price sets the cost under AVCO/FIFO | Remove the PPV account from C2 settings |
| Costing method | Standard, AVCO, FIFO per product category | FIFO or WAC per organisation; locked once items have transactions | **AVCO by default, FIFO optional per product category. The method locks once a product has transactions**, unless a dated revaluation runs | E1 costing engine |
| Start of costing | Opening valuation | Opening stock value | **One dated opening valuation entry per company at the start date.** History is not revalued | E1 |
| Landed costs | Optional | Not native | **Off by default**; optional later | none |
| Stock counts | Count, then apply; difference to an adjustment account | Statuses Yet To Start, Counting, Pending Approval, Completed, Cancelled; an approver applies it | **Zoho statuses and approval. Differences post at the current AVCO/FIFO cost to an Inventory Adjustment / Loss account (Odoo), not COGS.** A line without cost shows Unknown and cannot be approved | C4 posting behind the switch |
| Old manual adjustments, QAR 50 gap | Not covered | Not covered | **Not rewritten.** One dated correction entry at the costing start date, shown in the C5 reconciliation | E1, with the user's approval at activation |

Sources: Odoo `inventory_and_mrp/inventory/inventory_valuation/cheat_sheet.html`, `finance/accounting/get_started/inventory_valuation.html`, `inventory_and_mrp/inventory/inventory_valuation/operations_valuation.html`, `inventory_and_mrp/purchase/manage_deals/control_bills.html`, `inventory_and_mrp/inventory/inventory_valuation/landed_costs.html`; Zoho Inventory `https://www.zoho.com/us/inventory/help/purchase-orders/purchase-receive.html`, `https://www.zoho.com/us/inventory/kb/items/stock-tracking-mode.html`, `https://www.zoho.com/us/inventory/help/items/stock-counts.html`, `https://www.zoho.com/us/inventory/help/items/inventory-adjustments.html`, `https://www.zoho.com/us/books/kb/purchase-order/error-while-linking-po-to-bill.html`.

### 3.2 Receivables, revenue and accruals (items 22, 25, 26, 27, 28, 29, 56)

| Topic | Odoo 19 | Zoho | Adopted rule |
|---|---|---|---|
| Credit limit | Per customer, warning only | Off until enabled; per customer; warn or restrict; invoices, plus sales orders if ticked | **Per-customer limit. Exposure = open invoices + unbilled confirmed sales orders. Default action: warn (both). Optional setting: restrict new invoices (Zoho).** Blank limit = no limit. A limit of 0 means no credit (OWN: neither documents 0) |
| Expected credit loss | No provision engine | Write-off to Bad Debt, cancellable | **Invoice write-off to a Bad Debt account, cancellable (Zoho).** The ECL preview stays as a report; its rates are a company setting, blank by default. "Create provision" produces a draft manual journal (OWN, since neither product posts ECL) |
| Deferred revenue and expense | Generated on posting; Days, Months or Full Months; first entry on the invoice date; monthly entries; optional grouping | Revenue only; cannot be disabled once on | **Odoo model for both revenue and expense: generate on posting, Months by default, monthly recognition journals, grouping optional** |
| Accruals | "Bills to Receive" accrual, reversed after the period | Manual journal with a reverse date | **Reversing manual journal with a mandatory reversal date, defaulting to day 1 of the next period (both).** Order-based accrual suggestions come from the GRNI run (3.1) |
| Customer statements | Follow-up levels, statement from the customer | Statement email; monthly automatic send | **Email the statement from the statement page (Zoho), and a monthly automatic send per customer, off by default** |
| Collector | "Responsible" user per customer | Not documented | **One Responsible user per customer (Odoo), defaulting to the invoice salesperson.** Monthly collection targets per Responsible user are OWN |
| DSO segment | Not documented | Not documented | **OWN: segment = customer group; cost centre as a second option** |

Sources: Odoo `https://www.odoo.com/app/invoicing-features`, `finance/accounting/customer_invoices/deferred_revenues.html`, `finance/accounting/vendor_bills/deferred_expenses.html`, `finance/accounting/payments/follow_up.html`; Zoho `contacts/credit-limit.html`, `invoice/other-actions.html`, `settings/revenue-recognition/`, `accountant/reverse-journals.html`, `https://www.zoho.com/us/books/kb/reports/customer-statement-report.html`, `https://www.zoho.com/us/books/kb/automation/send-cx-st-automatically.html`.

### 3.3 Cash, currency and financing (items 33, 35, 36)

| Topic | Odoo 19 | Zoho | Adopted rule |
|---|---|---|---|
| FX revaluation | Unrealized gains/losses on all foreign-currency balance sheet amounts; adjustment entry; automatic reversal on a set date | Base Currency Adjustment on open documents only; reversal not stated | **Odoo: revalue open AR, AP and foreign-currency bank balances at the closing rate; post to an Unrealized FX gain/loss account; reverse automatically on day 1 of the next period.** Documents flagged for a wrong rate stay excluded until corrected or reviewed (S3 rule kept) |
| Loans | Loan with amortization schedule; interest to expense; next-12-months principal reclassified to short term, reversed next day | No loan module; manual postings | **Odoo model: schedule (equal instalments), interest to expense on each repayment, interest first, short-term reclassification at period end.** Covenants: a dated list with due checks (OWN) |
| Cash forecast | Not documented | Recurring documents plus manual assumptions over a chosen range | **Zoho: recurring documents plus manual assumptions, plus open AR and AP by due date (built in S12).** Starting balance = GL cash and bank balance |

Sources: Odoo `finance/accounting/bank/foreign_currency.html`, `finance/accounting/bank/loans.html`; Zoho `accountant/base-currency.html`, `https://www.zoho.com/us/books/kb/accountant/track-loan-and-interest.html`, `reports/business-overview.html`.

### 3.4 Assets (items 38, 41)

| Topic | Odoo 19 | Zoho | Adopted rule |
|---|---|---|---|
| Depreciation journals | Asset module posts depreciation entries | Not native in Books | **Post monthly depreciation from the asset module (Odoo), with the asset's cost centre on each line** |
| CWIP | Asset stays in draft until confirmed; depreciation starts from its start date | Not native | **Odoo: CWIP costs collect on the project; capitalisation on a user-entered in-service date posts Dr Asset / Cr CWIP and creates the asset; depreciation starts that date.** Costs posted to other accounts must first be moved by journal (S9 flag kept). Borrowing costs only when added by hand |

Source: Odoo `finance/accounting/vendor_bills/assets.html`.

### 3.5 Group (items 8, 9)

| Topic | Odoo 19 | Zoho | Adopted rule |
|---|---|---|---|
| Consolidation | Separate companies; accounts mapped; adjustments in a consolidation ledger; equity at historical rate, P&L at weighted average, other balance sheet at closing rate | Not native (community reply, search summary) | **Odoo: account mapping, a group-level adjustment ledger, those three translation rates. Eliminations are manual entries in the group ledger only, never in a company's books.** Ownership 100%; minority interest is not supported in this phase |
| Intercompany | Auto-creates the counter document in the other company | Not native | **Not copied** (cross-company write). Each company tags the counterparty company on invoices, bills and journals; a read-only report matches both sides and lists differences |

Sources: Odoo `finance/accounting/get_started/consolidation.html`, `general/companies/multi_company.html`; Zoho community `https://help.zoho.com/portal/en-gb/community/topic/multi-entity-consolidation`.

### 3.6 Controls and close (items 7, 20, 54, 68, 61)

| Topic | Odoo 19 | Zoho | Adopted rule |
|---|---|---|---|
| Journal approval | No approval; lock dates | No Approval is the default; Simple, Multi-level, Custom optional | **Default: no approval (both). Optional Simple approval setting, off** |
| Vendor bank details | New accounts untrusted; payment blocked until a permitted user trusts them (search summary) | Bank details used in payments cannot be edited; add a new one | **New or changed vendor bank details start untrusted and cannot be used in a payment run until a user with the trust permission (not the editor) trusts them (Odoo). Details already used in a payment cannot be edited (Zoho).** Every change is in the audit trail |
| Close | Checklist with Reviewed / To review / Anomaly; lock dates; irreversible hard lock | Locks per module or all, with a reason; unlock with a reason | **Zoho module locks with reasons; Odoo checklist statuses. The checklist never blocks closing (Odoo)** |
| IFRS mapping | Report lines by account code prefix or account tag | Five fixed types with subtypes | **Default mapping by account type and code prefix (Odoo prefix engine); manual per-account override (built in S1).** The default line list is the IAS 1 minimum line items |
| Lead sheets | Annual report pack | Not documented | **OWN: one lead sheet per IFRS line: accounts, opening, movement, closing, prior year, drill-down** |

Sources: Odoo `finance/accounting/reporting/year_end.html`, `finance/accounting/reporting/customize.html`, `finance/accounting/reporting/annual-report.html`, `finance/accounting/payments/trusted_accounts.html` (page empty when fetched); Zoho `accountant/preferences.html`, `transaction-approval/enable-transaction-approval.html`, `https://www.zoho.com/in/books/kb/contacts/add-bank-details-to-vendors.html`, `accountant/transaction-lock.html`, `accountant/chart-of-accounts.html`.

### 3.7 Budgets, projects and dimensions (items 46, 47, 48, 51, 53, 63, 64, 70)

| Topic | Odoo 19 | Zoho | Adopted rule |
|---|---|---|---|
| Budget lines | By account and analytic account; monthly, quarterly, yearly | By account; monthly to yearly; optional reporting tag | **Account × month, optional cost centre or project** |
| Budget columns | Achieved, Committed (achieved + confirmed POs), Theoretical | Budget vs actual | **Budget, Actual, Variance and %, Committed (Odoo)** |
| Rolling forecast | Not documented | Not documented | **OWN: a forecast is a copy of the budget with its own version name; actual months lock as they close** |
| Projects | Separate analytic plan | Projects module | **Project as its own dimension on invoice, bill and journal lines (Odoo analytic plan), separate from cost centre** |
| Branch | Analytic plan | Branches | **Branch = cost centre (Odoo analytic).** No new branch dimension |
| Classic P&L and Cash Flow vs finance reports | One ledger | One ledger | **One ledger: the classic reports read all posted journals, including imported history, like the finance reports.** Fixes the 775 vs 281,539 and −2,719 vs 33,524.26 differences on company 950 |

Sources: Odoo `finance/accounting/reporting/budget.html`; Zoho `accountant/budgets.html`, `https://www.zoho.com/books/help/branches/track-transactions.html`.

### 3.8 Email (items 22, 65)

| Topic | Odoo 19 | Zoho | Adopted rule |
|---|---|---|---|
| Scheduled reports | Not documented | Weekly, monthly, quarterly or yearly to chosen addresses as PDF, CSV or XLS | **Zoho scheduler. Recipients must be ERP users of the company; permission is re-checked at every send (S12 design)** |

Prerequisites, not decisions: the browser-secrets security fix live before mail keys are added; a queue worker on live; a mail account.

Source: `https://www.zoho.com/us/books/kb/reports/enable-scheduled-report.html`.

### 3.9 Qatar payroll (item 52)

| Topic | Rule source | Adopted rule |
|---|---|---|
| Gratuity | Labour Law 14/2004 art 54, art 1(10), art 8, art 61; Zoho Payroll Qatar EOSB | **3 weeks (21 days) of the last basic wage per year of service, after 1 year; part years pro rata; daily wage = basic / 30.** The 10 art 61 dismissal cases give no gratuity: the user marks the case on the employee's leaving record. Qatari and GCC staff in GRSIA get pension instead (art 56) |
| Pension | Law 1/2022; Zoho Payroll Qatar GRSIA | **Qatari and GCC nationals: employer 14%, employee 7%, on basic + social + housing allowance** |
| WPS | Ministerial Decision 50/2026; bank SIF specification | **SIF CSV file per the bank's specification (header row, then one record per employee with QID, bank short name, IBAN, net pay, basic > 0); name `SIF_{EmployerEID}_{Bank}_{YYYYMMDD}_{HHMM}.csv`.** Wages due on the 1st, paid within 7 days |
| Payroll journals | Zoho Payroll posts to Books | **Accrue gratuity and pension monthly: Dr expense / Cr liability; pay through the payroll payment** |

Sources: Zoho Payroll Qatar `https://www.zoho.com/en-qa/payroll/features`; Odoo `hr/payroll/payroll_localizations.html` (no Qatar); CBQ WPS file format `https://www.cbq.com.qa/-/media/project/cbq/cbqwebsite/documents/wps-file-format.pdf`.

## 4. Where Odoo or Zoho must not be copied

| Topic | Odoo / Zoho behaviour | Conflict | Our design |
|---|---|---|---|
| Intercompany | Odoo creates the counter document in the other company | Cross-company write | Read-only matching (3.5) |
| Consolidation | Odoo consolidation ledger | Eliminations must not enter a company's books | Group-level ledger only (3.5) |
| Inventory valuation | Odoo automated (perpetual) valuation posts at every stock move | Would change every stock posting and needs stock input/output accounts on every product | Periodic: the bill posts, month-end GRNI accrual (3.1) |
| WPS | Zoho Payroll's file is the UAE SIF | Wrong country | Qatar bank SIF (3.9) |
| Deferred revenue | Zoho cannot switch it off once on | We keep a switch | Odoo model with our switch (3.2) |

## 5. Facts to confirm from official sources before activation

These are not choices and not questions for Shakir. They are facts the developer checks against the official source when the package is built.

| Fact | Where to check | Used by |
|---|---|---|
| Pension salary caps (reported QAR 6,000 housing and QAR 100,000 total) and the monthly payment deadline | GRSIA official site or circular | 52 pension |
| Current SIF file version and field list for the company's bank | The company's bank | 52 WPS |
| Gratuity on resignation after 1 year | Labour Law 14/2004 official text (almeezan.qa) | 52 gratuity |
| Odoo vendor bank trust behaviour | Re-read the trusted_accounts page | 20 |

Until a fact is confirmed, the related setting stays blank and the amount shows Unknown.

## 6. Every open item: rule and package

| # | Item | Adopted rule | Work | Package |
|---|---|---|---|---|
| 3 | Balance sheet vs prior | existing | Check figures against the TB on live | V |
| 7 | Journal approval status | 3.6 | Optional Simple approval, off by default; status shown in the journal listing | C3 |
| 8 | Consolidated statements | 3.5 | Account mapping, group adjustment ledger, translation | E2 |
| 9 | Intercompany balances | 3.5 | Counterparty tagging and matching report | E2 |
| 12 | Supplier statement | existing | Live check; add the PDF download | V, S |
| 14 | Payment run: bank, approval | 3.6 | Planned bank and bill approval status; untrusted bank details excluded | S |
| 16 | Open purchase orders | existing | Live check on a company with POs | V |
| 17 | GRNI | 3.1 | C2 redesign: no receipt journal; month-end reversing accrual | D |
| 18 | Three-way match | 3.1 | Over-order refusal, goods/services control, "To check" flag, bill-before-receipt block | D |
| 20 | Supplier bank details + approver | 3.6 | Vendor bank fields, trust step, edit lock after use, audit | C2 |
| 21 | AR aging: credit limit, salesperson | existing | Two columns | S |
| 22 | Customer statement email | 3.2, 3.8 | Send from the statement page; monthly send | B2 |
| 24 | Sales register: product split | existing | Product view on the register | S |
| 25 | Collections vs target | 3.2 | Responsible user per customer; monthly targets | C4 |
| 26 | DSO by segment | 3.2 | Split by customer group, option cost centre | S |
| 27 | Credit limit exceptions | 3.2 | Warn on invoice and sales order; optional restrict; sales orders in exposure | D |
| 28 | Expected credit loss | 3.2 | Write-off to Bad Debt, cancellable; draft provision journal from the preview | D |
| 29 | Deferred revenue | 3.2 | Generate on posting; monthly recognition journals (shared with 56) | D |
| 33 | Cash flow forecast | 3.3 | Recurring documents and assumptions added to the S12 preview | D |
| 34 | Petty cash by employee | existing | Live check | V |
| 35 | Loans incl. covenants | 3.3 | Repayment and reclassification posting; covenant list | D |
| 36 | FX revaluation | 3.3 | Posting with automatic reversal | D |
| 37 | Fixed asset register | existing | Client enters the assets; live check | V |
| 38 | Depreciation by cost centre | 3.4 | Cost centre on assets; report split; monthly depreciation journals | S (journals in C5) |
| 39 | Asset movement | existing | Live check with real assets | V |
| 40 | Disposals | existing | Live check with real assets | V |
| 41 | CWIP | 3.4 | Capitalisation posting and asset creation | D |
| 42 | Inventory costing | 3.1 | AVCO/FIFO engine, opening valuation, method lock | E1 |
| 44 | Slow-moving stock | existing | Live check with stock that moves | V |
| 45 | Stock count variance | 3.1 | Zoho statuses; posting to Inventory Adjustment / Loss | D |
| 46 | Gross margin by customer, branch | 3.7 | Customer view; branch = cost centre | S |
| 47 | Budget vs actual | 3.7 | Budget lines, report, variance, committed | B1 |
| 48 | Rolling forecast | 3.7 | Forecast versions | B1 |
| 50 | Expense analysis | existing | Supplier and department views, 12-month trend | S |
| 51 | Project profitability | 3.7 | Project dimension and report | C1 |
| 52 | Payroll cost incl. pension, gratuity, WPS | 3.9 | Department subtotals (S); accrual journals and SIF file (D) | S, D |
| 53 | Budget commitments | 3.7 | Committed column from open POs | B1 |
| 54 | Close checklist | 3.6 | Module locks with reason; checklist statuses | D |
| 56 | Accruals and prepayments | 3.2 | Reversing journals; deferred expense (with 29) | D |
| 61 | Audit lead sheets | 3.6 | Lead sheet per IFRS line | E3 |
| 63 | Filters | 3.7 | Project, currency, account range; branch = cost centre | C1 |
| 64 | Budget and forecast comparatives | 3.7 | Budget column on statements | B1 |
| 65 | Scheduled email | 3.8 | Scheduler, worker, send-time permission check | B2 |
| 66 | Currency and QAR side by side | existing | Currency columns on registers and aging | S |
| 67 | Arabic | existing | Missing keys; live check | S |
| 68 | IFRS mapping | 3.6 | Default mapping by type and prefix; IAS 1 line list | D |
| 69 | Role security | existing | Live test with a report-only staff user | V |
| 70 | Opening balances and history | 3.7 | Classic P&L and Cash Flow read the full ledger | S |

## 7. Packages, order and estimates

Estimates assume one developer working with Claude. They include smoke tests (`phpunit.smoke.xml` only), a local browser check, docs and the log. They exclude the deploy itself (about half a day per release, using the phase 1 runbook) and client data entry.

| Order | Package | Items | Depends on | Estimate |
|---|---|---|---|---|
| 0 | V: live verification (no code) | 3, 12, 16, 34, 37, 39, 40, 44, 69 | Staff login; client enters assets | 0.5 day |
| 1 | S: small-fix release | 12 (PDF), 14, 21, 26, 38 (split), 46, 50, 52 (subtotals), 66, 67, 70 | none | 5–7 days |
| 2 | B1: budgets | 47, 48, 53, 64 | none | 8–12 days |
| 3 | B2: email | 22, 65 | Security fix live; mail account; queue worker | 3–5 days + server set-up |
| 4 | C1: project dimension and filters | 51, 63 | none | 8–12 days |
| 5 | C2: vendor bank trust | 20 | none | 3–5 days |
| 5 | C3: optional journal approval | 7 | none | 3–4 days |
| 5 | C4: collector and targets | 25 | none | 2–3 days |
| 5 | C5: depreciation journals | 38 | none | 3–4 days |
| 6 | D1: purchasing controls | 17, 18 | C2 redesign | 6–9 days |
| 6 | D2: receivables postings | 27, 28, 29, 56 | none | 7–10 days |
| 6 | D3: cash and financing postings | 33, 35, 36 | none | 6–9 days |
| 6 | D4: CWIP, stock counts, close, IFRS | 41, 45, 54, 68 | E1 for 45 costs | 6–9 days |
| 6 | D5: Qatar payroll | 52 | Section 5 facts confirmed | 8–12 days |
| 7 | E1: inventory costing | 42 | none; high risk | 8–12 days |
| 8 | E2: consolidation + intercompany | 8, 9 | S10 group grants | 10–15 days |
| 8 | E3: audit lead sheets | 61 | D4 (68) | 2–4 days |

Total if everything is built: about 95–140 working days. The D packages grew because each former question now has a posting rule to build and test.

Each package is released separately, the same way as phase 1:
1. branch from `main`, work locally
2. focused tests, then the full safe smoke suite
3. browser check
4. staging, if available
5. runbook backup, read-only prechecks, then deploy with maintenance mode
6. read-only live check
7. switch on per company only after the package's checks pass

## 8. Coverage check: all 71 rows

| Status after this plan | Items |
|---|---|
| Already complete (23) | 1, 2, 4, 5, 6, 10, 11, 13, 15, 19, 23, 30, 31, 32, 43, 49, 55, 57, 58, 59, 60, 62, 71 |
| V (9) | 3, 12, 16, 34, 37, 39, 40, 44, 69 |
| S (10) | 14, 21, 24, 26, 38, 46, 50, 66, 67, 70, plus parts of 12 and 52 |
| B1 (4) | 47, 48, 53, 64 |
| B2 (2) | 22, 65 |
| C1 (2) | 51, 63 |
| C2–C4 (3) | 20, 7, 25 |
| D1–D5 (14) | 17, 18, 27, 28, 29, 33, 35, 36, 41, 45, 52, 54, 56, 68 |
| E1–E3 (4) | 42, 8, 9, 61 |

Each open row has exactly one main package. Items 12 and 52 also get a small part in S and are counted under V and D. 23 + 9 + 10 + 4 + 2 + 2 + 3 + 14 + 4 = 71.

When every package is done and the section 5 facts are confirmed, all 71 rows are covered with no open question.
