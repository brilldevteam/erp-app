# Shakir finance: Part C and Step 5 plan (draft v1, 2026-12-22)

Status: DRAFT for the user and Shakir. From 2026-12-22 the user asked to build without waiting for Shakir:
see section 8 for the stages built with PROVISIONAL policy. No provisional choice below is a claim of
accounting or legal compliance, and none is copied as a default from Odoo or Zoho.

Source of truth: Shakir's PDF "Finance reporting requirements for the new ERP", 13 Dec 2026 (6 pages),
sent by the user on 2026-12-13. Its text is kept in the session scratchpad only (client document);
the item list below copies its report names and priorities.

## 1. Every item of Shakir's list and where it stands

Legend: Built = made in steps 1-4 on `shakir-finance-phase1` (local, not deployed; not all re-checked
today). Partial = part of the item exists. Not built = nothing yet, no accounting rule needed.
Blocked = needs a decision from Shakir or the accounts team first. From 2026-12-22 "Blocked" is replaced,
as each stage is built, by two statuses (see section 8): "Built locally with PROVISIONAL configurable
policy" and "Requires external accounting/legal validation before live activation". A row still marked
Blocked is not built yet.

### 1. General ledger and financial statements
| Item | Priority | Status | Note |
|---|---|---|---|
| Trial balance by period, entity, cost centre | Must | Partial | TB exists; no TB filtered by cost centre (step 4 decision: a filtered TB does not balance), Cost Centre Movements instead |
| Income statement month, YTD, prior year | Must | Built | Income Statement (Comparative) |
| Balance sheet current vs prior | Must | Partial | Balance sheet exists; prior-period column not verified |
| Cash flow statement (indirect) | Must | Built | |
| Statement of changes in equity | Should | Built | |
| GL detail with drill-down | Must | Built | |
| Journal entry listing by period, user, source, approval status | Must | Partial | No journal approval exists, so no approval status |
| Consolidated statements | Must if multi-entity | Blocked | Each company is a separate tenant; needs group structure and elimination rules |
| Intercompany balances | Must if multi-entity | Blocked | Same |
| Segment / cost-centre P&L | Should | Built | Step 4 (branch/department/project only through cost centres) |

### 2. Accounts payable and procurement
| Item | Priority | Status | Note |
|---|---|---|---|
| AP aging incl. 120+ | Must | Built | |
| Supplier ledger / statement | Must | Built | Existing vendor statement |
| AP subledger to GL | Must | Built | |
| Payment run / proposal | Must | Built | No bill approval status exists |
| Payments made register | Must | Built | |
| Open purchase orders | Should | Partial | "Not fully invoiced" only; there is no receipt step, so "not fully received" cannot be shown |
| GRNI | Must | Partial: receipt document built (stage C1, PROVISIONAL, off for live); GRNI posting not built | Part C, see sections 2 and 8 |
| Three-way match exceptions | Should | Blocked | Part C, see section 2; a two-way (PO vs bill) report is safe now |
| Duplicate invoice check | Should | Built | |
| Supplier master change log with approver | Must | Partial | Audit Trail records every vendor change and who made it; no approval workflow exists |

### 3. Accounts receivable and revenue
| Item | Priority | Status | Note |
|---|---|---|---|
| AR aging with credit limit and salesperson | Must | Partial | No credit limit field exists |
| Customer statement printable / emailable | Must | Partial | PDF and CSV exist; no email from the statement |
| AR subledger to GL | Must | Built | |
| Sales / invoice register | Must | Built | |
| Collections vs target by collector | Should | Partial | By customer only; no targets or collectors |
| DSO trend by segment | Should | Partial | DSO exists; no customer segment |
| Credit limit exceptions | Should | Blocked | Needs credit limit field and the hold rule |
| Expected credit loss (IFRS 9) | Should | Blocked | Provision matrix and rates are policy |
| Unbilled / deferred revenue (IFRS 15) | Must if applicable | Blocked | Recognition rules are policy |
| Credit notes register by reason, approver | Should | Partial | Register exists; reason/approver not verified |

### 4. Cash, bank and treasury
| Item | Priority | Status | Note |
|---|---|---|---|
| Daily cash position | Must | Built | |
| Bank reconciliation | Must | Built | |
| Cash flow forecast 13 weeks / 12 months | Should | Not built | Safe from due dates of open invoices and bills; recurring items need a decision |
| Petty cash / advances by employee | Should | Built | |
| Loans and facilities | Should if applicable | Blocked | Interest method, schedule, covenants |
| FX revaluation | Must if multi-currency | Blocked | Rate source, accounts, reversal policy; Brill has 2 USD bills saved at rate 1 (data) |

### 5. Fixed assets, inventory and costing
| Item | Priority | Status | Note |
|---|---|---|---|
| Fixed asset register | Must | Built | |
| Depreciation schedule by asset, class, cost centre | Must | Partial | Assets carry no cost centre |
| Asset movement roll-forward | Must | Built | |
| Disposals with gain / loss | Should | Partial | Disposal posts no journal (step 2 decision) |
| CWIP | Should | Blocked | Capitalisation rule and accounts |
| Inventory valuation | Must | Built | |
| Inventory to GL reconciliation | Must | Built | Differs whenever stock is adjusted (adjustments post no journal) |
| Slow-moving / obsolete stock | Should | Built | |
| Stock count variance | Must | Partial | Part C; report from existing adjustments is safe now, a count workflow with postings is Blocked |
| Gross margin by product / customer / branch | Should | Partial | By product only |

### 6. Budgeting and management reporting
| Item | Priority | Status | Note |
|---|---|---|---|
| Budget vs actual by account, cost centre, project | Must | Partial | Budget Planner monitoring; no cost centre/project dimension, no forecast |
| Rolling forecast | Should | Blocked | Forecast method is policy |
| Management pack / KPI | Must | Partial | Management Summary; EBITDA, DPO, headcount cost not verified |
| Expense analysis 12-month trend | Should | Partial | Expense report; trend not verified |
| Project profitability | Should if applicable | Not built | Needs decision if projects (Taskly) carry revenue/cost |
| Payroll cost summary incl. pension (Qatari staff), gratuity accrual, WPS reconciliation | Must | Blocked | Step 5, see section 3 |
| Budget commitments (after POs) | Could | Not built | |

### 7. Month-end close, audit and controls
| Item | Priority | Status | Note |
|---|---|---|---|
| Close checklist / status | Should | Not built | Task list needs owners and tasks from accounts |
| Subledger to GL summary | Must | Partial | AP, AR, inventory, assets; payroll missing |
| Accruals and prepayments schedule | Must | Blocked | Recognition and amortisation policy |
| Unposted / parked documents | Must | Built | |
| Audit trail | Must | Built | |
| User access / roles with SoD conflicts | Must | Built | |
| Period open / close log | Should | Built | Period Closing log + Audit Trail |
| Audit schedules (lead sheets) | Should | Blocked | Needs the IFRS line mapping |

### 8. Requirements for every report
| Item | Status | Note |
|---|---|---|
| 1 Drill-down to transaction and source document | Built | Finance reports |
| 2 Filters entity, branch, cost centre, project, period, currency, account range | Partial | Cost centre and period; not all reports, no project/branch |
| 3 Comparatives incl. budget and forecast | Partial | Income statement only |
| 4 Excel and PDF; scheduled email | Partial | Excel/PDF yes; no scheduled email |
| 5 Transaction currency and QAR | Partial | |
| 6 Arabic and English | Built | |
| 7 Chart of accounts mapped to IFRS lines | Blocked | Mapping table is the accountants' decision |
| 8 Security by entity and role | Built | Company isolation + permissions |
| 9 Opening balances and history | Built | Zoho history 2021-2026 imported |
| 10 Performance on a full year | Not tested | Only the audit trail was measured |

## 2. Part C: GRNI, three-way match, stock count variance

### What our system does today
- There is no goods receipt. Stock enters when a bill is posted: Dr 1200 Inventory, Cr 2000 A/P, stock +qty
  (checked 2026-12-22 on PI-2026-12-002). So goods received but not invoiced never exist in the books,
  and the GRNI balance is always zero.
- Purchase orders track billed quantities only (`purchase_order_invoice_items`, `billing_status`).
- Manual stock adjustments (`StockAdjustmentService`, reasons incl. "Stock count correction") change the
  quantity and write a stock movement with `unit_cost` = product purchase price, but post NO journal.
  Inventory to GL therefore drifts by every adjustment.

### Reference workflows (official docs, used as reference only)
| Topic | Odoo 19 | Zoho | Ours today |
|---|---|---|---|
| Bill control | Product policy "On ordered quantities" / "On received quantities"; 3-way matching setting sets "Should Be Paid" Yes / No / Exception; the page does not say Exception blocks payment ([control_bills](https://www.odoo.com/documentation/19.0/applications/inventory_and_mrp/purchase/manage_deals/control_bills.html)) | Bill Reconciliation: 2-way (bill vs PO) or 3-way (bill vs PO and purchase receive); violations shown on bill list, bill page and Record Payment, filter "Violated Bills"; blocking not stated ([validate-bills](https://www.zoho.com/en-in/erp/help/purchases/bills/validate-bills.html)) | Bill vs PO billed quantity only; no receipt |
| Receipt | Receipt validated in Inventory; accrual reports "Bill To Receive" / "Billed Not Received" ([inventory_valuation](https://www.odoo.com/documentation/19.0/applications/finance/accounting/get_started/inventory_valuation.html)) | Purchase Receive on the PO (partial allowed, "Save as Received"), "Convert to Bill" bills only received items ([purchase-receive](https://www.zoho.com/us/inventory/help/purchase-orders/purchase-receive.html)) | None |
| Postings | Valuation updated when bills are posted; a variation account buffers until accrual entries; price difference account only for Standard costing | Not stated on the pages read | Bill posts Dr Inventory / Cr A/P |
| Stock count | Physical Inventory: request a count (assignee, date), enter Counted, Difference computed, then Apply; no approval step described; journal accounts not named on the page ([count_products](https://www.odoo.com/documentation/19.0/applications/inventory_and_mrp/inventory/warehouses_storage/inventory_management/count_products.html); the given inventory_adjustments URL returned an empty page) | Stock Counts (Premium/Enterprise): create, assign, count in the mobile app, submit, approve per item (Matched/Unmatched) with reason or reject and recount; adjustment posted under "Cost of Goods Sold" by default ([stock-counts](https://www.zoho.com/us/inventory/help/items/stock-counts.html)) | Single manual adjustment, no count sheet, no approval, no journal |

### Proposed behaviour (each Blocked part needs the decision named)
| Requirement | Proposed | Decision needed |
|---|---|---|
| GRNI | New Goods Receipt on a purchase order (partial receipts, per warehouse). Receipt posts Dr Inventory / Cr GRNI (new configurable account); the bill made from it posts Dr GRNI / Cr A/P. GRNI report = receipts not yet billed. Old bills stay as they are, no rewrite | Use GRNI at all? Which account? Receipt cost = PO price? Where a bill price difference goes (inventory, a price variance account, or COGS)? Bills without a PO or receipt still allowed? |
| Three-way match | Compare PO, receipt and bill per line on quantity and price; exceptions report; flag on the bill | Tolerance (qty and price, % or amount)? Warning only or block posting/payment? Who may override, with reason in the audit trail? |
| Stock count variance | Count sheet per warehouse: assign, count, review, approve, apply. Applying posts one journal per count: loss Dr adjustment account / Cr 1200, gain the reverse, valued at a set cost; locked months refused | Adjustment account(s) for gain and loss? Valuation: last purchase price (used today), average cost, or other? Approval role and limit? Post journals for the existing manual adjustments too, or only from now on (no rewrite of history)? |

### Safe now (read-only, no accounting rule, no posting) - BUILT locally 2026-12-22, see log
1. Stock Count Variance report: existing adjustment movements (reason "Stock count correction" and the others)
   by warehouse, item, date and reason, quantity and value at the recorded unit cost, with a note that
   these adjustments post no journal today. Drill to the movement.
2. PO vs Bill exceptions (two-way) report: bill lines linked to a PO whose billed quantity exceeds the
   ordered quantity or whose unit price differs from the PO, shown without any tolerance (every
   difference listed). States that receipts do not exist, so it is not a three-way match.
Both use the finance report engine (screen, PDF, Excel, Arabic, company isolation, drill-down) and get
smoke tests (company isolation, values, empty company). No migration.

Follow-up 2026-12-22 (read-only, no rule added):
- Stock Count Variance: an adjustment with no unit cost shows "Unknown" in Unit Cost and Value (row
  highlighted), never QAR 0; its quantity stays in the row and in the quantity total. Money totals count
  known values only and are then labelled "(known values only)"; the total row reads "Total of known
  values (N adjustment(s) of unknown value left out)"; the summary adds "Adjustments of Unknown Value" and
  "Quantity of Unknown Value"; a note explains. Same text on screen, print/PDF and Excel (Excel writes
  "Unknown" as text).
- PO vs Bill (Two-Way): a "Result" line first in the summary and as the only row when there is nothing to
  list: "Nothing to check: no bill line of the period is linked to a purchase order" (warning) or "Checked
  N linked line(s): no differences found"; with differences "Checked N linked line(s): M with differences".
  Same on screen, print/PDF and Excel.
- Verified: 9 report tests; browser on local Brill with temporary rows (removed): all three PO states and
  the Unknown/mixed stock states on screen, print and Excel; Arabic texts added.

## 3. Step 5 items from Shakir's list

| Requirement | Odoo 19 (official) | Zoho | Ours | Proposed | Decision needed |
|---|---|---|---|---|---|
| End-of-service gratuity accrual by department | KSA and UAE payroll provision accounts accrue monthly ([saudi_arabia](https://www.odoo.com/documentation/19.0/applications/hr/payroll/payroll_localizations/saudi_arabia.html), [united_arab_emirates](https://www.odoo.com/documentation/19.0/applications/hr/payroll/payroll_localizations/united_arab_emirates.html)); no Qatar payroll localization ([payroll](https://www.odoo.com/documentation/19.0/applications/hr/payroll.html)) | Zoho Payroll help returned 403, not read | Nothing | Monthly accrual journal per employee + report by department | Qatar formula (days per year, basic or gross, service bands, contract types), accounts, start date |
| Pension for Qatari staff | No Qatar page | Not read | Nothing | Line in payroll and summary | Rates (employee/employer), base, who is in scope |
| WPS file reconciliation | UAE: .sif or .xlsx export with one employee record per employee and a control record | Not read | Nothing | Reconcile paid payroll to the WPS file totals | Qatar WPS file format and bank; reconcile only or also produce the file? |
| Chart of accounts to IFRS lines | Custom reports map accounts by code prefix or account tags ([customize](https://www.odoo.com/documentation/19.0/applications/finance/accounting/reporting/customize.html)) | Report builder, mapping not documented on the page read | Fixed report layout by account type | Mapping table account -> IFRS line, statements and lead sheets built from it | The IFRS line list and the mapping itself |
| Accruals and prepayments | Deferred revenues/expenses: entries generated on posting, methods Days/Months/Full Months ([deferred_revenues](https://www.odoo.com/documentation/19.0/applications/finance/accounting/customer_invoices/deferred_revenues.html), [deferred_expenses](https://www.odoo.com/documentation/19.0/applications/finance/accounting/vendor_bills/deferred_expenses.html)) | Not read | Nothing | Schedule per document line with monthly journals | Method, accounts, which documents |
| Unbilled / deferred revenue (IFRS 15) | Deferred revenues as above | Not read | Nothing | As above | Applicable to which contracts? |
| Expected credit loss (IFRS 9) | No official page found | No official page found | Nothing | Provision matrix report on AR aging | Loss rates per bucket, history period, posting or report only |
| FX revaluation | Exchange differences on payment; unrealised page not found ([multi_currency](https://www.odoo.com/documentation/19.0/applications/finance/accounting/get_started/multi_currency.html)) | Not read | Nothing | Month-end revaluation journal, reversed next day | Rate source, accounts, which balances |
| Consolidation / intercompany | Account mapping across companies; eliminations not covered ([consolidation](https://www.odoo.com/documentation/19.0/applications/finance/accounting/get_started/consolidation.html)) | Not read | Separate tenants | Group report across companies of one owner | Which companies form a group, elimination rules |
| Loans | Loan with computed schedule, principal and interest entries, 12-month reclassification ([loans](https://www.odoo.com/documentation/19.0/applications/finance/accounting/bank/loans.html)) | Not read | Nothing | Loan register and schedule | Does the company have loans; interest method |
| Cash flow forecast | No official page found | Not documented as forecast | Nothing | From due dates of open documents | Include recurring items, payroll? |
| Credit limit / hold | No official page found | Not read | Nothing | Field on customer + exceptions report | Limit per customer, warn or block sales |
| Scheduled report email | No official page found | Scheduled report emails ([Zoho Books reports page](https://www.zoho.com/books/accounting-software/accounting-financial-reports/), features page) | Nothing | Schedule per user and report | Needs a live queue worker (live has none) |
| Close checklist | Year-end checklist + lock dates ([year_end](https://www.odoo.com/documentation/19.0/applications/finance/accounting/reporting/year_end.html)) | Not read | Period lock exists | Task list per month with owner and status | Task list and owners |
| CWIP | Assets page has no CWIP | Not read | Nothing | Asset status "under construction", no depreciation | Capitalisation rule, accounts |

## 4. Questions for Shakir (send as they are)
1. Do you want goods receipts before bills (GRNI)? If yes: which GRNI account, and do receipts use the PO price?
2. When a bill price differs from the PO/receipt price, where should the difference go: inventory, a price variance account, or cost of sales?
3. Three-way match: what tolerance for quantity and for price (percent or amount)? Should a mismatch only warn, or block posting, or block payment? Who may override?
4. Stock counts: which account for count losses and which for gains? Value at last purchase price, average cost, or another method? Who approves a count, and is there an amount limit?
5. Should past manual stock adjustments get journals now, or only adjustments from a start date?
6. Gratuity: the Qatar formula you want (days per year, basic or gross salary, service bands, contract types), the provision and expense accounts, and the start date.
7. Pension for Qatari staff: rates for employee and employer, the salary base, and who is in scope.
8. WPS: which bank/format, and do you need the ERP to produce the file or only reconcile payroll to it?
9. IFRS: please send the financial statement line list and the account-to-line mapping (or approve one we draft).
10. Are any of these applicable now: deferred/unbilled revenue contracts, loans, foreign-currency balances to revalue, more than one company to consolidate, CWIP projects? For each yes, the accounting rule.
11. Expected credit loss: loss rate per aging bucket, or how to compute it; report only or post a provision journal?
12. Credit limits: should the ERP warn or block sales over the limit?
13. Close checklist: the monthly task list and owners.

## 5. Build order once decided
1. Safe reports now (section 2, items 1-2), with tests.
2. Stock count workflow with postings (after questions 4-5).
3. Goods receipt, GRNI and three-way match (after questions 1-3).
4. Step 5 items in the order Shakir ranks them (after questions 6-13).
Each build: plan reviewed, configurable accounts (no hard-coded ids), period lock, audit trail,
company isolation, reversals instead of edits, smoke tests via `phpunit.smoke.xml` only, browser check.

## 6. What can be built before the answers (2026-12-22)

Rule-independent work only: read-only lists, links to the source record, missing-data warnings. Nothing
here posts, values, revalues, blocks, or classifies. "Blocked" = the decision-dependent part waits for
Shakir; the safe part can be Passed while the question stays Blocked.

| Q | Safe work possible now | Decision-dependent work | Test evidence | Status |
|---|---|---|---|---|
| 1 GRNI | PO vs Bill (Two-Way) report; bills naming a PO without linked lines listed in Data Gaps, with link to the bill | Goods receipt document, GRNI account and journals | ProcurementStockChecksTest, RuleReadinessChecksTest; browser | Safe part Passed; Q Blocked |
| 2 Price difference | Every price difference listed in the two-way report | Where the difference posts | ProcurementStockChecksTest | Safe part Passed; Q Blocked |
| 3 Tolerance / blocking | Every difference listed, no tolerance | Tolerance values, warn/block posting or payment, override. A disabled tolerance setting was NOT built: with no approved behaviour it would only sit unused; build it with the rule | n/a | Blocked |
| 4 Stock counts | Stock Count Variance (Unknown when no cost, labelled totals); stock items without a purchase price in Data Gaps | Gain/loss accounts, valuation method, approver, limits | ProcurementStockChecksTest, RuleReadinessChecksTest; browser | Safe part Passed; Q Blocked |
| 5 Past adjustments | Existing Inventory to GL Reconciliation + Stock Count Variance show the drift | Journals for past or future adjustments | existing tests | Blocked |
| 6 Gratuity | Data Gaps: employees missing date of joining, basic salary, employment type (field names only, no values; employee permission required) | Formula, accounts, start date, accrual journal | RuleReadinessChecksTest (values hidden, permission) | Safe part Passed; Q Blocked |
| 7 Pension | Data Gaps: basic salary gap. Note: the employee record has no nationality field | Rates, base, scope. Adding a nationality field changes the HRM form: needs user approval | RuleReadinessChecksTest | Blocked |
| 8 WPS | Data Gaps: QID, bank name, account number, bank identifier code | Bank format, file output, reconciliation | RuleReadinessChecksTest | Safe part Passed; Q Blocked |
| 9 IFRS | Nothing built; a draft mapping needs Shakir's line list | Line list and account mapping | n/a | Blocked |
| 10 Applicability | Foreign-Currency Open Balances: open posted invoices/bills in another currency at the saved rate, rate-1 flagged, no revaluation | FX revaluation rule; deferred revenue, loans, consolidation, CWIP rules | RuleReadinessChecksTest (saved rate, drafts/paid/QAR/other company excluded, no balance change); browser | Safe part Passed; Q Blocked |
| 11 Expected credit loss | Existing AR aging, collections, DSO reports | Loss rates, report or journal | existing tests | Blocked |
| 12 Credit limits | Nothing: there is no credit limit field | Warn or block; adding the field needs approval | n/a | Blocked |
| 13 Close checklist | Existing Unposted and Draft Documents, Subledger to GL Summary | Task list and owners | existing tests | Blocked |

Also done before the table: the shared accounting Excel export wrote 0 as blank (PhpSpreadsheet fromArray
skips values loosely equal to null). Fixed in AccountingReportExcelExportService; all 32 finance reports
compared screen vs Excel on local Brill: 2278 number cells, 0 differences.

Data found: Brill bills PI-2026-10-002 and PI-2026-10-003 are USD with saved rate 1 (open 500 USD each),
flagged by the new report for checking; not changed.

## 7. Nationality and credit limit: audit and proposed fields (nationality built 2026-12-23 for S6; credit limit built 2026-12-23 for S8)

Audit of the local database and code, 2026-12-22.

### Existing data
| Need | Found | Equivalent? |
|---|---|---|
| Nationality (Q7) | `employees.country`, `country_code` | No: the address country of the shared address fields (Qatar needs only the country, Saudi Arabia the national address). Data: company 4 "Sri Lanka", 148 "Qatar", 5928 empty. |
| | `employees.qid_number` | No: Qatari citizens and residents both hold a QID. |
| | `employees.passport_number` | No: the issuing country is not stored. |
| | `users` | No country or nationality column. |
| | HRM document types and deduction types | Free text per company (for example "ID card", "Social Security / EPF Deduction" in one company); not a nationality. |
| | Code search "nationality" | No match outside the new Data Gaps report. |
| Credit limit (Q12) | `customers` | No limit column. `payment_terms` holds terms, not a limit. |
| | `vendors` | No column, but `Workdo\Account\Models\Vendor` lists `credit_limit` in fillable and casts and `Vendors/View.tsx` shows "Credit Limit". No migration ever made the column, so the page always shows "-". Leftover vendor-template code, unused by any controller. |
| | settings, other tables | No credit limit key or column. |
| | Exposure today | AR Aging, Collections, DSO, AR Subledger to GL reports already show open balances per customer. |

Neither field exists in an equivalent form.

### Proposed: employee nationality
- Column: `employees.nationality_code` char(2), nullable, ISO 3166-1 alpha-2. Pick it from the same country list as the address fields. Qatari = `QA`; no separate yes/no flag.
- Access: shown and edited only where the employee record already is: `edit-employees` to change it, and `manage-any-employees` or `manage-own-employees` to see it. It is personal data: reports show only "missing", never the value, unless Shakir's pension report needs the list. Changes are logged by the existing employee AuditTrail record.
- Migration: add nullable, no default, no backfill. Do not guess it from the address country or the passport. Rollback: drop the column. After adding it, Data Gaps lists every employee as "Nationality missing" until filled.
- Eventual use, only after Q7: choose the staff in scope for the Qatari pension (`QA`) and apply Shakir's rates and base. Possibly gratuity differences by nationality, if Shakir's rule has any.

### Proposed: customer credit limit
- Column: `customers.credit_limit` decimal(15,2), nullable, in the company base currency. Null means "not set". Whether 0 means "no credit" is a Q12 decision.
- Access: seen with `manage-customers`. Changed only with a new `edit-customer-credit-limit` permission (company role by default), so a salesperson cannot raise the limit of their own customer. Changes are logged by the existing customer AuditTrail record.
- Migration: add nullable, no default, no backfill. Rollback: drop the column.
- Vendor leftover: decide separately: either add `vendors.credit_limit` (information given by the supplier) or remove it from the Vendor model and view.
- Eventual use, only after Q12: first a read-only "Customers over Credit Limit" report. Exposure = open posted invoices in base currency; including drafts and sales orders is a decision. Then warn or block per Q12.

### Data Gaps report: isolation and permission check (2026-12-22)
- Tests (`RuleReadinessChecksTest`, 4 tests / 88 assertions) check screen JSON, print and Excel together:
  - own company employee shown and other company hidden, both ways
  - no report permission: show, print and Excel closed
  - report permission only: no employee rows, note shown
  - `manage-own-employees`: only the employees the user created
  - `manage-any-employees`: all of the company
  - field values never shown
- Real local data through the running server:
  - company 5928 sees its 3 employees, company 4 its 2, Brill 664 neither, in screen, print and Excel
  - company 4's bank names and account numbers appear in none of the outputs

## 8. Building without Shakir's answers (from 2026-12-22)

The user asked to build the rest with provisional, configurable policy instead of waiting. Each stage is
recorded here. Every stage carries both statuses:

- **Built locally with PROVISIONAL configurable policy**: the code exists on `shakir-finance-phase1`,
  local only, with the policy choices listed under the stage.
- **Requires external accounting/legal validation before live activation**: each feature has a company
  switch that is off unless set to `on`. Live companies never set it, so live behaviour does not change
  until Shakir or the accounts team validate the choices and the user switches it on.

Odoo and Zoho are used as workflow references only. Where they differ, both are described.

### Stage C1: goods receipts (quantities only) - built 2026-12-22

**Sources**
- Odoo 19, Purchase > Control bills: bills can be controlled "On received quantities"; receipts are
  validated in Inventory ([control_bills](https://www.odoo.com/documentation/19.0/applications/inventory_and_mrp/purchase/manage_deals/control_bills.html)).
- Odoo 19, Inventory valuation: stock valuation and accrual reports ("Bill To Receive", "Billed Not
  Received") ([inventory_valuation](https://www.odoo.com/documentation/19.0/applications/finance/accounting/get_started/inventory_valuation.html)).
- Zoho Inventory, Purchase Receive: receive from the PO, partial receipts allowed, "Save as Received",
  "Convert to Bill" bills received items ([purchase-receive](https://www.zoho.com/us/inventory/help/purchase-orders/purchase-receive.html)).
- They differ: Odoo receives through an Inventory transfer (picking) and posts valuation per its costing
  setup; Zoho records a purchase receive on the PO and the pages read do not state a journal. Neither page
  defines a return-before-bill rule; ours is our own provisional choice.

**Provisional behaviour (ours)**
- A goods receipt (GRN-YYYY-MM-NNN) is made from an issued PO only, one or more lines, partial allowed.
- No over-receipt: received quantity never exceeds ordered less already received (net of returns).
- Save as draft or save as received. A draft is checked again when received; only drafts can be deleted.
- Return to vendor before billing (GRT-YYYY-MM-NNN): limited to what that receipt received and to the
  quantity not yet billed on the PO line. Goods already billed go back through the bill's purchase return.
- No edit after receiving: cancel with a reason instead. A receipt with live returns cannot be cancelled.
- The receipt date must be in an open month (period lock), not in the future, not before the order date.
- The same request token saves once (double-click / retry protection).
- Company isolation: another company's receipts give 404; own-only users see only their own receipts.
- Audit trail: created, received, cancelled, deleted, shown in the Audit Trail report.
- PO shows a receipt status: Not Received / Partially Received / Received.
- **No stock movement and no journal in C1.** Stock and the bill posting are unchanged.

**Alternatives not chosen**: over-receipt tolerance (Odoo/Zoho let users receive more in some setups);
receive without a draft step; allow returning billed goods from the receipt.

**Settings**: `goods_receipts_enabled` (company setting, `on` to use; anything else = off). When off:
the "Receive goods" action and the receipts card are hidden on the PO, every receipt action returns 403,
and the Goods Receipts list shows a notice. Local Brill (664) is switched on for testing.

**Journal examples**: none in C1. Stage C2 will preview Dr Inventory / Cr GRNI at receipt and
Dr GRNI / Cr A/P at bill, with any price difference to a configured account.

**Migration**: `packages/workdo/PurchaseOrder/src/Database/Migrations/2026_12_23_000001_create_goods_receipts_tables.php`
adds `goods_receipts`, `goods_receipt_items`, `purchase_orders.receipt_status` (default `not_received`) and
7 permissions given to the company role. Run locally. **Rollback**: `down()` drops both tables, the
column and the permissions; no other data is touched. Existing POs and bills are not changed.

**Tests**: `tests/Smoke/GoodsReceiptsTest.php`, 9 tests (partial and over-receipt, draft re-check,
duplicate token, issued-only and dates, return limits, cancel reason and closed month, audit, other
company and missing permission, switch off). Browser on local Brill: receive, return, cancel, list,
PO card, Arabic, switch off and on.

**Shakir / accounts must validate**: whether goods receipts are used at all; return-before-bill rule;
no over-receipt; who may receive and cancel; whether receipts must exist before a bill (C3).

Status: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal
validation before live activation.

### Stage C2: GRNI posting (receipts and bills) - built 2026-12-22

**Sources**
- Odoo 19 Inventory valuation: with automated valuation, receipts and bills meet in a stock interim
  (received / to bill) account; accrual reports "Bill To Receive" and "Billed Not Received"; a price
  difference account is used with Standard costing ([inventory_valuation](https://www.odoo.com/documentation/19.0/applications/finance/accounting/get_started/inventory_valuation.html)).
- Odoo 19 Control bills: bills on received quantities ([control_bills](https://www.odoo.com/documentation/19.0/applications/inventory_and_mrp/purchase/manage_deals/control_bills.html)).
- Zoho Inventory Purchase Receive: receive on the PO, partial, "Convert to Bill" ([purchase-receive](https://www.zoho.com/us/inventory/help/purchase-orders/purchase-receive.html)).
  The Zoho pages read do not state a GRNI journal; our journal design is not taken from Zoho.
- They differ: Odoo's interim account and price-difference handling depend on its costing method; Zoho's
  pages describe the documents, not the postings. Our rule below is our own provisional choice.

**Provisional behaviour (ours)**
- Second switch `goods_receipts_posting` (off unless `on`; needs `goods_receipts_enabled` on too) and
  three company-chosen accounts: `grni_account_id` (must be credit-normal), `grni_inventory_account_id`
  (must be debit-normal), `grni_price_variance_account_id`; all three different. No account id is fixed in code.
  Page: Purchases > Goods Receipts > Settings (company owner or chart-of-accounts managers only).
- Receiving stock items (product type "product") with posting on: stock goes up in the receipt's
  warehouse and Dr Inventory / Cr GRNI at order price x order exchange rate. Services and typed lines are
  quantity-only. A warehouse is required.
- Goods a posted bill already stocked (billed before received) are not valued again by a later receipt.
- Return before billing: stock down, Dr GRNI / Cr Inventory at the receipt's cost. A return of a receipt
  that posted always posts, whatever the switch says now; a return of a quantity-only receipt posts nothing.
- Cancel: reverses the receipt journal (JournalReversal) and the stock. Refused if that receipt's goods
  are already billed (revert or cancel the bill first) or the stock is no longer there.
- Bill posting (lines linked to PO lines): the received and not yet billed quantity clears GRNI at its
  receipt cost and adds no stock; bill amount minus GRNI (price, discount and exchange-rate difference)
  goes to the price variance account (debit if dearer, credit if cheaper). Any quantity not received yet
  posts to the line account and adds stock exactly as before. Tax posts to 1500 as before.
- Revert to draft / cancel of such a bill: the matched part stays in stock and GRNI opens again (the bill
  journal reversal puts the GRNI back); the rest is removed from stock as before.
- Stock and journal change in one transaction; a failure (missing account, stock already used, closed
  month) leaves neither, and refuses the save-and-receive as a whole (no draft left).
- Historical bills, receipts and journals are never changed. Bills without PO links, and every bill
  while posting is off, post exactly as before.

**Previews**: a draft receipt shows "Journal preview" with the exact lines; a received one shows its
journal. A draft bill linked to received lines shows "GRNI preview" (quantity, GRNI, bill amount,
variance); a posted bill shows what it cleared. Report: Finance Reports > GRNI Reconciliation
(Provisional): subledger by order line vs the GRNI account balance, with the difference.

**Journal examples (exact lines from GrniPostingTest, company currency QAR)**
| Case | Lines |
|---|---|
| Receive 6 at 5.00 | Dr 1200 Inventory 30.00 / Cr GRNI 30.00 (typed line not valued) |
| Bill 4 of them at 5.50 + 5% tax | Dr GRNI 20.00, Dr Price variance 2.00, Dr 1500 VAT 1.10 / Cr 2000 A/P 23.10; no stock |
| Bill 4 received at 5.00 billed at 4.50 | Dr GRNI 20.00 / Cr Price variance 2.00, Cr 2000 A/P 18.00 |
| Bill 8 when 6 received | Dr GRNI 30.00, Dr 1200 Inventory 10.00 / Cr 2000 A/P 40.00; stock +2 by the bill |
| then receive the last 4 | only 2 valued: Dr 1200 10.00 / Cr GRNI 10.00; stock ends at 10 |
| Return 2 before billing | Dr GRNI 10.00 / Cr 1200 Inventory 10.00; stock -2 |
| USD order rate 3.64, bill rate 3.65, 2 x 5.00 | receipt Dr 1200 36.40 / Cr GRNI 36.40; bill Dr GRNI 36.40, Dr Price variance 0.10 / Cr A/P 36.50 |
| Posting off | receipt: no journal, no stock; bill Dr 1200 20.00 / Cr A/P 20.00, stock +4 (as before) |

**Alternatives not chosen**: exchange-rate difference to the exchange gain/loss accounts instead of
price variance; price difference back into inventory value (average cost) instead of a variance account;
valuing at product purchase price instead of order price; blocking a bill above received quantity (C3).

**Migration**: `2026_12_23_000002_add_grni_posting_to_goods_receipts.php` adds `goods_receipts.posting_mode`
(default `quantity`), `goods_receipts.journal_entry_id`, `goods_receipt_items.valued_quantity/unit_cost/value`
(default 0) and table `goods_receipt_bill_matches`. Run locally. **Rollback**: `down()` drops them. Before a
rollback with posted data, cancel the receipts and revert the matched bills first (their journals are
normal posted journals and stay); otherwise stock and GRNI would no longer match.

**Code touched outside the package** (all no-ops while posting is off): `JournalService::purchaseLineDebits`
and `createPurchaseInventoryJournal` (GRNI split, credit for a negative variance), ProductService
`PostPurchaseInvoiceListener` (skip matched quantity), `InvoiceReversionService::removePurchaseStock`
(keep matched stock, release matches), `PurchaseInvoiceController::show` + `Purchase/View.tsx` (GRNI card).

**Tests**: `tests/Smoke/GrniPostingTest.php`, 13 tests: receipt journal + preview, partial bill with price
difference and tax, cheaper bill, billed before received, return and cancellations, billed receipt cannot
be cancelled until the bill is reverted, failure leaves nothing, duplicate request and closed month,
foreign currency, posting off, order bill without receipts, report = GL on screen/print/Excel and company
isolation, settings validation and permission. Browser on local Brill with temporary data (removed):
settings saved on the page, receipt preview then journal JE-2026-208 (Dr 1200 30 / Cr GRNI 30), bill
PI-2026-12-004 preview then posted JE-2026-209 (Dr GRNI 20 / Cr A/P 20), stock 11 -> 17 not 21, GRNI
report 10.00 = GL, Arabic on settings, receipt and bill pages.

**Known gaps**: receipts do not write `stock_movements` rows (bills do not either), so the Stock
Movements page does not list them; the Inventory account chosen for GRNI should be the same account
bills use for stock lines (1200 by default), otherwise inventory is split across two accounts.

**Shakir / accounts must validate**: GRNI, inventory and variance accounts; order price x order rate as
receipt cost; exchange-rate difference in price variance; billed-before-received treatment; return and
cancel rules; whether a bill may post before receipt at all (C3 tolerances/blocking).

Status: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal
validation before live activation.

### Stage C3: three-way match (warnings by default, blocking off) - built 2026-12-22

**Sources (workflow reference only)**:
- Odoo 19, [control_bills](https://www.odoo.com/documentation/19.0/applications/inventory_and_mrp/purchase/manage_deals/control_bills.html):
  the bill control policy is "On ordered quantities" or "On received quantities". With the 3-way matching
  setting on, a bill gets a "Should Be Paid" status (Yes / No / Exception) from the received and billed
  quantities. That status is advisory: Odoo does not stop the bill from being posted.
- Zoho, [validate-bills](https://www.zoho.com/en-in/erp/help/purchases/bills/validate-bills.html): 2-way
  (PO and bill) or 3-way (PO, receipt and bill) validation, with the violations listed on the bill. The
  page read does not say that a violation blocks posting or payment.
- The two differ. Odoo flags payment and Zoho validates the bill. Neither is a claim about what our
  company must do. Our default (warnings only) matches neither exactly. Blocking is our own option,
  switched off.

**Provisional behaviour**:
- A bill line linked to a purchase order line is compared with that order line and its net receipts
  (received less returns).
- States: Matched, Not received, Billed more than received, Billed more than ordered, Price above order,
  Price below order, Not on the purchase order.
- Billed to date counts this bill plus every other bill linked to the order line, drafts included.
- The bill price is compared in order terms (converted with the bill and order rates).
- A stock line on a bill linked to an order, but not linked to an order line, shows "Not on the purchase
  order". This also covers a bill whose line links were lost when its draft was edited (see Known gaps).
- Quantity and price tolerances are in percent (0 = exact).
- The bill page shows a Three-way match card. The report "Three-Way Match Exceptions (Provisional)"
  (payables section) lists the exception lines on screen, print and Excel.
- **Blocking**: off by default. When on, a bill with an exception posts only for a user with the
  `override-three-way-match` permission (given to the company role), and only with a reason. The reason
  and the exceptions are kept in the bill history (`three_way_override`).

**Settings** (Purchases > Goods Receipts > Settings): `three_way_qty_tolerance_percent`,
`three_way_price_tolerance_percent` (0-100, default 0), `three_way_block_posting` (off unless `on`, and
only with goods receipts on). The check runs only when `goods_receipts_enabled` is on, so live is
unchanged.

**Inventory account check (C2 gap)**: with GRNI posting on, saving an inventory account different from
the account bills use for stock lines (1200 Inventory) is refused unless "I accept the difference" is
ticked. The settings page shows the warning with the bill account's name, and the GRNI Reconciliation
report adds a note when the accounts differ.

**Alternatives not chosen**: tolerance as an amount instead of a percent; blocking payment instead of
posting (Odoo's approach); blocking by default; different tolerances per vendor or product.

**Journal effect**: none. C3 posts nothing itself. An override posts the bill with the normal C2 journal.
For example, PI-2026-12-004 (8 billed at 5.50, 6 received at 5.00) posted JE-2026-209: Dr GRNI 30,
Dr price variance 3, Dr 1200 Inventory 11 / Cr A/P 44.

**Migration**: `2026_12_23_000003_add_three_way_match_override_permission.php` adds the permission and
gives it to the company role. Run locally. **Rollback**: `down()` removes the permission. The settings
rows need no rollback: with no rows, the defaults apply (tolerance 0, blocking off).

**Code touched**:
- New: `PurchaseOrder/src/Services/ThreeWayMatch.php` and
  `DoubleEntry/src/Services/FinanceReports/ThreeWayMatchExceptions.php` (registered in
  `FinanceReportRegistry`).
- Changed: `GoodsReceiptSettingsController` and `GoodsReceipts/Settings.tsx`;
  `PurchaseInvoiceController::post` (check inside the lock, before dispatch) and `::show`;
  `Purchase/View.tsx`; `GrniPosting::billInventoryAccountId` and `inventoryDiffers`; the
  `GrniReconciliation` note; Arabic strings.

**Tests**: `tests/Smoke/ThreeWayMatchTest.php`, 9 tests:
- every mismatch state
- tolerances
- partial receipts, bills and returns counted to date
- warnings do not stop posting by default
- blocking needs the permission and a reason, and posts once
- a bill whose line links were lost is still checked
- receipts off means no check
- the report in every output, for its own company only
- settings validation, including the inventory account check

Together with GrniPostingTest and GoodsReceiptsTest: 31 tests pass.

**Browser on local Brill** (temporary data, removed afterwards):
- Settings: the inventory warning showed "Bills post stock lines to 1200 - Inventory"; saving 1300
  without accepting was refused; blocking on and tolerances 0 were saved.
- Receipt of 6 posted JE-2026-208 (Dr 1200 30 / Cr GRNI 30).
- Bill of 8 at 5.50: the card showed "Billed more than received, Price above order".
- Post was refused with the message.
- Post with override and a reason posted JE-2026-209; the history row was written.
- The report showed the same row on screen, in print and in Excel.
- Arabic was checked on the bill card, the settings page and the report.

**Known gaps**:
- **Existing bug, also on live.** Editing a draft bill deletes its lines and creates them again
  (`PurchaseInvoiceController::update`). The order-line links (`purchase_order_invoice_items`) are then
  deleted by `ON DELETE CASCADE`. Effects:
  - the order's billed quantity drops;
  - with C2 posting on, the bill would post the received quantity to Inventory again, so stock and the
    inventory account would be counted twice.
  - C3 now flags such a bill ("Not on the purchase order") and blocks it when blocking is on.
  - **Fixed 2026-12-22**: `PurchaseInvoiceController::update` moves each link (with the line's new
    quantity) and the GRNI match history to the new line before the old lines are deleted, and refreshes
    the order's billing status. Tests: `tests/Smoke/BillEditOrderLinksTest.php`.
  - **User decisions 2026-12-22** (local workflow, not Shakir's approval):
    - Over-billing keeps the C3 warning and the optional block.
    - A PO-linked line may not change its product: remove it and add a separate non-PO line.
    - A line with GRNI match history may not be removed.
    - New lines get no PO-line picker and show "Not on the purchase order".
    - A line linked to several PO lines may not change its quantity until an allocation workflow is
      designed.
- No payment block (posting only).

**Shakir / accounts must validate**:
- tolerance values
- warn or block
- block posting or payment
- who may override
- whether drafts count in billed to date
- price compared in order currency

Status: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal
validation before live activation.

### Stage C4: stock counts (draft, review, approval) - built 2026-12-22

**Sources (workflow reference only)**:
- Zoho Inventory, [stock-counts](https://www.zoho.com/us/inventory/help/items/stock-counts.html): a count is
  made per warehouse for chosen items. Statuses are Yet To Start, Counting in Progress, Pending Approval,
  Completed and Cancelled. An approver marks items Matched or Unmatched; unmatched items are approved with a
  reason or rejected for a recount. The adjustment posts to Cost of Goods Sold by default (configurable),
  with the reason "Stock taking results". A cancelled count cannot be restored, and a completed count cannot
  be cancelled. The page does not say how the difference is valued.
- Odoo 19, physical inventory (count products page): counts are entered in a Counted column and applied
  with Apply or Apply All, with a reason and an accounting date. If stock moved after counting, Odoo asks
  for confirmation before applying. There is no separate approval step. A count is undone with "Revert
  Inventory Adjustment" from Moves History. The value follows the product's costing method (Standard,
  FIFO, AVCO) and posts to an inventory loss location account
  ([inventory_valuation](https://www.odoo.com/documentation/19.0/applications/finance/accounting/get_started/inventory_valuation.html)).
  The inventory_adjustments page returned an empty page and was not read.
- The two differ. Zoho has an approval step and posts to COGS; Odoo has no approval step and values by the
  costing method. Our workflow takes Zoho's review step and Odoo's "use the stock at the moment of applying".
  Neither is a claim about what our company must do.

**Provisional behaviour**:
- A count belongs to one warehouse. It lists every stock product held there, or only the chosen products.
  It is numbered SC-YYYY-MM-NNN per company. A repeated create request (same request token) makes one count.
- Statuses: Draft, Submitted, Approved, Reversed, Cancelled. Counts are entered in Draft. Submit needs a
  counted quantity on every line. The approver can send a submitted count back (Draft again) or approve it.
  Draft and submitted counts can be cancelled.
- Approval takes the stock on hand at that moment, not at counting. It sets the stock to the counted
  quantity and writes one stock movement per changed line (type adjustment, reason "Stock count correction",
  notes = count number). Lines with no difference write nothing.
- Valuation (setting): the product purchase price (default), or the last posted bill price (unit price x
  exchange rate). A line with a difference and no cost blocks approval with a message naming the products.
  It is never valued as zero. The page shows its value as "Unknown".
- Count posting (setting, off by default): one journal per approved count, dated the count date.
  Shortages: Dr count loss / Cr inventory. Surpluses: Dr inventory / Cr count gain.
- Reverse (approved counts only, reason required): reversal movements dated today, and the journal reversed
  with the usual reversal (dated today if the count's month is closed). Refused if the stock has since gone
  below the quantity to take back.
- The count date must be in an open month, at create and at approval.
- Old manual adjustments are not changed and get no journal.
- Every action is in the audit trail: created, changed (counts saved), submitted, back to draft, approved,
  reversed, cancelled.
- The Stock Count Variance report lists approved count movements next to manual adjustments (their notes
  show the count number). Its notes now say that manual adjustments post no journal and that an approved
  count posts one only when count posting is on.

**Settings** (Product & Service > Stock Counts > Settings; all off or empty unless set):
`stock_counts_enabled`, `stock_counts_posting`, `stock_count_valuation`, `stock_count_inventory_account_id`,
`stock_count_gain_account_id`, `stock_count_loss_account_id`. Posting needs counts switched on. The
inventory account must be debit-normal, and gain and loss must differ from it. If the inventory account is
not the 1200 account bills use, saving needs "I accept the difference" (the page shows the warning).
Permissions: manage-stock-counts, create-stock-counts, approve-stock-counts, reverse-stock-counts (given to
the company role). Switch off: the list stays readable; every other action is refused (403).

**Alternatives not chosen**: average cost or FIFO (the ERP does not track cost layers); posting to COGS
like Zoho (here the loss account is chosen); an approval limit by value; a rule that the counter and the
approver must be different people; applying without approval like Odoo.

**Journal examples** (accounts as chosen in settings):
- 3 short at 5.00: Dr count loss 15.00 / Cr 1200 Inventory 15.00.
- 2 over at 20.00: Dr 1200 Inventory 40.00 / Cr count gain 40.00.
- Reversal of the first: Dr 1200 Inventory 15.00 / Cr count loss 15.00.

**Migration**: `packages/workdo/ProductService/src/Database/Migrations/2026_12_23_000004_create_stock_counts_tables.php`
(run locally). It creates `stock_counts` and `stock_count_lines` and the 4 permissions. Rollback drops both
tables and the permissions. Before rolling back with real data, reverse the approved counts first, or their
stock movements and journals remain without a count document.

**Code**: StockCount and StockCountLine models, StockCountPolicy, StockCountService, StockCountController,
12 routes under `product-service/stock-counts`, pages StockCounts/Index, Create, Show, Settings, menu entry
"Stock Counts", StockCount registered in AuditDocuments, Arabic in the ProductService and DoubleEntry
ar.json files.

**Tests**: `tests/Smoke/StockCountsTest.php`, 9 tests: gain and loss journal, stock and variance report;
stock moved after submission; unknown cost blocks approval; last bill price with posting off; reversal;
reversal refused when the stock is gone; duplicate request, closed month and cancel; switch off,
permissions and other companies; settings validation.

**Browser check (local Brill, temporary data, removed afterwards)**: settings page with the 1200 warning;
count of 2 products; one line short 3 at 5.00, one line over 2 with no cost; approval disabled with the
"value is unknown, not zero" message; sent back, recounted, approved. JE posted Dr 5100 15.00 / Cr 1200
15.00; stock 11 to 8; one movement. Variance report showed the count row (notes SC-2026-12-001) on screen
and in print; Excel answered 200 from the same report data (cells not opened). Reverse: reversal JE Dr 1200
15.00 / Cr 5100 15.00, stock back to 11, audit rows created/changed/submitted/back to draft/approved/
reversed. All 4 pages in Arabic (only data and account names in English). Afterwards: count, journals,
movements, audit rows, settings and the temporary purchase price removed; stock 11; switch off.

**Known gaps**: no count sheet print or Excel; the counted inputs keep the values typed before a recount;
no count by bin or batch; no barcode entry.

**For Shakir / accounts to validate before live**:
1. Gain and loss accounts (Q4), and whether a loss should go to COGS instead.
2. Valuation: purchase price or last bill price, or average cost (needs cost tracking).
3. Who approves counts, and is there a value limit or a counter/approver separation rule?
4. Whether past manual adjustments need journals (Q5). Nothing is posted for them now.

**Status**: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal
validation before live activation.

### Stage C5: stock / GRNI / GL reconciliation and receipt history - built 2026-12-22

**Sources (workflow reference only)**:
- Odoo 19, [inventory_valuation](https://www.odoo.com/documentation/19.0/applications/finance/accounting/get_started/inventory_valuation.html):
  with automated valuation every stock move writes a valuation layer and a journal, so stock and the
  inventory account are kept together move by move. Receipts are moves, so they appear in Moves History.
- Zoho Inventory, [purchase-receive](https://www.zoho.com/us/inventory/help/purchase-orders/purchase-receive.html):
  a purchase receive adds the stock and is listed against the purchase order; a deleted receive takes the
  stock back out.
- The two differ: Odoo values each move; Zoho records the receive as a stock document. We keep our GRNI
  journal per receipt (C2) and add the history row; we do not add valuation layers. Neither is a claim
  about what our company must do.

**Provisional behaviour**:
- Stock Movements history: a goods receipt or return that moves stock (GRNI posting on) writes one row
  per stock line, in the same transaction as the stock change. The row is history only: the stock was
  already changed by the receipt; the row never changes it again.
  - Receipt: type goods_receipt, + quantity, reason "Goods receipt", notes = receipt number.
  - Return: type goods_return, - quantity, reason "Goods return".
  - Cancelling either writes the opposite row, dated today, reason "Receipt cancelled" / "Return
    cancelled", notes = number and the cancel reason. Every row keeps reference_type goods_receipt and
    the document id, so returns and cancellations trace back to their document.
  - Unit cost = the receipt's valued cost (PO price x PO rate). Only the valued quantity is written: a
    receipt of goods a bill already stocked writes only what it moved.
  - GRNI posting off: the receipt moves no stock, so it writes no row.
- Stock Movements page: new tabs Goods receipts and Goods returns, a summary card, the document number
  links to the receipt, and search also finds document numbers.
- Report "Stock, GRNI and GL Reconciliation (Provisional)" (Fixed Assets and Inventory section), read-only:
  1. Inventory: stock value (as Inventory to GL Reconciliation) against the inventory accounts (1200 plus
     the GRNI and stock count inventory accounts when they differ), with drill-down to the ledger.
  2. Known cause: adjustments with no journal (entered by hand, or a stock count approved with posting
     off), known values only; unknown-cost ones are counted, never valued as 0.
  3. Not explained: what remains of the inventory difference.
  4. GRNI: subledger against the GRNI account (same figures as GRNI Reconciliation), with drill-down.
  5. Receipt lines that moved stock with no history row (for receipts posted before C5).

**Settings**: none new. History follows the C2 switch `goods_receipts_posting` (off unless set).

**Alternatives not chosen**: valuation layers per move (Odoo); history rows for bills that stock goods
(bills write none today; adding them changes an existing flow and needs a decision); backfilling history
rows for old receipts (the report lists them instead).

**Journal examples**: none new. C5 posts nothing.

**Migration**: none. Rollback = remove the code; the history rows can stay (they are plain
stock_movements rows) or be deleted with `reference_type = 'goods_receipt'`.

**Code**: GrniPosting (history rows in postReceipt and reverseReceipt), StockMovementController (types,
search, summary), Stock/Movements.tsx, FinanceReports/StockGrniGlReconciliation.php, registry entry,
Arabic in the DoubleEntry and ProductService ar.json files.

**Tests**: `tests/Smoke/StockGrniGlReconciliationTest.php`, 6 tests: partial receipts (history once, stock
once, inventory difference unchanged, GRNI difference 0); bill before receipt (receipt writes only the 6 it
moved); return and both cancellations traceable, history sums to the stock change; posting off writes
nothing; each kind of difference (manual adjustment explained, manual GRNI journal 7.00, missing history
row) with print and Excel equal to the screen; other companies see neither the history nor the figures.

**Browser check (local Brill, temporary PO and accounts, removed afterwards)**: receipt GRN-2026-12-001 of
6 (JE Dr 1200 30 / Cr 2199 30), return GRT-2026-12-001 of 2; stock 11 to 17 to 15; Stock Movements shows
both rows with links to the documents and the new card; report screen, print and Excel equal: inventory
75.00 against GL 25.00 (difference 50.00 not explained), GRNI 20.00 = 20.00, missing history 0; report in
Arabic. Afterwards: stock 11, no receipts, movements, journals or temp accounts left; posting off.

**Found in the check (existing behaviour, not changed)**:
- Inventory valuation uses the latest stock cost. Before C5 receipts wrote no cost row; now a receipt's
  cost becomes the latest cost, so older units of the same product are valued at it. In the check, 11
  older units (no cost before) moved to 5.00 each, which is the 50.00 "not explained". This changes the
  figures of Inventory Valuation and Inventory to GL Reconciliation once GRNI posting is used.
- The Stock Movements page shows the date one day early for every row (2026-12-21 for movements dated
  2026-12-22): a time-zone display issue in the existing page, all movement types. Fixed 2026-12-22: the page now gets
  the stored date as written (StockMovementDatesTest).
- Existing Stock Movements labels (tabs, sort, reasons) have no Arabic; only the new labels were added.

**For Shakir / accounts to validate before live**:
1. Whether the latest receipt cost should value older stock (current method), or a costing method is
   needed (average or FIFO).
2. Whether bills that stock goods should also write history rows.
3. Whether old receipts need backfilled history rows.

**Status**: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal
validation before live activation.

### Inventory valuation mismatch found in C5 (QAR 50.00) - documented 2026-12-22, NOT corrected

**What happened (local Brill browser check)**: product "Mobile App Guidebook Design" had 11 units: 1 from a
posted bill (GL 1200 +5.00) and 10 from a manual "Stock count correction" with no cost. A GRNI receipt of 6
at 5.00 (GL 1200 +30.00), less a return of 2, gave 15 units. The stock value became 15 x 5.00 = 75.00
against GL 25.00, so 50.00 was "not explained".

**Cause**: Inventory Valuation, Inventory to GL Reconciliation and the C5 report value every unit on hand at
the product's latest recorded cost (latest stock movement with a cost, else purchase price). Before C5 no
receipt wrote a cost row; now it does, so the receipt price is applied to older units too. The 10 units that
had no cost are valued at 5.00 (50.00) with no journal. No stored figure changed; only the report estimate.

**Proposed correction (read-only, needs approval of the costing method first)**:
1. Value stock from its own history at report time: a moving average of the inflows that have a known cost
   (bills, receipts, counts and adjustments with a cost), applied only to the units those inflows brought.
2. Units that came in with no cost stay "Unknown": their quantity is shown, they get no value, and money
   totals say "known values only" (as in Stock Count Variance). They never take a later receipt's cost.
3. Bills that add stock write a history row with their cost (C5 validation 2), so the average has every
   known inflow. Until then, bill units are valued at the purchase price as today.
4. Nothing is revalued or posted. No journal, no change to stored costs or movements, no back-dating.
   A separate, approved adjustment journal would be needed to move any old difference into the GL.

**Effect on the case above**: the 6 received units (less 2 returned) are valued 20.00; the 1 bill unit 5.00;
the 10 units with no cost are Unknown. Stock value 25.00 = GL 25.00, "not explained" 0.00, and the report
shows 10 units of unknown value.

**Tests**:
- Now: `StockGrniGlReconciliationTest::test_a_receipt_cost_revalues_older_units_without_cost` reproduces the
  current behaviour (10 units with no cost, receipt of 6 at 5.00: stock value +80.00, GL +30.00, not
  explained +50.00). It is meant to fail on purpose when the correction is built, and then be changed to
  expect +30.00 value, +0.00 not explained and 10 units Unknown.
- To add with the correction: two receipts at 5.00 and 7.00 give an average of 6.00; a count loss takes
  units out at the average; a bill unit uses its bill cost once bills write history; another company's
  movements never enter the average; Inventory Valuation, Inventory to GL and the C5 report agree.

**Decision needed (Shakir / accounts)**: the costing method (moving average, FIFO or standard cost), and
whether units without a cost may be valued at the purchase price instead of shown as Unknown.

### Stage S1: IFRS mapping (configurable preview) - built 2026-12-22

**Status**: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal
validation before live activation.

**Sources (workflow reference only)**:
- Odoo 19, [customize reports](https://www.odoo.com/documentation/19.0/applications/finance/accounting/reporting/customize.html):
  report lines are defined by the report, and accounts reach a line through rules such as account code
  prefixes or account tags. A new account with a matching prefix lands on a line without anyone choosing it.
- Zoho: the pages read describe fixed report layouts with account groups; no account-to-line mapping
  screen was found. We do not claim Zoho has one.
- The two differ. We use neither default: our lines are company data, and each account is mapped by hand.
  Neither product is a claim about IFRS compliance.

**Provisional behaviour**:
- Company switch `ifrs_mapping_enabled` (off unless set to on). While off, lines and mappings cannot be
  changed and the preview report is empty with a note.
- Page Accounting > IFRS Mapping (permission `manage-ifrs-mapping`): statement lines (statement, section,
  code, name, order, which balance shows as positive) and one line select per account.
- "Add starter lines (draft)" adds 21 line names drawn from the IAS 1 minimum line items. It is idempotent
  by code and maps no account. The accountants change or delete them.
- Mapping is manual only. An account may map only to a line of its own statement (balance sheet accounts
  to the statement of financial position, income and expense accounts to profit or loss). Another
  company's line or account is refused.
- A line with accounts cannot be deleted or moved to the other statement.
- Report "IFRS Statements Preview (Provisional)" (Financial Statements section), read-only:
  - Statement of financial position as of the end date and profit or loss for the period, built from the
    mapping, with section subtotals and drill-down per line.
  - A computed equity row "Profit and loss to date" (all income and expense accounts), not mapped.
  - Every account with a figure and no mapping is listed under "Not mapped", with a total and count.
  - Checks: ledger debits less credits as of the end date (0 when the trial balance balances); profit per
    ledger less profit from mapped lines (the unmapped income and expense).
- Audit: switch changes, lines (created, changed, deleted) and mappings are recorded in the audit trail.

**Journal examples**: none. S1 posts no journal and changes no balance. The existing Balance Sheet and
Profit & Loss do not use the mapping.

**Alternatives not chosen**: automatic mapping by account code prefix or by account type (as Odoo's
rules do), because a guessed mapping looks final and is IFRS classification; account tags; a fixed
IFRS line list in code.

**Migration**: `packages/workdo/DoubleEntry/src/Database/Migrations/2026_12_23_000005_create_ifrs_mapping_tables.php`
(run locally). Creates `ifrs_lines` and `ifrs_account_mappings` (one mapping per account per company) and
the permission `manage-ifrs-mapping` for the company role. Rollback drops both tables and the permission.
No existing table or row changes.

**Tests** (`tests/Smoke/IfrsMappingTest.php`, 5 tests): off by default; starter adds names only; the preview
equals the ledger with print/Excel parity and no journal change; wrong statement, line in use, duplicate
code and another company refused; a user without the permission gets 403; audit sequence.

**Browser check (local Brill, 2026-12-22)**:
- Switched on, added the starter lines (21 lines, 0 accounts), mapped 1200 to Inventories and 4100 to
  Revenue by hand. Unmapped count went 153 to 151.
- Report screen, print and Excel agree: profit per ledger -19,097.45; profit from mapped lines -2,500.00
  (4100 has one posted debit of 2,500 in 2026, so credit-positive shows it negative); 32 balance sheet and
  29 income/expense accounts with figures not mapped; trial balance check 0.00; unmapped income and expense
  -16,597.45. Excel carries both notes.
- Arabic: page and report fully in Arabic; only stored data (line and account names) stays English.
- Audit rows: the switch, 21 lines, 2 mappings.
- All test data removed (lines, mappings, switch, audit rows); the switch is off; the user's language is
  back to English.

**Known gaps**: a mapping audit row has no document number (the account code would help); the help text
"While it is off..." shows in both states.

**For Shakir / accounts to validate before live (Q9)**: the statement line list and order; the
account-to-line mapping; whether profit to date should split into retained earnings and current-year
profit; which accounts are current or non-current.

### Stage S2: accrual, prepayment and deferred-revenue schedules (preview only) - built 2026-12-23

**Status**: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal
validation before live activation. There is no posting code at all in S2.

**Sources (workflow reference only, not re-read for this stage; to be checked before live)**: Odoo 19
documents deferred expenses and revenues set from a start and end date on an invoice or bill line
([deferred revenues](https://www.odoo.com/documentation/19.0/applications/finance/accounting/customer_invoices/deferred_revenues.html),
[deferred expenses](https://www.odoo.com/documentation/19.0/applications/finance/accounting/vendor_bills/deferred_expenses.html)).
No Zoho page was read for this stage, so no Zoho behaviour is claimed. We follow no product default: a
schedule is a separate record linked to one source line, and it only previews its journals. No product
is a claim about our accounting policy.

**Provisional behaviour**:
- Company switch `period_schedules_enabled` (off unless set to on). While off, schedules cannot be added
  or changed and the report is empty with a note. Permission `manage-period-schedules`.
- Page Reports > Accrual and Deferral Schedules: find a source document by number, pick its line, set
  amount, start and end date, method, balance sheet account and profit or loss account.
- Types and their source line:
  - Prepayment: a bill line. Preview Dr expense (P&L) / Cr prepaid asset (balance).
  - Deferred revenue: a sales invoice line. Preview Dr deferred revenue (balance) / Cr revenue (P&L).
  - Accrued expense: a purchase order line. Preview Dr expense (P&L) / Cr accrued liability (balance).
- Source line amount = quantity x price less line discount, x the document's exchange rate, before tax.
  The schedule amount may be lower (part of a line) but not higher.
- Months: every calendar month the dates touch. Method "by days" weights each month by its days (partial
  first and last months); "equal months" gives each month the same weight. Shares are whole cents found
  by largest-remainder rounding, so they always add up exactly to the amount and are never negative.
- Accounts: optional at save (the schedule is flagged), but a chosen account must be the company's,
  active, and of the right kind (prepaid: assets; deferred revenue and accrual: liabilities; expense or
  revenue for the P&L side).
- Flags ("Needs a look"): missing, inactive or wrong-kind account; source line deleted; source document
  cancelled; source document draft or not issued; source line changed after the schedule was saved (the
  user can accept the new amount on edit, which is audited); schedule amount above the line; another
  active schedule on the same line with overlapping dates, or schedules on a line adding up to more than
  it; months in closed periods; source line posted to an account other than the balance sheet account
  (spreading it would count it twice).
- Edit (active schedules only) and cancel (reason required; the schedule stays for the record) are
  audited. Cancelled schedules leave the report and are counted in its summary.
- Report "Accrual and Deferral Schedules (Provisional)" (Financial Statements, period filter): one row
  per schedule month in the period, grouped by type with subtotals, linked to the schedule and to the
  source document; summary of the amount, flagged schedules, months in closed periods and cancelled
  schedules.
- Numbers: PS-<year of start date>-NNN per company.

**Journal examples (preview only, not posted)**: a 20.00 prepayment 15 Dec 2026 to 14 Mar 2027 by days
(17 + 31 + 28 + 14 days) shows Dr 5104 / Cr 1300 of 3.78, 6.89, 6.22, 3.11 = 20.00. A 100.00 deferred
revenue over 12 equal months shows 8.34 for four months and 8.33 for eight = 100.00.

**Alternatives not chosen**: posting the monthly journals (needs Shakir's approval of accounts and
timing); auto-creating schedules from invoice line dates (Odoo); storing month rows (computing them keeps
the total exact after any edit); accrual reversal when the bill arrives (needs a rule: Q10).

**Migration**: `packages/workdo/DoubleEntry/src/Database/Migrations/2026_12_23_000006_create_period_schedules_table.php`
(run locally). Creates `period_schedules` and the permission `manage-period-schedules` for the company
role. Rollback drops the table and the permission. No existing table, journal or statement changes.

**Tests** (`tests/Smoke/PeriodSchedulesTest.php`, 7 tests): rounding and partial months (exact cents,
never negative); off by default; prepayment preview, source link, journal shapes, no journal created or
changed, audit; every flag and refused values; edit, accept-new-amount, cancel, audit sequence, cancelled
leave the report; screen/print/Excel parity and period filter; other company (404, refused source line,
empty lookup and report) and a user without the permission (403).

**Browser check (local Brill, 2026-12-23)**: switched on; prepayment PS-2026-001 on PI-2026-12-001
"Acrylic Signages Installations" (20.00) by days, flagged because the bill line went to expense 5104;
deferred revenue PS-2027-001 on SI-2026-12-002 (100.00, equal months) flagged for missing balance account
and the invoice being cancelled; overlapping PS-2027-002 flagged, then cancelled with a reason, which
cleared the overlap on PS-2026-001; PS-2026-001 edited to 18.00. Report screen = print = Excel (118.00 =
18.00 + 100.00), schedule and source links work, Arabic OK (stored names stay English). Audit rows:
switch, 3 created, 1 cancelled, 1 changed. All data and audit rows removed; switch off; language English.
Closed months were checked in the tests only (local Brill has no closed month).

**For Shakir / accounts to validate before live (Q10)**: which types are used; the prepaid, deferred
revenue and accrued liability accounts; by days or equal months; whether the bill or invoice line should
post straight to the balance sheet account; posting date (month end); accrual reversal when the bill
arrives; tax treatment; posting approval.

### Stage S3: FX revaluation (preview only) - built 2026-12-23

**Status**: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal
validation before live activation. Nothing is posted: there is no posting code.

**Sources**: Odoo and Zoho pages were not re-read for this stage. No claim is made about how either one
revalues, and no competitor default is used as our rule.

**What it does**:
- Accounting > FX Revaluation (permission `manage-fx-revaluation`): a company switch
  `fx_revaluation_enabled` (off unless `on`); the unrealised gain account (an active revenue account) and
  the unrealised loss account (an active expense account); and a list of closing rates (date, currency,
  rate, notes). The base currency is refused, one rate per currency and date, delete to change.
- Report "FX Revaluation Preview (Provisional)" (Finance Reports, cash section, as-of date): every posted,
  not cancelled sales invoice and bill in a foreign currency dated on or before the date.
  - Open amount = document total less payments allocated with a payment date up to the date. A document
    cancelled by the date is left out.
  - Booked value = open x saved rate; revalued = open x closing rate (rate dated on or before the date,
    the latest one); difference rounded to the cent per document.
  - Proposed journal on the date, netted per account, and its reversal on the next day.
- Flags: saved at rate 1; no closing rate for the currency; no saved rate; payments do not explain the
  stored balance; journal date in a closed month (summary count).
- Nothing changes: balances, exchange rates and journals stay as they are. The rate-1 documents are only
  flagged, never corrected.

**Journal examples (provisional)**:
- Receivable worth more: Dr 1100 AR / Cr unrealised gain. Worth less: Dr unrealised loss / Cr 1100 AR.
- Payable worth more: Dr unrealised loss / Cr 2000 AP. Worth less: Dr 2000 AP / Cr unrealised gain.
- Reversal next day: the same lines with the sides swapped.
- Test example (EUR, closing 4.05): bill 1000 at 4.00 with 400 paid before the date and 100 after,
  open 600, loss 30.00; invoice 500 at 4.00, gain 25.00; invoice 333.33 at 4.1234, loss 24.46. Journal:
  AR Dr 0.54, AP Cr 30.00, 4300 Cr 25.00, 5810 Dr 54.46.

**Alternatives not chosen**: post and keep (no reversal) and adjust the documents' booked value; rate
per document type; revalue bank and other monetary accounts too; round per currency instead of per
document.

**Migration**: `2026_12_23_000007_create_fx_revaluation_rates_table` (table `fx_revaluation_rates`,
permission `manage-fx-revaluation`), run locally. Rollback drops both. No existing table changes.

**Tests** (`tests/Smoke/FxRevaluationTest.php`, 6 tests): partial payments before and after the date;
gains and losses; rounding; rate 1 and missing rate flags; closed month; switch off gives an empty
report; screen/print/Excel parity; other company (404, empty rates) and a user without the permission
(403); audit order; no journal or balance changes; Brill PI-2026-10-002 and -003 flagged and left at
rate 1.

**Browser check (local Brill, 2026-12-23)**: switched on; gain 4300, loss 5810; USD 3.64 for 2026-12-23
saved. QAR refused ("Enter a foreign currency: QAR is the base currency."), duplicate refused. Preview at
2026-12-23: screen = print = Excel, three USD bills at rate 1 each 500 open, 1,320.00 loss each, journal
Dr 5810 3,960.00 / Cr 2000 3,960.00, reversal 2026-12-24, bill links work, Arabic OK (stored names stay
English). All data, settings and audit rows removed; switch off; exchange rates still 1.

**Found, not changed**: PI-2026-10-001 is paid (balance 0) but its three Zoho-imported vendor payments
have no allocation rows, so the payment date is unknown. The preview counts it as 500 open and flags it
("The payments found do not explain the current balance"), and its 1,320.00 is in the journal total.
Decide whether flagged documents should be left out of the journal, or the allocations be added first.

**Update 2026-12-23: flagged documents left out of the journal**:
- A document with a rate that is not verified (rate 1 or none) or whose payments do not explain its
  balance stays visible but is left out of the proposed journal and its reversal (column "In Proposed
  Journal": In / Left out / In, after review).
- Each section shows three subtotals: difference in the proposed journal, difference left out, total
  potential difference. The summary shows the gain, loss and net in the journal, the net left out, the
  total potential net and the number of documents left out. Screen, print and Excel carry the same values.
- An accountant can record a review with a reason on the FX Revaluation page ("Documents left out of
  the proposed journal"). The review stores a snapshot and sha256 fingerprint of the document's currency,
  rate, total, balance and allocated payments. It lets the document in only while those values are
  unchanged; any change ends it ("no longer applies") and the document is left out again. A document
  corrected at its source needs no review. A review never changes the document, its payments or its rate.
  Reviews are audited (`fx_revaluation_review`), company-only (404 for another company) and need the
  permission and the switch on.
- Migration `2026_12_23_000008_create_fx_revaluation_reviews_table` (table `fx_revaluation_reviews`), run
  locally. Rollback drops the table.
- The Zoho-import payments and the rate-1 bills are not repaired.
- Tests: FxRevaluationTest now 8 tests (flagged documents left out of journal and reversal with the
  three amounts on screen, print and Excel; a review lets one in without changing it and lapses when the
  document changes; a corrected document is in without review; other company, staff and audit).
  `AuditCompanySeparationTest` fixture builder now fills JSON columns.
- Browser (local Brill, 2026-12-23, USD 3.64): before review all three USD bills left out (journal
  empty); after reviewing PI-2026-10-002: journal Dr 5810 / Cr 2000 1,320.00, left out -2,640.00, total
  potential -3,960.00, 2 left out; screen = print = Excel; empty reason refused; bills unchanged
  (updated_at, rate, balance), no journal; review removed in the UI; Arabic OK. Data, settings and
  audit rows removed; switch off.
- Extra decision for Shakir: may a reviewed document enter the journal, and who may review.
- Label (2026-12-23): a reviewed document shows "Included by manual review" in the journal column and
  "Included by manual review: source data unchanged. Reviewed by <name> on <date time>: <reason>". The
  audit trail row (`fx_revaluation_review` created/deleted) holds the reviewer (user_name), the time
  (created_at), the reason and the reviewed snapshot; tested.

**For Shakir / accounts to validate before live (Q10)**:
1. Unrealised gain and loss accounts, and whether they are the same as the realised exchange accounts.
2. Scope: AR and AP only, or also bank, cash and other monetary balances in foreign currency.
3. Rate source, who enters it, and the rate date (month end).
4. Reverse on the next day, or carry the revalued amount forward.
5. Rounding per document or per currency.
6. The Brill USD bills at rate 1: the correct rate and how to correct them (they stay flagged until then).
7. Documents whose payments do not explain the balance (imported payments without allocations).
8. Control accounts: 1100 and 2000 found by code; confirm or make them settings.
9. Who approves posting, and the rule for a closed month.
10. Frequency: monthly, quarterly or year end only.

### Stage S4: expected credit loss provision (preview only) - built 2026-12-23

**Status**: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal
validation before live activation. There is no journal and no posting code.

**Sources**: Odoo and Zoho pages were not read for this stage. No claim is made about how either one
computes a provision, and no competitor default rate is used.

**What it does**:
- Accounting > Expected Credit Loss (permission `manage-ecl-preview`): a switch `ecl_preview_enabled`
  (off unless `on`) and a loss rate in percent for each bucket: not yet due, 1-30, 31-60, 61-90 and over
  90 days overdue (settings `ecl_rate_<bucket>`). 0 to 100, up to 4 decimals. Empty means "not set",
  which is different from 0. Rate changes are audited ("Expected credit loss rates").
- Report "Expected Credit Loss Preview (Provisional)" (Finance Reports, receivables, as-of date):
  - uses the same open invoices, balances (company currency) and buckets as the Invoice Aging page
  - provision per invoice = open balance x bucket rate, rounded to the cent; buckets and customers add
    those up
  - a provision matrix (balance, rate, provision per bucket), then each customer and invoice, with links
  - a bucket or invoice without a rate shows the expected loss as Unknown (blank, warning), never 0;
    totals then say "known values only" and the summary shows the open balance without a rate
- Not deducted (as on the Invoice Aging page): credit notes and unallocated customer payments.

**Migration**: `2026_12_23_000009_add_ecl_preview_permission` (permission only), run locally. Rollback
deletes the permission. Settings rows `ecl_*` can be deleted to undo the rates.

**Tests** (`tests/Smoke/ExpectedCreditLossTest.php`, 5 tests): off by default; buckets, partial
payment, cent rounding (333.33 x 2.5% = 8.33); Unknown without a rate and "known values only" totals;
0% is a real rate; invoices dated after the as-of date left out; rate validation (over 100, negative,
text, 5 decimals); screen/print/Excel parity, Unknown not written as 0 in Excel; other company and
staff without the permission; audit; nothing posted or changed.

**Browser check (local Brill, as of 2026-12-23)**: switched on; rates 1 / 2.5 / 10 / 25 / not set;
150 refused by the field. Open receivables 131,145.90 = Invoice Aging total; buckets 1,500 / 2,250 /
33,500 / 7,620 / 86,275.90 = Invoice Aging buckets. Expected credit loss (known values only) 5,326.25;
over 90 days Unknown (86,275.90, 24 invoices). Screen = print = Excel; 32 invoice links; Arabic OK
(customer names stay English). Fixed during the check: a customer with only unknown invoices showed
0.00; now blank with "Unknown". Settings and audit rows removed; switch off.

**For Shakir / accounts to validate before live (Q11)**:
1. The loss rate for each bucket, and the evidence for it (history, forward-looking adjustment).
2. The buckets (by days overdue, or other groupings such as customer type).
3. Whether credit notes, unallocated payments and customer deposits are deducted first.
4. Individually assessed customers (specific provisions) and write-offs.
5. Report only, or a provision journal: which allowance and expense accounts, and how often.
6. Foreign-currency invoices: provision on the company-currency balance, as now.

### Stage S5: end-of-service gratuity (preview only) - built 2026-12-23

**Status**: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal
validation before live activation. It is not a Qatar legal calculation. Nothing is posted, no payable
is created, payroll and employee records are not changed. There is no posting or payment code.

**Sources**: no Odoo, Zoho or Qatar Labour Law page was read for this stage. No rule is claimed as the
legal one; every part of the formula is a company setting left empty until validated.

**What it does**:
- Accounting > Gratuity (permission `manage-gratuity-preview`): switch `gratuity_preview_enabled` (off
  unless `on`) and a formula: gratuity days per year (0-365), daily rate (monthly basic / 30, or monthly
  basic x 12 / 365), minimum service in years, part years (pro-rated or completed years only), and the
  employment types in scope (only types found on employee records). Empty = not set. Formula changes are
  audited ("Gratuity formula", with every value, user and time).
- Report "Gratuity Preview (Provisional)" (Finance Reports, statements, as-of date). For each employee:
  employment type, date of joining, service counted to (as-of date, or an approved termination /
  accepted resignation on or before it, earliest one), years of service (days / 365), monthly basic
  salary, daily rate, the calculation written out, the gratuity, and what needs a look. The notes repeat
  the formula and the assumptions (basic salary on the record today, no allowances, no salary history,
  unpaid leave not deducted).
- Unknown (blank, never 0, totals "known values only"): no date of joining, no basic salary, no
  employment type, date of birth not before joining, leaving date before joining, formula not complete.
  Separate states: below the minimum service (0, counted), employment type not in scope, joins after
  the date.
- Who sees what: rows need `manage-gratuity-preview` and the employee rights used by the HRM module
  (`manage-employees` + `manage-any-employees`, or `manage-own-employees` for the employees the user
  created or is). Otherwise no rows and a note. Company-only.

**Migration**: `2026_12_23_000010_add_gratuity_preview_permission` (permission only), run locally.
Rollback deletes the permission. Settings rows `gratuity_*` can be deleted to undo the formula.

**Tests** (`tests/Smoke/GratuityPreviewTest.php`, 5 tests): off by default; 2029-01-01 to 2031-12-31
at 3,000 / 30 x 21 days pro-rated = 6,294.25; terminated after 546 days = 3,141.37; completed years
with x 12 / 365 = 4,142.47; a pending termination does not end the service; minimum service, scope,
joins later; Unknown for each missing or inconsistent field and for an incomplete formula; validation;
audit (values, user); screen/print/Excel parity (Unknown not written as 0); other company; staff without
the gratuity right, without employee rights, own employees only, all employees; nothing posted, payroll
tables and employee rows unchanged.

**Browser check (company 5928, as of 2026-12-23; Brill has no employees)**: switched on; 21 days, / 30,
pro-rated, Full Time + Contract. With minimum service empty: every in-scope amount Unknown ("Formula not
complete"). Minimum 1: Amal Perera 0.8137 years, below the minimum, 0. Minimum 0: 150.0000 x 21 x
0.8137 = 2,563.15. Ravi Das: service to 2026-12-06 (accepted resignation, earlier than the approved
termination of 2026-12-14), Unknown (no basic salary). Sara Khan (Part Time) not in scope. Screen =
print = Excel (Excel shows text figures such as 150.0000 as 150). Audit Trail shows each formula change
with user, time and values. Arabic OK (names and employment types stay English). Settings, audit rows
and language restored; employee rows unchanged; switch off.

**For Shakir / accounts to validate before live (Q6)**:
1. The Qatar end-of-service rule to apply: days per year (the law's minimum or the contract's), and any
   service bands.
2. Salary basis: last basic salary, or basic plus some allowances; whether salary history matters.
3. Daily rate: / 30 or x 12 / 365 (or the contract's).
4. Minimum service before any gratuity, and whether part years count pro-rata.
5. Employment types and contract types in scope (contract, part time, probation, Qatari staff under
   the pension law).
6. Whether resignation, termination for cause, or end of contract change the amount.
7. Unpaid leave and absence deducted from service.
8. The provision journal: gratuity expense and end-of-service liability accounts, monthly or yearly,
   and who approves it; payment at leaving through payroll or a bill.

### Stage S6: employee nationality and pension contribution preview (preview only) - built 2026-12-23

Status: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal validation
before live activation. No journal, no payable, no payroll change; switch `pension_preview_enabled` off.

**Nationality field (data only).** User approved adding it on 2026-12-23 for S6 (credit limit is still not
approved). Hrm migration `2026_12_23_000001_add_nationality_code_to_employees_table`: nullable `char(2)` after
`country_code`, no default, no backfill; rollback drops the column. Employee Create and Edit forms have an
optional "Nationality" picker (the same country list as the address, without the typed-name fallback, plus a
Clear button); the Show page Employment tab shows it. Saved in capitals; rules `nullable|size:2|letters`.
It is never taken from the address country, passport or QID. Access is the existing employee access:
`edit-employees` to change, `manage-any-employees` / `manage-own-employees` to see. The value is in the
employee audit history (`AuditMasterRecords` fields, label "Nationality").

**Pension preview.** Page Reports > Pension (`manage-pension-preview`, migration
`2026_12_23_000011_add_pension_preview_permission`): switch, nationalities in scope (ISO codes), employee rate %
and employer rate % (0-100; empty = not set). Settings changes need the switch on and are in the audit trail
("Pension preview", "Pension rates"). Finance report "Pension Contribution Preview (Provisional)"
(`pension-preview`, as-of date), screen/print/Excel from one handler:
- Employees in service on the date (joined on or before it; not left before it by approved termination or
  accepted resignation). Others are listed as "not in service", not counted.
- Contribution for one month = monthly basic salary on the record x rate, rounded per employee and part.
- Nationality on the record not in scope: listed "Nationality not in scope", not counted.
- Unknown (never 0): no nationality on the record, nationalities in scope not set, no joining date, no basic
  salary, or a rate not set. Totals then say "known values only".
- Rows need `manage-pension-preview` plus the employee rights (any or own), as S5.

**Sources.** Odoo 19 has no Qatar payroll localization and Zoho Payroll refused access earlier (see S5), so
there is no competitor example for this rule. The preview copies no rate: every number is a setting.

**Tests.** `tests/Smoke/EmployeeNationalityTest.php` 3/3 (optional, saved, capitals, cleared, invalid codes
refused, audit, no backfill, not from the address country, no edit without the right, other company cannot
change). `tests/Smoke/PensionPreviewTest.php` 5/5 (off by default; contributions and per-employee rounding
3,333.33 x 7% = 233.33, x 14% = 466.67; scope; Unknown cases; not in service; settings validation and audit;
screen/print/Excel parity; company isolation; permissions including Excel without the right; nothing posted,
payroll and employees unchanged).

**Browser, company 5928** (data set directly for the check, because the demo employees miss required shift,
emergency and bank fields, so the Edit form cannot save them; saving is covered by the tests): Amal QA, Sara LK;
rates 7 / 14, scope QA. As of 2026-12-23: Amal 4,500 -> 315 + 630 = 945; Sara not in scope; Ravi "Left on
2026-12-06". As of 2026-12-01: Ravi Unknown (no nationality, no salary), totals "known values only" 315 / 630 /
945. Screen, print and Excel agree. Edit form picker, Clear button and Show page "Qatar" checked. Page,
report and employee field shown in Arabic. All test data, settings and audit rows removed; language back to
English.

**Not done.** The Data Gaps report does not yet list "Nationality missing" (section 7 proposed it).

**For Shakir / accounts to validate (Q7):**
1. Which nationalities are in scope (Qatari only, or also GCC nationals) and whether any contract types,
   ages or service lengths are excluded.
2. Employee and employer rates.
3. Salary basis: basic only or with allowances (housing, social); any salary cap or minimum.
4. Joiners and leavers in the month: full month or pro-rata.
5. Accounts for the employer cost and the payable to the pension authority; when to post; who approves.
6. How payment is made and reconciled (with payroll, or WPS, or separately).

### Stage S7: payroll-to-bank (WPS) reconciliation (read-only preview) - built 2026-12-23

Status: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal validation
before live activation. No WPS (SIF) file, no payroll change, no payment; switch `wps_preview_enabled` off.

**What it reads.** When a salary is paid (`PayrollController::paySalary`), the ERP marks the payroll line paid,
writes a bank transaction with reference `PAYROLL-<line id>` and posts a salary journal (`reference_type`
`payroll`). The preview compares those, for payrolls with a pay date in the period:
- Line: Matched when paid, exactly one bank record for its net pay, and a posted journal. Otherwise: not paid
  yet; marked paid with no bank record; more than one bank record; bank record differs; no posted journal;
  bank record but line not paid. A missing bank record is blank, not 0.
- Payroll header: total net pay against its lines; marked paid with no lines; no bank account chosen.
  Cancelled payrolls are listed, not counted.
- Employees in service in the period (joined by the end, not left before the start) with no payroll line.
- QID and bank details (bank name, account holder, account number, bank code): only "On file" / "Missing:
  <fields>". The numbers are not selected by the query, so they cannot reach the screen, print or Excel.

Page Reports > WPS (`manage-wps-preview`, migration `2026_12_23_000012_add_wps_preview_permission`): switch
only (audited "WPS preview"), period, link to the report. Finance report "Payroll to Bank (WPS) Reconciliation
(Provisional)" (`wps-reconciliation`, cash section, period filter). Rows need `manage-wps-preview`,
`manage-payrolls` and the employee rights; with "own employees" only those lines are listed and payroll totals
are hidden, because they include everyone's pay.

**Sources.** Odoo 19 has no Qatar payroll localization (see S5); Zoho Payroll refused access. No WPS file
format is copied; the Qatar WPS SIF format is for the bank question (Q8).

**Tests.** `tests/Smoke/WpsReconciliationTest.php` 5/5: off by default; matched, differs (800 vs 750), paid
with no bank record or journal, not paid, no payroll line, joins after the period; header 2,700 vs lines
2,600, paid with no lines, cancelled not counted, out-of-period not listed; totals (lines 2,600, bank 1,750,
paid lines less bank 550); QID, account number and bank code absent from JSON, print and Excel;
screen/print/Excel parity; company isolation; no WPS right, no payroll right, own employees (totals hidden),
all employees; switch audit; payrolls, lines, bank records and journals unchanged.

**Browser, company 5928** (one temporary paid line for Amal, net 4,500, with a 4,400 bank record, plus a dummy
QID and account number): real payroll "October 2026 salaries" flagged (total 8,900, marked paid, no lines,
no bank account); Amal "Bank payment differs from net pay; No posted salary journal" 4,500 / 4,400 / 100;
Ravi and Sara "No payroll line", QID and bank details missing. Screen, print and Excel agree; the dummy QID
and account number appear in none. Page and report in Arabic. All temporary data, setting and audit rows
removed; employee record and payrolls unchanged; language back to English.

**Data found.** No company has payroll lines or payroll bank records. Company 5928 payroll 21 is marked paid
with net 8,900 and no lines or bank account (demo or imported data).

**For Shakir / accounts to validate (Q8):**
1. Bank and file format (Qatar WPS SIF version, employer ID, bank routing codes) and who uploads it.
2. Whether the ERP should make the file, or only reconcile.
3. Which fields are required per employee (QID, IBAN or account number, bank code) and their formats.
4. Matching rule: per line, or one bulk bank payment per payroll; tolerance for differences.
5. What to do with payroll 21 (marked paid, no lines).

### S6 gaps closed (2026-12-23)
- Nationality saved through Employee Edit in the local browser on a complete disposable employee (company 5928): Sri Lanka saved as `LK` with one audit row (old empty, new LK); Clear saved it back to empty with a second audit row. The employee and its audit rows were deleted afterwards.
- Data Gaps (pending rules) now lists "Nationality" as missing data for question 7. The value itself is never shown. Its note says nationality is entered by hand and never taken from the address, passport or QID. Test `test_nationality_missing_is_listed_in_every_output_and_never_shows_the_value` covers screen, print, Excel and company isolation; the existing permission tests still apply.

### Stage S8: customer credit limits (read-only preview) - built 2026-12-23
Status: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal validation before live activation. Switch `credit_limit_preview_enabled` is off by default. Nothing warns, blocks a sale, changes an invoice or posts a journal.

- Field: Account migration `2026_12_23_000001_add_credit_limit_to_customers_table` adds `customers.credit_limit` decimal(15,2), nullable, in the company base currency. No backfill. Empty means "not set"; 0 is stored as 0 and shown as "Limit is 0: what 0 means is still to be agreed". Rollback drops the column (limits typed in are lost).
- Permissions: DoubleEntry migration `2026_12_23_000013` adds `manage-credit-limit-preview` (page, switch, report) and `edit-customer-credit-limits` (change a limit), both given to the company role. A limit can be changed only with both, only while the switch is on, only for a customer of the same company (else 404) and only for customers the user may see (any/own). Every change is written to the customer's audit trail (old and new value); a save with the same value writes nothing. The customer forms are unchanged; limits are set on DoubleEntry > Credit Limits only.
- Vendor `credit_limit` leftover: not changed.
- Report "Customers over Credit Limit (Provisional)" (receivables): exposure in base currency from today's balances = open sales invoices (posted, partial, overdue) - approved credit notes not yet applied - the unallocated part of cleared customer payments. Each source document is listed under its customer with a link, its balance in its own currency and the saved rate. A foreign-currency document whose saved rate is missing, 0 or 1 shows Unknown, and so does its customer's exposure (with the known part shown); totals are then labelled "known values only". Groups: over the limit, Unknown (no limit set or exposure uncertain), within the limit.
- Tests: `tests/Smoke/CreditLimitPreviewTest.php` 6 tests: exposure with partial payment, credit note, unallocated payment and a fully allocated imported payment; drafts, cancelled and paid documents ignored; null and 0 limits; USD with rate and EUR at rate 1 (Unknown); rounding (33.33 x 3.6411 = 121.36); screen/print/Excel parity; edit permission, switch, validation (negative refused), audit; own scope; other company 404; vendors unchanged; switch audit.
- Defect found and fixed during the browser check: allocations from the Zoho import have no `created_by`, so the first version treated fully allocated payments as unallocated and Brill exposures went negative (Gulf Food -15,271.64 instead of 22,710.00). Allocations are now matched through their payment's company. The new test fails with the old filter and passes with the fix.
- Browser check on Brill (switch on, then removed): limits 20,000 (Gulf Food), 0 (Al Koot), 10,000.50 (Pierre Herme) saved through the page with one audit row each; -5 refused with "The Credit Limit field must be at least 0."; Clear set Gulf Food back to empty with an audit row. Report: 3 customers over the limit, 21,709.50 over in total (17,500.00 + 2,710.00 + 1,499.50), total exposure 128,645.90 (open invoices 131,145.90 less the 2,500.00 credit note CN-2026-12-001). Screen, print and Excel matched; page, report and print in Arabic. All limits, the setting and the audit rows were removed afterwards.
- Known display points, not changed: the shared Excel export writes summary money as plain numbers (21709.5) and turns short text amounts such as "160.00" into numbers (160); the values match. The existing Arabic text for "Clear" is "واضح" (wrong sense); the two new Clear buttons (credit limit, nationality) use their own key "Clear value" = "مسح"; the shared key is unchanged.
- To validate (Q12): warn or block, and on which document (quotation, order, invoice); what a limit of 0 means; whether exposure includes drafts, sales orders, quotations or delivery notes; the currency of the limit; who may set and approve limits; any tolerance; how often limits are reviewed; whether overdue age should also count.

### Stage S9: loan register and CWIP (preview only) - built 2026-12-23
Status: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal validation before live activation. Two switches, `loan_register_enabled` and `cwip_enabled`, both off by default. There is no posting or capitalisation code: nothing is posted, no balance changes, no fixed asset is created and existing assets and depreciation do not change.

- Migration: DoubleEntry `2026_12_23_000014_create_loans_and_cwip_tables` creates `finance_loans`, `finance_loan_payments`, `cwip_projects` and `cwip_costs` and adds the permissions `manage-loan-register` and `manage-cwip` (company role). Rollback drops the four tables and both permissions; any loans or projects typed in are lost. Nothing else is changed by the migration.
- Loans (Accounting > Loans): lender, reference, principal, annual rate (empty = Unknown, not 0), drawdown date, first instalment date, number of instalments, monthly or quarterly, annuity or equal principal, liability / interest expense / bank accounts (category checked), optional drawdown journal number (must be a journal of the same company). Numbers LN-YYYY-###. Repayments are recorded against a loan with an optional journal number (one repayment per journal); recording posts nothing.
- Provisional schedule rules: rate per period = annual rate / 12 or / 4; each instalment charges one full period of interest on the opening balance, rounded to the cent; annuity = equal instalments with the last one taking the rounding; equal principal = principal split into whole cents (extra cents on the first instalments) plus interest; rate 0 = equal principal with no interest; rate empty = annuity amounts Unknown, equal-principal interest Unknown. Repayments are applied to instalments oldest first (paid / part paid / overdue / not due). Current portion = scheduled principal due in the 12 months after the date.
- Proposed journals (preview only): drawdown Dr bank / Cr loan liability; instalment Dr loan liability (principal), Dr interest expense (interest), Cr bank.
- Loan flags: cancelled, rate missing, account missing, no drawdown journal, broken first period (first instalment not one period after drawdown), overpaid, payment before the first instalment, instalments due and not fully paid, payment date in a closed month.
- CWIP (Reports > Capital Work in Progress): project with CWIP account, fixed asset account, company asset category and expected completion date; status under construction or ready (cancel with a reason). Cost lines are linked from posted bill lines or posted journal lines of the same company only; a line can belong to one project only; drafts, cancelled bills and reversed journals are refused. Numbers CW-YYYY-###.
- CWIP flags: missing or invalid accounts, the same account twice, no asset category, no cost lines; per line: no longer posted, cancelled or reversed, amount changed since it was linked, posted to an account other than the CWIP account (needs a reclassification first), not a cost (credit). The cost total counts only usable lines. Capitalisation preview: Dr fixed asset account / Cr CWIP account for the counted cost. The Capitalise button is shown disabled.
- Reports: "Loan Register and Repayment Schedule (Provisional)" (cash, as-of date) and "Capital Work in Progress (Provisional)" (assets and inventory), each with source document links.
- Tests: `tests/Smoke/LoanCwipPreviewTest.php` 6 tests (175 assertions): off by default; annuity 10,000 at 6% x 12 = 860.66 with interest 50.00 in the first month and the last instalment taking the rounding; equal principal 1,000 / 3 = 333.34 + 333.33 + 333.33; Unknown rate; partial repayments, flags and journal preview; CWIP links, refusals, flags, and assets and depreciation untouched; screen/print/Excel parity; company isolation and permissions. AuditCompanySeparationTest covers the new records automatically.
- Browser check on Brill (switches on, then removed): loan LN-2026-001, 10,000 at 6%, drawdown 2026-11-01, 12 monthly annuity instalments, drawdown journal JE-2026-187. As of 2027-01-15: instalment 1 paid (860.66), instalment 2 part paid (300.00), scheduled balance 8,374.63, total interest 327.96, last instalment 860.70, flag "1 instalment(s) due by 2027-01-15 are not fully paid". CWIP project CW-2026-001 (CWIP 1350, asset 1600): journal line JE-2026-187 (20.00, posted to 1600) and bill line PI-2026-12-002 (10.00, posted to 1200) linked, both flagged for reclassification; preview Dr 1600 30.00 / Cr 1350 30.00; the cancelled bill PI-2026-12-003 was refused. Screen, print and Excel matched for both reports; pages and prints fully in Arabic. Audit trail had one row per action (8 rows). Assets stayed 82, depreciations 81, no new journal. All rows, settings and audit rows were removed.
- Fixed during the check: a zero or Unknown debit line in the journal preview showed as "Cr" (CWIP preview with no cost, loan interest Unknown); the pages now pick Cr only when the credit is above 0. The refusal for a cancelled bill line said "is paid"; it now says "is paid (cancelled)".
- Known gaps, not changed: repayment and cost-line audit rows have no document number; the "While it is off..." help text also shows when the switch is on (same as S1); the shared Excel export writes summary money as plain numbers.
- To validate (loans): interest method (nominal rate per period or effective rate, day count such as actual/365), broken first periods, annuity or equal principal, rounding, current / non-current split and whether to post a reclassification, fees and the effective interest method (IFRS 9), the order repayments are applied (interest first or oldest instalment), loan, interest and bank accounts, foreign-currency loans, who approves posting, closed months.
- To validate (CWIP): which costs qualify (including borrowing costs under IAS 23), CWIP and asset accounts, how costs posted to other accounts are reclassified, the capitalisation trigger and date, creating the fixed asset record and when depreciation starts, partial capitalisation, impairment of stalled projects, who approves.

### S9 follow-up (2026-12-23)
- Proposed-journal labels: every preview journal line (loan drawdown and instalments, CWIP capitalisation) now carries an explicit side (`debit` / `credit`) from the server, and the pages show Dr or Cr from that side. Rechecked in the browser: an empty CWIP project shows "Dr 1600 0.00 / Cr 1350 0.00" (before: both lines were labelled the same); a loan drawdown shows "Dr 1010 1,000.00 / Cr 2300 1,000.00". Tests assert the sides.
- CWIP capitalisation preview "not ready to post": the preview shows a "Not ready to post" box with the reasons while the project is cancelled, has a missing or invalid account, has no counted cost, has cost lines changed since they were linked, or has counted lines posted outside the CWIP account. The report's project status says "capitalisation preview not ready to post" with the reasons, "Of which ready to capitalise" now counts only projects with status ready AND a complete preview, and a new summary line counts projects not ready to post. Posting is still not built. Test: `test_capitalisation_preview_is_not_ready_to_post_while_costs_are_outside_the_cwip_account`.
- "While it is off..." help text: shown only while the switch is off on the six pages that showed it always (Loans, CWIP, Expected Credit Loss, FX Revaluation, Gratuity, IFRS Mapping). Browser check: off -> shown, on -> hidden on all six. This is page text only; there is no PHP test for it.

### Stage S10: group reporting across selected companies (read-only) - built 2026-12-23
Status: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal validation before live activation. Switch `group_reporting_enabled` is off by default. No elimination or consolidation journal exists; no company's books change.

- Access: the ERP has no multi-company membership (each user belongs to one company; only the superadmin can impersonate). So a company's figures can be read only after that company grants access: on its Group Reporting page it enters the log-in email and the exact company name of the other company ("Share our figures"; see the S10 release safeguards below). Grants are rows of `group_reporting_grants` (created_by = the sharing company, grantee_company_id = the company that may read). Revoking keeps the row with `revoked_at` and removes the company from the other report at once. Granting needs the switch on; revoking is allowed while off.
- Selection: the reading company explicitly selects companies on its page (its own company and companies with an active grant only; anything else is refused). The selection is the company setting `group_reporting_companies`. At report time every selected company is checked again: a company whose grant was revoked, or a selection forced into the setting without a grant, is not read and is listed as "no longer shares its figures" (count in the summary), never as zero.
- Permission `manage-group-reporting` (company role): page, switch, selection, grants and the report rows. Without it the page is 403 and the report has no rows.
- Report "Group Report by Company (Provisional)" (statements, period filter): balance sheet accounts as of the end date and income/expense movements for the period, one column per company plus "Combined (home currency, same-currency companies only)". Provisional rules: the group chart is the reading company's chart; another company's account is matched by the same account code AND category. Accounts with figures that do not match are listed under "Not mapped" in their company's column only, not in the combined column; the combined total row then says "combined column: mapped accounts only". A blank cell means the company has no account with that code (not 0). A company with another base currency (or none set) is shown in its own currency (plain numbers, no currency sign) and is not added to the combined column; a row says so. Each figure is rounded to the cent before it is added, so the combined figure is the sum of the figures shown. Per-company check row: balance sheet accounts plus profit and loss to date (0 when the trial balance balances). Drill-down works for the reading company's own column only.
- Migration: DoubleEntry `2026_12_23_000015_create_group_reporting_grants_table` creates `group_reporting_grants` and the permission. Rollback drops the table and the permission (grants are lost; the two settings stay and are ignored).
- Audit: switch and selection changes are setting summaries ("Group reporting", "Group reporting companies"); grants are master records `group_reporting_grant` (created, changed on revoke) in the sharing company's audit trail. Small gap: grant audit rows have no document number.
- Tests: `tests/Smoke/GroupReportingTest.php` 6 tests (180+ assertions): off by default and changes refused while off; selection refused without a grant, duplicate/self/unknown grants refused, revoke by the other company only (404 for the reader), revoked company dropped and reported, nothing posted, audit rows; company figures, combined = sum of shown figures, not-mapped account in its company only, rounding (0.10 / 0.20); USD company shown with type number and not added; screen/print/Excel parity; a company without a grant cannot read the figures even when the setting is forced, staff without the permission get 403 and no rows. AuditCompanySeparationTest covers the grant route automatically.
- Browser check (Brill 664 reading; Aadhil 4 QAR and NABCO 148 USD granting; all removed afterwards): page lists Brill, Aadhil, NABCO (flagged "USD - not added to the combined column"). 2026 report: columns Brill (QAR), Aadhil (QAR), NABCO (USD), Combined; e.g. 1100 Accounts Receivable 128,645.90 + 4,449.03 = 133,094.93; profit row 19,097.45 + (-2,172.03) = 16,925.42; each company's balance check 0.00; summary 3 included, 2 combined, 1 other currency, 0 not mapped. Screen, print and Excel matched (Excel compared cell by cell: 68 rows, 0 differences). A temporary unmatched account 1987 in Aadhil with 12.34 showed under "Not mapped" in Aadhil's column only, with the combined check showing the -12.34 gap labelled "mapped accounts only". NABCO revoked: it disappeared from the report and the page, with "Company #148 ... no longer shares its figures" and the count 1. Page, report and CWIP page in Arabic (only account names and the shared "Generated on" stay English). Found and fixed during the check: the USD column showed the QAR sign; other-currency columns now use plain numbers.
- To validate (group accounting): which companies form the group and who may grant and read; the group chart and how each company's accounts map to it (same code, explicit mapping, or the S1 IFRS lines); translation of other currencies (closing rate for the balance sheet, average rate for profit and loss, where the translation difference goes); intercompany eliminations (balances, sales and purchases, unrealised profit in stock, dividends) and how intercompany items are identified; ownership percentages, non-controlling interests and investments in subsidiaries; aligned accounting policies and period ends; whether consolidation journals are ever posted, and in which entity; who approves.

### S10 release safeguards (2026-12-23)

- Partial label: the combined column is called "Partial combined total (currency) - see the companies and accounts left out" whenever a selected company is not added (other or missing currency), is not read (grant revoked or never given), or any account is not mapped. Otherwise it is "Combined total (currency)". A block at the top of the report, before the balance sheet, lists each company not added, each company not read, and each company's unmapped accounts with their net amount ("Partial combined total: read this first"). The summary says "Combined total: Partial/Complete", shows the net unmapped amount, and the profit line is "Partial combined profit (-) or loss (+)" when partial. The first note starts "PARTIAL COMBINED TOTAL: ..." when partial. Every version carries the note "This is not a consolidated statement ...". Screen, print and Excel show the same; nothing is converted or eliminated.
- Sharing ("Share our figures") security review and changes: granting and revoking now need both `manage-group-reporting` and a new permission `share-group-reporting-figures` (company role only, so normally the owner; staff with only the group-reporting right get 403 and the form is hidden). The recipient is found only by the exact log-in email AND the exact company name (case ignored), must be another active company (not a client, not disabled, not itself). Every miss gives the same message "No other active company matches this email and company name.", so the form cannot be used to find which emails exist. The grant route is limited to 10 tries a minute. A revoke works only on the company's own grants (404 otherwise) and is allowed while the switch is off. After a revoke, the company is dropped from the screen, print, Excel and drill-down at once (checked by test, including a drill-down with the other company's account ids, which returns no rows).
- Migration: `2026_12_23_000015` now also creates `share-group-reporting-figures` (already run locally). Rollback removes both permissions.
- Tests: `GroupReportingTest` now 9 tests, all passing: partial vs complete labels and "never called consolidated" in print and Excel; sharing refused without the share right, for an unknown email, a wrong company name, the own company, a client and a disabled company, all with the same message; case-insensitive match accepted; throttle returns 429; revoke removes the company from all outputs and drill-down.
- Browser check (Brill reading Aadhil and NABCO, all removed afterwards): print shows the "read this first" block with NABCO not added, the column "Partial combined total (QAR) - see the companies and accounts left out", the PARTIAL note and the "not a consolidated statement" note; Excel compared cell by cell (68 rows, 0 differences, "Combined total = Partial"); the share form refused an unknown company with the generic message; print in Arabic with no English left in these labels.
- Type check of package pages: the repo `tsconfig.json` covers `resources/js` only, so `npx tsc` never checked any package page. Separate configs (scratchpad, not committed) that extend the repo config were run for DoubleEntry, Account, Hrm, PurchaseOrder and ProductService. Results: DoubleEntry 40 errors, Account 67, ProductService 51, PurchaseOrder 5, Hrm 3. None is in a page built for Part C or Step 5. All checked ones exist at HEAD: the duplicate global `route` declaration in each package `company-menu.ts`, `Employees/types.ts` line 169 `user.name: string;` (Hrm, at HEAD), `DebitNotes/Create.tsx` `usePage<CreateProps>` (Account, at HEAD), and older report pages. Not type-checked at all: the other packages. Suggestion (not done): add a `tsconfig.packages.json` to the repo once these old errors are fixed.

### Stage S11: month-end close checklist - built 2026-12-23
Status: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal validation before live activation. Switch `close_checklist_enabled` is off by default.

- Page Reports > Close Checklist (`double-entry.close-checklist.index`): switch; tasks (name, description, owner, due days after month end, order, active); for a chosen month each task with its status (Done, Not applicable this month, Not done, Overdue), who finished it and when, the evidence note and optional link, and flags.
- Owners: an active user of the same company (the company or its staff; not clients or vendors). An owner from another company or a client is refused. A task without owner is flagged "No owner set."; an owner no longer active is flagged.
- Finishing a task (provisional rule): the owner with `complete-close-checklist`, or a user with `manage-close-checklist`. Evidence note required (5+ characters); link optional, http/https only. Once per task and month (locked, so a double click saves once). Not for a month that has not started. Switched-off tasks cannot be finished. "Mark as not done" needs a reason and keeps the earlier record (undone_at, undone_by, reason), so the history stays.
- Tasks are never deleted, only switched off; a switched-off task still shows in months where it was finished. Provisional: a task counts from the month before the month it was made in, so old months are not filled with "Not done".
- Never closes or reopens a month: no code in the checklist touches `accounting_period_locks`. Tested: the lock is the same before and after finishing and undoing.
- Accounting Periods close dialog: when the switch is on, it lists the open checklist tasks of the months to be closed in an amber box "Close checklist tasks not done ... This is a reminder only. The checklist does not stop the closing." They are not added to the existing "Not finished yet" list, so the closing asks for no extra confirmation. A blocking rule is not built (decision Q13).
- Closed and reopened months: finishing a task in a closed month is allowed (it changes no figures) and is flagged "Finished after the month was closed." If the month (or an earlier one) is reopened after a task was finished, it is flagged "The month was reopened after this was finished: check it again." (read from the existing period audit records).
- Report "Month-End Close Checklist (Provisional)" (Controls and Audit, as-of filter, month of the as-of date): task, owner, due date, status, finished by/at, evidence, flags; summary month, month closed, tasks, done, not applicable, not done, overdue, tasks that need a look. Rows need `view-close-checklist`; without it the report has no rows and says why.
- Permissions (company role): `view-close-checklist`, `manage-close-checklist`, `complete-close-checklist`.
- Migration: DoubleEntry `2026_12_23_000016_create_close_checklist_tables` (tables `close_checklist_tasks`, `close_checklist_items`, 3 permissions), run locally. Rollback drops both tables and the permissions; the setting stays and is ignored.
- Audit: tasks (`close_checklist_task`: created, changed) and records (`close_checklist_item`: completed, undone) are master records in the company's audit trail; the switch is a setting summary "Close checklist".
- Tests: `tests/Smoke/CloseChecklistTest.php` 6 tests, 143 assertions: off by default; owners of the same company only; evidence and link checks; once per month; no future month; undo keeps history; switched-off task cannot be finished; audit actions; lock unchanged by the checklist; close dialog lists the task and the closing still succeeds; flags after close and after reopen; overdue, no owner, switched-off and old-month states; another company gets 404 and sees nothing; view-only staff 403 on changes; complete right only for own tasks; report rows need the right; screen/print/Excel parity. Related groups (AuditCompanySeparation, PeriodClosing, GroupReporting) pass.
- Browser check (Brill, all removed afterwards): switched on, two tasks for November 2026 (owner Bearsurfing; due 5 and 0 days). Saving without evidence showed the error; with evidence and link: Done, finished by Brill Creations; the other task Overdue. The Accounting Periods close dialog for November listed "2026-11: VAT review QA (Bearsurfing) - Overdue" with the reminder text and the normal "Close Anyway" button; cancelled, no month closed (Brill lock still empty, no journal). Report screen and print matched; Excel compared cell by cell (2 rows, 0 differences, all summary lines and the note present). Page, report and close dialog in Arabic.
- To validate (Q13): the monthly task list and owners; due days; who may finish a task (owner only, or also a manager); whether "not applicable" needs approval; whether evidence must be a file; whether open tasks should ever stop a closing, and who may override; whether a reopen should clear finished tasks.

### Stage S12: cash-flow forecast and scheduled report emails - built 2026-12-23
Status: Built locally with PROVISIONAL configurable policy. Requires external accounting/legal validation before live activation. Switches `cash_forecast_enabled` and `report_schedules_enabled` are off by default. Email delivery is NOT built.

- Cash-flow forecast, report "Cash-Flow Forecast (Provisional)" (Cash and Bank, as-of filter). Read-only: no document, journal or balance changes (tested).
  - Sources: open balances (`balance_amount`) of sales invoices and bills that are not draft and dated on or before the as-of date; unapplied credit notes and debit notes. A cancelled invoice (cancel history record) is left out even if a balance remains; normally cancelling already sets its balance to 0.
  - Buckets by due date from the as-of date: overdue, next 7 days, 8-30, 31-60, 61-90, after 90 days; then "No due date" and "Company-currency value unknown" apart. Each document is a line with a link, customer or vendor, due date, days, open amount in its own currency and rate, expected in/out and net in company currency, and flags.
  - Partial payments: the open balance is used. A document whose total minus payments (and applied debit notes) does not give its balance is flagged.
  - Currencies: a foreign-currency item is converted at the rate saved on it; at rate 1 or no rate it is Unknown, listed apart and never added.
  - Missing due dates: sales_invoices.due_date and purchase_invoices.due_date are NOT NULL, so only unapplied credit and debit notes are undated today. The code still handles an empty or zero date.
  - Summary: dated receipts and payments not yet due, their net ("not a cash balance"), overdue receivables and payables, the undated net, and the count of unknown-value items. Notes say it is not a cash balance or a guarantee and list what is not included (bank balances, drafts, unbilled costs, payroll, taxes, loans, orders).
  - Brill as of 2026-12-23: dated in 1,500.00, out 45.00; overdue receivables 129,645.90 (all open receivables 131,145.90 = the Invoice Aging total), overdue payables 500.00; undated net -2,485.00 (CN 2,500 less 3 debit notes of 5); 2 unknown items (the two USD bills at rate 1).
- Scheduled report emails (page Reports > Cash Forecast and Report Emails): a schedule has a name, a finance report, a period (previous month, month to date, previous week, year to date, as of the run date), a frequency (daily, weekly with weekday, monthly with day 1-28) and recipients.
  - Recipients are users of the same company only (the company and its staff, active; not clients or vendors). Free email addresses are not possible.
  - Nothing is sent: there is no mail, queue, notification or scheduler code. `ReportSchedules::DELIVERY_BUILT` is false and is not a setting. The page shows only the date it "would next be due (not scheduled)".
  - Check at delivery time: `ReportSchedules::deliverable()` reads every recipient again (still exists, still in the company, not a client or vendor, not disabled and able to log in, still has `manage-double-entry-reports`, report still exists, schedule and switch on). A future sender must use it. A revoke after saving takes effect at once (tested: right removed, user disabled, user moved to another company).
  - "Preview what would be sent" builds the report as each recipient (so report-specific rights apply, e.g. no close-checklist rows without that right) and shows subject, file name, row count and summary, or the reasons the recipient would not get it. The signed-in user is restored afterwards. Security fix (2026-12-23, after an automated review): the figures (rows, summary, note) are shown only when the viewer has the finance-report right and is that recipient or the company owner. Otherwise the preview shows only whether the person would receive it, the subject and the file name, with "Figures are shown only for your own copy." Before the fix, a user with only `manage-report-schedules` could see report figures built with another user's rights. Test `test_preview_shows_figures_only_to_an_entitled_viewer` fails without the fix and passes with it.
- Permissions (company role): `manage-cash-forecast` (forecast switch), `manage-report-schedules` (schedules, preview). The forecast report itself needs the normal finance-report right.
- Migration: DoubleEntry `2026_12_23_000017_create_report_schedules_table` (table and 2 permissions), run locally. Rollback drops the table and the permissions; the two settings stay and are ignored.
- Audit: schedules are master records `report_schedule` (created, changed, recipients included); the two switches are setting summaries. Preview is not audited (it changes nothing).
- Tests: `CashFlowForecastTest` 4 tests and `ReportSchedulesTest` 7 tests: buckets, partial payment, overdue, credit note, USD at 3.64 and at rate 1, mismatch flag, drafts, cancelled, later and paid documents left out, source data unchanged, nothing posted, parity, isolation, permissions; schedules off by default, nothing sent or queued (Mail, Queue and Notification fakes), recipients refused from another company or clients, audit, checks at delivery time, preview as the recipient, period filters and next due date, isolation (404) and permissions. Found during regression: the audited column `report_key` matched the secret-name check in `AuditReportQueryTest`; renamed to `report` (migration rolled back and rerun locally). Found during testing: invoices have no "cancelled" status (cancellation is a history record plus a settling note), so the forecast checks the history.
- Browser check (Brill, all removed afterwards): both switches on; schedule "Weekly cash forecast QA" for Bearsurfing and Brill Creations; preview showed both would receive it (44 rows, run date 2026-12-28) with nothing sent; with Bearsurfing disabled for a moment the preview showed "would NOT receive it: The user is disabled or cannot log in." and "Allowed now: 1". Forecast Excel compared with the screen cell by cell: 45 rows, 0 differences, notes present. Print and page in Arabic. Jobs and failed_jobs unchanged (6 and 8), no journal, no invoice changed. Small gap: a recipient who is no longer active shows as "#id" in the schedule list (the name shows in the preview).
- To validate: forecast horizon (13 weeks or 12 months) and buckets; whether to start from the bank balance; whether to add recurring items (payroll, rent, loans, taxes) and orders; expected payment delay per customer instead of the due date; treatment of overdue items; rates for foreign currency. For emails: which reports, who may receive them (internal users only, or outside addresses), formats (Excel only now; PDF?), and the live delivery set-up (queue worker, mail settings, failure alerts) before any sending is built.

### Release blockers (2026-12-23)

The branch is not release-ready for these features while any of these is open:
1. Part C inventory valuation mismatch (QAR 50.00, see above): costing method not decided.
2. S1 IFRS mapping: statement line list and account mapping not approved (Q9).
3. S2 schedules: policy and accounts not approved (Q10); posting not built.
4. S3 FX revaluation: policy, accounts and rates not approved (Q10); posting not built; Brill USD bills at rate 1 not corrected.
5. S4 expected credit loss: rates and method not approved (Q11); no journal built.
6. S5 gratuity: Qatar rule, salary basis, scope and accounts not validated (Q6); no journal, payable or payroll link built.
7. S6 pension: scope, rates, salary basis and accounts not validated (Q7); no journal, payable or payroll link built.
8. S7 WPS: bank file format, required fields and matching rule not validated (Q8); no file built.
9. S8 credit limits: exposure rule, meaning of 0 and warn/block policy not validated (Q12); nothing warns or blocks.
10. S9 loans and CWIP: schedule method, accounts and capitalisation rule not validated (Q10); no posting or capitalisation built.
11. S10 group reporting: group membership, mapping, currency translation and elimination rules not validated (Q10); no elimination or consolidation built.
12. S11 close checklist: task list, owners, who may finish a task and whether open tasks should stop a closing not validated (Q13); no blocking built.
13. S12 cash-flow forecast and report emails: forecast method not validated; email delivery not built and needs a verified live queue worker and mail set-up first.
14. Every Part C and Step 5 switch stays off for live until its validation is done.

### Remaining stages (proposed order, 2026-12-22)

Every stage has its own company switch, off by default. Each has focused smoke tests, a browser check,
screen/PDF/Excel parity where it has a report, and company isolation, audit and closed-month checks. Both
statuses apply until validated.

**Part C (left to do)**:
1. **C4 stock counts** (built 2026-12-22, see above): a count sheet (draft, review, approved) per warehouse. The variance is valued by a
   configurable method. A missing cost blocks approval; it is never valued as zero. Approval posts gain
   and loss journals to configurable accounts. Past adjustments are not changed (Q4, Q5).
2. **C5 stock / GRNI / GL reconciliation** (built 2026-12-22, see above): one read-only report comparing the stock value, the GRNI
   subledger and their GL accounts, with drill-down. It also adds the missing `stock_movements` rows for
   receipts.

**Step 5 (Shakir's list)**:
3. **S1 IFRS mapping** (built 2026-12-22, see above): a mapping table (account to statement line), editable, with a list of unmapped
   accounts. Statements are built from the mapping as a preview next to the current layout. No posting
   (Q9).
4. **S2 accruals and prepayments / deferred revenue** (built 2026-12-23 as preview only, see above): a schedule per bill or invoice line, with a
   monthly journal preview. Posting stays off until the method and accounts are validated (Q10).
5. **S3 FX revaluation** (built 2026-12-23 as preview only, see above): month-end preview of the open foreign-currency balances at a rate entered by
   the user, with a reversing-journal preview. Posting stays off (Q10). This needs the Brill USD bills at
   rate 1 to be resolved first.
6. **S4 expected credit loss** (built 2026-12-23 as preview only, see above): a provision matrix on AR aging, with a loss rate per bucket that is a
   setting (empty by default). A provision journal preview only (Q11).
7. **S5 gratuity foundation** (built 2026-12-23 as preview only, see above): employee service data and a preview per employee using a formula that is
   a setting, with no default rule. No payable amount, no journal (Q6).
8. **S6 pension foundation** (built 2026-12-23 as preview only, see above): nationality field added as
   data only, with the user's OK; preview with rates as settings (Q7).
9. **S7 WPS** (built 2026-12-23 as read-only preview, see above): a payroll-to-bank reconciliation report from the data that exists. File export disabled
   until the bank format is given (Q8).
10. **S8 credit limit** (built 2026-12-23 as read-only preview, see above). Warn or block only
    after Q12.
11. **S9 loans and CWIP** (built 2026-12-23 as preview only, see above): a loan register with a schedule preview; an asset status "under construction"
    with no depreciation. Posting off (Q10).
12. **S10 consolidation / intercompany** (built 2026-12-23 as read-only preview, see above): a group report across the companies of one owner. No
    eliminations until the rules are given (Q10).
13. **S11 close checklist** (built 2026-12-23 as preview, see above; no blocking): monthly tasks with owner and status, linked to the period lock. The task
    list is editable and empty by default (Q13).
14. **S12 cash flow forecast and scheduled report emails** (built 2026-12-23 as preview; no email is sent): a forecast from the due dates of open
    documents. Scheduled emails need a live queue worker, and live has none.

## 9. Shakir list: completion status after Part C and S1-S12 (2026-12-23)

All on `shakir-finance-phase1`, local only, not committed or deployed.

Legend:
- **Built**: works now (made in steps 1-4 or earlier), no new switch.
- **Working, provisional, off**: a real workflow that changes data (and for C2 and C4 posts journals) when its switch is on. Every switch is off; needs validation before live.
- **Preview, provisional, off**: read-only or data-only preview; posts nothing, pays nothing, sends nothing.
- **Partial / Not built**: as described.

| # | Shakir item | Status | What exists | What is not there |
|---|---|---|---|---|
| 1.1 | Trial balance by period, entity, cost centre | Partial | TB by period; Cost Centre Movements | TB filtered by cost centre (does not balance by design) |
| 1.2 | Income statement month, YTD, prior year | Built | Income Statement (Comparative) | |
| 1.3 | Balance sheet current vs prior | Partial | Balance sheet | Prior column not verified |
| 1.4 | Cash flow statement (indirect) | Built | | |
| 1.5 | Statement of changes in equity | Built | | |
| 1.6 | GL detail with drill-down | Built | | |
| 1.7 | Journal listing with approval status | Partial | Listing | No journal approval exists |
| 1.8 | Consolidated statements | Preview, provisional, off (S10) | Side-by-side group report with "Partial combined total" | Not consolidated: no currency translation, eliminations or ownership |
| 1.9 | Intercompany balances | Not built | S10 shows each company's figures | No way to identify intercompany items |
| 1.10 | Segment / cost-centre P&L | Built | P&L by Cost Centre | |
| 2.1-2.5 | AP aging, supplier ledger, AP subledger to GL, payment run, payments register | Built | | |
| 2.6 | Open purchase orders | Partial | Not fully billed; PO receipt status from C1 when receipts are on | "Not fully received" report not built |
| 2.7 | GRNI | Working, provisional, off (C1 receipts, C2 posting) | Receipts post Dr Inventory / Cr GRNI; bills clear GRNI; GRNI reconciliation report | Accounts and valuation not approved |
| 2.8 | Three-way match exceptions | Working, provisional, off (C3) | Warnings, exception report, optional blocking (off), override right | Tolerances and blocking not approved |
| 2.9 | Duplicate invoice check | Built | | |
| 2.10 | Supplier change log with approver | Partial | Audit trail of every change | No approval workflow |
| 3.1 | AR aging with credit limit and salesperson | Partial | Aging; credit limit field (S8) | Limit not shown in the aging |
| 3.2 | Customer statement, emailable | Partial | PDF/CSV | No email (S12 sends nothing) |
| 3.3-3.4 | AR subledger to GL, invoice register | Built | | |
| 3.5 | Collections vs target by collector | Partial | By customer | No targets or collectors |
| 3.6 | DSO trend by segment | Partial | DSO | No segment |
| 3.7 | Credit limit exceptions | Preview, provisional, off (S8) | Customers over Credit Limit | No warning or block |
| 3.8 | Expected credit loss | Preview, provisional, off (S4) | Provision preview by aging bucket | No journal; rates not set |
| 3.9 | Unbilled / deferred revenue | Preview, provisional, off (S2) | Deferred revenue schedules and journal previews | No posting |
| 3.10 | Credit notes register by reason, approver | Partial | Register | Reason/approver not verified |
| 4.1-4.2 | Daily cash position, bank reconciliation | Built | | |
| 4.3 | Cash flow forecast | Preview, provisional, off (S12) | By due date of open invoices, bills and notes | No 13-week/12-month layout, no bank start balance, no recurring items |
| 4.4 | Petty cash by employee | Built | | |
| 4.5 | Loans and facilities | Preview, provisional, off (S9) | Loan register, schedule, journal previews | No posting, no covenants |
| 4.6 | FX revaluation | Preview, provisional, off (S3) | Closing-rate preview, reviews, journal and reversal preview | No posting; Brill USD bills at rate 1 not corrected |
| 5.1 | Fixed asset register | Built | | |
| 5.2 | Depreciation by asset, class, cost centre | Partial | By asset and class | Assets carry no cost centre |
| 5.3 | Asset movement roll-forward | Built | | |
| 5.4 | Disposals with gain/loss | Partial | Disposal record | No disposal journal |
| 5.5 | CWIP | Preview, provisional, off (S9) | Projects, cost lines, capitalisation preview | No capitalisation or posting |
| 5.6 | Inventory valuation | Built, with an open issue | Report | With GRNI on, latest receipt cost revalues older stock (QAR 50 case) |
| 5.7 | Inventory to GL reconciliation | Built + C5 | Stock / GRNI / GL reconciliation (C5) | Manual stock adjustments still post no journal |
| 5.8 | Slow-moving stock | Built | | |
| 5.9 | Stock count variance | Working, provisional, off (C4) | Count workflow; approval posts gain/loss journal; variance report | Accounts, valuation and approver not approved |
| 5.10 | Gross margin by product/customer/branch | Partial | By product | |
| 6.1 | Budget vs actual | Partial | Budget Planner | No cost centre/project dimension |
| 6.2 | Rolling forecast | Not built | | S12 is a cash forecast, not a budget forecast |
| 6.3 | Management pack / KPI | Partial | Management Summary | EBITDA, DPO, headcount cost not verified |
| 6.4 | Expense 12-month trend | Partial | Expense report | |
| 6.5 | Project profitability | Not built | | |
| 6.6a | Payroll: gratuity accrual | Preview, provisional, off (S5) | Gratuity preview with configurable formula | No amount payable, no journal, not a Qatar legal calculation |
| 6.6b | Payroll: pension (Qatari staff) | Preview, provisional, off (S6) | Nationality field; contribution preview | No payroll deduction, no journal |
| 6.6c | Payroll: WPS reconciliation | Preview, provisional, off (S7) | Payroll-to-bank check | No WPS file |
| 6.7 | Budget commitments | Not built | | |
| 7.1 | Close checklist | Working, provisional, off (S11) | Tasks, owners, evidence, reminder on closing | Never blocks a closing |
| 7.2 | Subledger to GL summary | Partial | AP, AR, inventory, assets | Payroll |
| 7.3 | Accruals and prepayments | Preview, provisional, off (S2) | Schedules and journal previews | No posting |
| 7.4-7.7 | Unposted documents, audit trail, user access, period log | Built | | |
| 7.8 | Audit schedules (lead sheets) | Not built | S1 IFRS preview statements | Needs approved mapping |
| 8.1 | Drill-down | Built | | |
| 8.2 | Filters | Partial | Period, cost centre | Project, branch, currency, account range |
| 8.3 | Comparatives incl. budget and forecast | Partial | Income statement | |
| 8.4 | Excel and PDF; scheduled email | Partial | Excel/PDF; schedule set-up and preview (S12) | No email is sent |
| 8.5 | Transaction currency and QAR | Partial | | |
| 8.6 | Arabic and English | Built | | |
| 8.7 | Chart of accounts mapped to IFRS lines | Preview, provisional, off (S1) | Mapping table and statements preview | Mapping not approved |
| 8.8 | Security by entity and role | Built | Company isolation, permissions, S10 grants | |
| 8.9 | Opening balances and history | Built | Zoho history imported | |
