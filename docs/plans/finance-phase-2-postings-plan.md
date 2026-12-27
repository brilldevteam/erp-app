# Finance phase 2, group 8: Postings (D1 purchasing, D2 receivables, D3 cash)

Status: D1 plan written and reviewed by Codex 2026-12-26 (section 6 overrides sections 1-5 where they differ). D2 and D3 are planned after D1 is built.
Parent plan: `docs/plans/finance-phase-2-plan.md` (rules in section 3.1 for D1, 3.2 for D2, 3.3 for D3).
Branch: `shakir-finance-phase1`, local only. Every feature stays behind its company switch and the server lock `FINANCE_PROVISIONAL_FEATURES`; nothing is switched on for live.

## 1. D1 scope (Shakir #17 GRNI, #18 three-way match)

Rules adopted from Odoo 19 and Zoho (parent plan 3.1):
1. **No journal at goods receipt.** A receipt moves quantity and stock only. The bill posts Dr the line account / Cr AP, as bills do today.
2. **Month-end GRNI accrual** for received-not-billed goods: Dr Inventory / Cr GRNI, dated the period end, reversed on day 1 of the next period. Preview first, then post.
3. **Bill control:** goods are billed on the received quantity, services on the ordered quantity. A bill above the ordered quantity is refused (Zoho). Other mismatches post but are flagged "To check" (Odoo). Tolerance 0 by default.
4. **Bill before receipt:** refused for stocked goods on a PO line; allowed for services. A vendor-level setting can allow it.
5. **No price-variance account.** The bill price is the cost.

## 2. Current build (C1-C3, local only, off on live)

| Piece | Today | D1 change |
|---|---|---|
| `GoodsReceiptService::receive` | Records quantities; with `goods_receipts_posting` on, calls `GrniPosting::postReceipt` (stock up + Dr Inventory / Cr GRNI) | Receipt always moves stock when receipts are on; never posts a journal |
| `GrniPosting::reverseReceipt` | Stock down + Dr GRNI / Cr Inventory | Stock down only |
| `JournalService::purchaseLineDebits` (about line 521) | Received part of a bill line clears GRNI and posts a price variance | Removed: the bill line debits its account as before |
| `PostPurchaseInvoiceListener` | Skips stock for the part that cleared GRNI | Skips stock for the part already received on a receipt (stock came in on the receipt) |
| Settings | GRNI, inventory and price-variance accounts; posting switch | GRNI and inventory accounts kept (used by the accrual); price-variance account and the receipt posting switch removed |
| `ThreeWayMatch` | States, tolerances, optional block with override | Adds the over-order refusal, goods/services control, bill-before-receipt block, "To check" flag |
| `GrniReconciliation` report (C5) | Stock vs GRNI vs GL, from receipt journals | Reads the accrual runs instead |

Local copy of live: 0 goods receipts, 0 GRNI matches, 0 GRNI journals, no switch set. Nothing to migrate.

## 3. Stages

### D1a. Receipt moves stock only; bill takes the value
- `receive`: stock up (`WarehouseStock` + `StockMovement` history) in the same transaction as the receipt; no journal. Return before the bill: stock down, no journal.
- Bill posting, for a bill line linked to a PO line: the journal is the normal bill journal (no GRNI clearing, no variance). Stock is added only for the quantity not already received on a receipt (so stock is never counted twice).
- `goods_receipt_bill_matches` keeps recording which receipt quantity each bill line used (FIFO by receipt date), for the three-way states and the accrual. No amounts on it any more (or amounts kept but unused; decided in review).
- Remove `goods_receipts_posting`, `grni_price_variance_account_id` and the receipt journal code. A company with receipts off keeps today's flow exactly.
- Cancelling a received receipt after it was billed is refused (as today); before billing it reverses the stock.

### D1b. Bill controls (three-way match)
- Setting `three_way_goods_control`: `received` (default) or `ordered`. Services are always on ordered quantity.
- **Over-order refusal:** posting a bill whose linked quantity, with earlier posted bills, is above the ordered quantity of the PO line is refused with a message naming the line. Not overridable. Applies at posting only; the draft edit path does not get a second block (decision of 2026-12-25).
- **Bill before receipt:** posting a goods line linked to a PO line for more than the received quantity is refused, unless the vendor has `allow_bill_before_receipt` (new nullable boolean on `vendors`, default false, audited). Services and lines without a PO are not affected.
- **"To check":** any other exception (price above/below order, billed above received under `ordered` control, not on the order) lets the bill post and shows "To check" on the bill list and view, computed from `ThreeWayMatch::exceptions()` (not stored). The existing optional block with override stays and stays off.

### D1c. Month-end GRNI accrual
- New page action "GRNI accrual" (Purchases > Goods Receipts, permission `post-grni-accrual`): pick a period end, see the preview (receipt, PO line, received-not-billed quantity, PO net unit price x PO rate, amount), then post.
- Posting creates one journal per company per period end: Dr Inventory account / Cr GRNI account per line group, dated the period end; and its reversal dated day 1 of the next month (`JournalReversal`, posted). Both checked against period locks before anything is written.
- New table `grni_accrual_runs` (company, period_end, journal_id, reversal_journal_id, total, status posted/cancelled, created_by, creator_id, timestamps; unique active run per company and period end). A second run for the same period is refused; cancelling a run reverses what is still open, if both months are open.
- Lines without a rate on a foreign PO show Unknown and are excluded with a note. Services never appear (they have no receipts).
- `GrniReconciliation` shows the runs and their GRNI balance (zero after each reversal).

## 4. Migration
One migration: `vendors.allow_bill_before_receipt` (nullable boolean), table `grni_accrual_runs`, permission `post-grni-accrual` for company roles. Down drops all three. The removed settings rows (`goods_receipts_posting`, `grni_price_variance_account_id`) are deleted only if no company uses them; locally none do.

## 5. Tests (new `GrniAccrualTest`, existing C2/C3 tests rewritten)
- Receipt moves stock and posts no journal; return before bill moves stock back; switch off keeps today's flow (stock on the bill).
- Bill after full receipt: normal journal, no extra stock; partial receipt then bill for the received part; bill-before-receipt refused; vendor exception allows it and stock comes from the bill.
- Over-order refusal at posting, including across two bills; services billed on ordered quantity; "To check" for a price difference.
- Accrual: preview equals received-not-billed at PO price and rate; post creates journal and reversal, balanced, both in open months; closed month refused; second run refused; cancel; foreign PO without rate shown Unknown; partial billing reduces the accrual; another company's receipts never included.
- Period lock on receipt, return, bill and accrual dates; company isolation on every query; permissions; audit trail; idempotency (double click, request token).
- Reconciliation report: GRNI balance zero after reversal; screen, print and Excel parity; Arabic.

## 6. Changes after the Codex review (2026-12-26)
1. **Explicit stock state.** New `goods_receipts.stock_moved` (boolean). Receiving with receipts on sets it; the bill listener, returns and receipt cancellation read it instead of the old `posting_mode = 'posted'` gate. An old C2 receipt with `posting_mode = 'posted'` counts as stock moved and keeps its old reversal (journal and stock), so any C2 history stays consistent. Receipt and bill warehouse must be the same for a linked line; a different warehouse is refused.
2. **Accounting basis, one rule.** Goods on a receipt are stock items, so the accrual is **Dr the configured inventory account (default the bill's stock fallback, 1200) / Cr GRNI**. The parent plan's "PO line account" cannot be used: PO lines have no account. A bill line keeps its own account rule (explicit account, else 1200 for stock), with the existing rounding target unchanged. Until E1 (costing engine) the Inventory GL value is bills plus the open accrual; stock quantity comes from receipts. No cost is put on the receipt.
3. **Receipt-line matching.** `goods_receipt_bill_matches` gets `goods_receipt_item_id` and keeps the matched quantity; new rows store quantity only (amount columns stay, nullable, for old C2 rows). A bill line takes receipt quantity in receipt date then receipt-line id order, oldest first, under row locks. Amount columns are removed only after every reader is changed, not in D1.
4. **Over-order ceiling.** Checked in `ThreeWayMatch::assertCanPost` before the optional block and override, inside the bill-post transaction, with the PO lines locked. Counts posted, not cancelled bills only (drafts never use the ceiling). No tolerance on this ceiling. Not overridable.
5. **Bill before receipt.** Vendor column `allow_bill_before_receipt`, changed only with `edit-vendor` plus a new `allow-bill-before-receipt` permission, audited, and shown on the bill when used. "Stocked goods" = the line's product exists and its type is `product` (stock-tracked); service and free-text lines are never blocked. This is our policy (stricter than Odoo, where draft bills stay editable), recorded as such.
6. **"To check".** Computed by one service (`ThreeWayMatch`) from posted-bill links and current receipts, for list, view and the exceptions report. At posting, the exceptions and any override are saved in the bill's status history as an unchanging snapshot.
7. **Accrual pair, own path.** Not `JournalReversal` (it dates reversals today and marks open-month reversals `reversed`). A new `GrniAccrual` service writes both journals in one transaction: the accrual dated the period end and its reversal dated day 1 of the next month, both posted; refused if either month is closed. Amounts come from an as-of snapshot: quantity received by the period end (receipt and return dates), less quantity billed on bills dated by the period end that were posted and not cancelled by then (status history dates). Cancelling a run posts a compensating pair (opposite accrual and opposite reversal, same two dates, both months open), never a second reversal of the same journal.
8. **Migration and history.** No old settings or receipt journal references are deleted. `goods_receipts_posting` and `grni_price_variance_account_id` are only no longer offered for new use; a preflight command lists, per company, any C2 posting switch, posted receipt journal or GRNI match with amounts. `grni_accrual_runs` has a database unique key on (company, period end, active flag). The migration's down step refuses to drop `grni_accrual_runs` while it holds posted runs.
9. **Tests added:** draft-bill links do not use the ceiling; receipt FIFO across two warehouses refused or matched per warehouse; bill posted then receipt received (bill-before-receipt vendor); return after partial billing; bill cancel and repost; PO rate missing or changed; backdated bill crossing an accrual cutoff; next month closed; double and concurrent accrual requests; cancelling an accrual after its reversal date; old C2 receipt still reverses its journal.

## 7. Results

### D1a (2026-12-26, local, not committed)
- Migration `2026_12_26_000501_add_stock_state_to_goods_receipts`: `goods_receipts.stock_moved` (backfilled from
  `posting_mode='posted'`), `goods_receipt_bill_matches.goods_receipt_item_id` (nullable FK), amounts nullable.
  Rerun-safe; down refuses while quantity-only matches exist. Ran, rolled back, reran locally.
- `GrniPosting`: a receipt moves stock and writes Stock Movements history only, no journal. A warehouse is required only
  when a stocked product moves. Bills match receipt lines by quantity, oldest receipt first (date, then line id), in
  the bill's warehouse; goods received elsewhere are refused. Old C2 receipts keep and reverse their journal.
- `JournalService::purchaseLineDebits`: GRNI clearing and price variance removed; the bill posts its normal journal.
- Settings page: GRNI posting switch and variance account no longer offered; old setting rows kept.
- GRNI Reconciliation: subledger = received not billed at order price x rate; GL GRNI shown, not compared.
  Stock/GRNI/GL: "goods received, not yet billed" is a known cause of the inventory difference.
- `2026_12_23_000002` rerun guard also accepts the match table with the D1a column (live already ran it).
- Tests: GrniPostingTest rewritten (18), StockGrniGlReconciliationTest and BillEditOrderLinksTest updated,
  ReleaseMigrationGuardsTest extended. Regression group 259 OK. tsc and build pass. Arabic added.

### D1b (2026-12-26, local, not committed)
- **Ordered ceiling:** checked in `ThreeWayMatch::assertCanPost` with the PO lines locked. It counts posted bills only (drafts reserve nothing), has no tolerance and no override.
- **Bill before receipt:** with goods control "received" (the default), a stocked line (product type `product`) cannot be billed above the quantity received and not yet billed. A vendor exception `vendors.allow_bill_before_receipt` allows it; the bill then adds the stock. Services and typed lines are never blocked. Setting "Goods lines are billed on: received / ordered" in Goods receipt settings; "ordered" only warns.
- **Vendor field:** checkbox on vendor Edit, shown and saved only with the new `allow-bill-before-receipt` permission; changes are in the audit trail.
- **Snapshot and To check:** at posting, a bill with exceptions or a vendor exception gets a `three_way_snapshot` row in its status history. "To check" is computed and shown as a badge on the bill list and bill page.
- **Migration:** `2026_12_26_000502_add_bill_before_receipt_to_vendors` (column + permission; run, rolled back and rerun locally).
- **Tests:** new `BillControlsTest` (4 tests). Older tests that billed before receipt now use the vendor exception or "ordered" control.

### D1c (2026-12-26, local, not committed)
- **Page:** Goods Receipts > GRNI accrual (permission `post-grni-accrual`, only while goods receipts are on, so locked on live by the provisional switch). Pick a month end, see the preview, post; past runs listed with Cancel.
- **Posting:** `GrniAccrual` writes, in one transaction, Dr inventory account / Cr GRNI on the month end and the opposite on day 1 of the next month, both posted (the second linked by `reversal_of_id`). Refused if either month is closed, if the date is not a month end, or if nothing is open. One active run per company and month end (database unique key); a double click is refused.
- **As-of snapshot:** receipts and returns dated by the month end and not cancelled by then; billed quantity from bills dated by the month end that are posted. Billed quantity takes the oldest receipt lines first; the rest is valued at the receipt unit cost. A foreign order without a rate is Unknown, listed, and left out of the total.
- **Cancel:** needs a reason; posts a compensating pair on the same two dates; the original pair stays posted; a cancelled run frees the month end for a new run.
- **Report:** GRNI Reconciliation lists the latest posted runs in its summary.
- **Preflight:** `php artisan finance:grni-preflight` (read only) counts per company: C2 posting switch, variance account, receipts with a journal, matches with amounts, posted accrual runs. Local result: none.
- **Migration:** `2026_12_26_000503_create_grni_accrual_runs_table` (table + permission). Its down step refuses while runs exist.
- **Tests:** new `GrniAccrualTest` (6 tests): pair and double click, cutoff by receipt and bill dates, returns and Unknown cost, closed month and wrong date, cancel and new run, permission, company isolation and switch.

### D1 checks (2026-12-26)
- D1 regression group (goods receipts, GRNI, three-way, bills, debit notes, audit, period locks, stock, migrations, vendors): 279 tests OK, run with no browser activity.
- TypeScript and build pass.
- Browser on local Brill with the provisional lock off (as on live): Goods Receipts, Settings (new "Goods lines are billed on" select), GRNI accrual page (locked message, empty preview), Bills list and Vendors all open with no server error; the vendor Edit dialog shows the new checkbox for the company user. Nothing was saved; the QA session and server were removed.
- D1 is built locally; Shakir #17 and #18 stay switched off until activation is approved.

## 8. D2 plan: receivables postings (Shakir #27, #28, #29, #56), Codex review folded in (section 8.1 overrides 8)

Rules come from section 3.2 of `finance-phase-2-plan.md`. Builds on the switched-off previews already in the code:
`CreditLimitPreview` + `customers.credit_limit` (S8), `ExpectedCreditLoss` (S4), `PeriodSchedules` + `period_schedules`
(S2: accrual, prepayment, deferred_revenue schedules, preview only). Everything stays behind `ProvisionalFeatures` and
its company switch, off by default and locked on live.

### D2a. Credit limit warning and optional restrict (#27)
- Exposure = open posted invoices (base currency, less applied credit notes and payments) + unbilled confirmed sales
  orders/quotations if the module is on. Same calculation as the S8 preview, moved into one service.
- On invoice save and post (and sales order confirm): over the limit shows a warning with the exposure figures.
- Optional company setting "restrict": posting is refused unless the user has a new `override-credit-limit`
  permission and gives a reason, kept in the invoice history. Blank limit = no limit; 0 = no credit.
- Foreign-currency invoices count at their saved rate; a missing rate is shown as Unknown and makes the check warn,
  never pass silently.

### D2b. Bad-debt write-off and draft ECL provision (#28)
- Invoice action "Write off": Dr Bad Debt expense (configured account) / Cr A/R for the open balance (or part),
  dated by the user, open period only, own permission, reason required, audited. The invoice shows as written off.
- "Cancel write-off" posts the reversing entry (never edits the original); allowed only while the invoice is not
  paid after the write-off.
- ECL preview: rates stay a company setting, blank by default. "Create provision" makes a DRAFT manual journal
  (Dr ECL expense / Cr Allowance for doubtful debts) for the change since the last provision; the accountant posts it
  through the normal journal approval. No automatic posting.

### D2c. Deferred revenue and deferred expense recognition (#29, part of #56)
- On posting a sales invoice / bill line with a schedule: the line posts to the deferred account (liability for
  revenue, asset for prepaid expense) instead of income/expense; the schedule is saved from the S2 preview logic.
- A "Post recognition" run per month posts one journal per schedule-month: Dr deferred / Cr revenue (or Dr expense /
  Cr prepaid), with the line's cost centre and project. Idempotent per schedule and month (unique key).
- Cancelling the source document (cancel or credit note) stops future months and reverses the deferred remainder;
  posted months are not rewritten.

### D2d. Reversing accrual journals (#56)
- Manual journal option "Reversing": reversal date required, default day 1 of next month. Both journals posted in one
  transaction (own path, like D1c, not `JournalReversal`). Refused if either month is closed.
- Accrual schedules from S2 can generate these reversing journals.

### Migration
- `customers`: nothing new (limit exists). New settings rows only.
- `invoice_write_offs` (invoice, amount, journal, reversal journal, status, reason, user).
- `period_schedule_postings` (schedule, month, journal, unique schedule+month).
- `journal_entries.reverses_on` (nullable date) and `reversal_of_id` for reversing manual journals.
- Permissions: `override-credit-limit`, `write-off-invoices`, `post-period-schedules`.

### Tests (new)
Credit limit: warn, restrict with/without override, blank vs 0, foreign/Unknown rate, partial payments, other
company. Write-off: full/partial, cancel, paid-after-write-off refused, closed month, AR ledger reconciles. ECL: draft
only, delta since last provision. Deferred: posting to deferred account, monthly run idempotent, rounding to exact
total, cancel mid-schedule, cost centre/project kept. Reversing journals: pair atomic, closed next month refused,
cancel. Every journal balanced; isolation; audit; Arabic.

### 8.1 Changes after the Codex review (2026-12-26)

These rules override the D2 stages above where they differ.

1. **D2a exposure.** Reuse the S8 `CreditLimitPreview` exposure (open posted invoice balances minus unapplied credit notes and cleared payments). Applied amounts are already in `balance_amount`, so they are not subtracted again. Add only the unbilled part of confirmed sales orders; quotations never count. Warn on draft save; enforce the optional restrict again under a lock when the invoice is posted, and separately when an order is confirmed. An override records the permission holder, reason and exposure snapshot in the status history.
2. **D2b write-off.** A write-off is an invoice action, not a detached journal. In one transaction it records an `invoice_write_offs` row, posts Dr Bad Debt / Cr A/R, and reduces `sales_invoices.balance_amount`. A partly written-off invoice shows its own status label. It is kept apart from payment and credit-note allocations, and an amount above the open balance is refused. Cancelling posts a compensating entry and restores the balance only after checking later payments and credits. Invoice revert and cancel are refused while an active write-off exists.
3. **ECL draft.** The delta is the target allowance less the current posted allowance balance (all prior provisions, reversals and manual adjustments), not the last journal. Drafts carry a unique company + period reference; drafts do not count in the delta, and a second pending draft for the same period is refused. C3 approval rules apply. At posting the delta is recomputed and a stale draft is refused.
4. **D2c deferrals.** Old S2 preview schedules are not activated as they are. Each one is validated (source changed, overlap, wrong account, closed period) and only a clean schedule can be activated; nothing is back-posted. On source posting only the scheduled net-before-tax portion goes to the deferred account; unscheduled lines, tax, A/R or A/P, FX rounding and COGS stay as today. The sales project split and bill grouping get the deferred account in their key. The "identical journal" guarantee applies only when no active schedule exists. The schedule amount and accounts are locked when the source posts; `(company, schedule, month)` is unique. Revert, cancellation and credit notes settle the remaining deferred balance exactly once.
5. **D2d reversing journals.** A dedicated paired-posting path, not `JournalReversal` (which dates open-period reversals today and marks them reversed). Both dates and periods are checked inside the transaction. A future-dated reversal is posted with its own date, so reports before that date do not include it. Cancelling after the reversal date posts a compensating pair; an entry is never reversed twice.
6. **Migration and permissions.** `journal_entries.reversal_of_id` already exists and is reused. New: company-scoped unique keys on write-offs and schedule postings, account settings (Bad Debt, ECL allowance and expense, deferred revenue and expense), and separate permissions for write-off, cancel write-off, create ECL draft and manage reversing journals. A preflight lists existing S2 schedules and customer limits per company; no historical schedule is posted automatically.
7. **Extra tests.** Retainer/advance and unapplied-credit exposure; order-to-invoice conversion; two posts at once near the limit; partial write-off then payment or credit note; write-off cancel with aging, statement and GL agreeing; duplicate and stale ECL drafts with C3 approval; old flagged schedules; header discounts and mixed scheduled/unscheduled lines; foreign currency, tax, COGS, invoice revert and closed-month cancel; two workers posting the same schedule month.

### 8.2 Results

#### D2a (2026-12-26, local, not committed)
- `CreditLimitControl` reuses the S8 exposure (`CreditLimitPreview::documentsFor`). There is no sales order module, so only open invoices, unapplied credit notes and unallocated payments count; quotations never count.
- Warn mode posts and records `credit_limit_warning` in the invoice history; restrict mode refuses without `override-credit-limit` or without a reason, and records `credit_limit_override` with the exposure snapshot. The check runs inside the locked posting transaction with the customer row locked.
- Blank limit = no limit, 0 = no credit, an amount with no confirmed rate = Unknown (warns; needs an override in restrict mode).
- Draft invoice page shows the warning; the Credit Limits page has Warn only / Restrict / Off. Migration `2026_12_26_000601` (permission `override-credit-limit`).
- Tests: `CreditLimitControlTest` 6 + `CreditLimitPreviewTest` 6 pass.
- Not covered: bulk import and recurring auto-post do not run the check (they do not go through the post action).

#### D2b (2026-12-26, local, not committed)
- Write-off (`InvoiceWriteOffs`): one transaction writes the `invoice_write_offs` row, posts `invoice_write_off` Dr Bad debt / Cr 1100 (A/R line carries the customer) at the invoice's saved rate, adds to `sales_invoices.written_off_amount` and lowers `balance_amount`. Status becomes partial, or paid when nothing is left. More than the open balance, a date before the invoice or in the future, and a closed month are refused. A repeated request with the same token writes off once.
- Cancel posts `invoice_write_off_cancel` (Dr A/R / Cr Bad debt, dated the cancel day, `reversal_of_id` = original) and gives the amount back to the balance; the original journal is not touched and a second cancel is refused.
- Customer payments now compute the balance as total - paid - written off, so a payment after a partial write-off settles only the rest. Invoice revert and cancel are refused while a write-off is active.
- Settings (switch + bad debt expense account) on the Expected Credit Loss page; the write-off panel is on the sales invoice page. Permissions `write-off-sales-invoices`, `cancel-invoice-write-offs` (migration `2026_12_26_000602`, which also adds the table and `sales_invoices.written_off_amount`; the down step refuses while write-offs exist).
- ECL draft (`EclProvisionDrafts`): adjustment = S4 provision as of the date (`ExpectedCreditLoss::provisionTotal`) minus the POSTED allowance balance up to that date. It creates a manual draft journal (`reference_type` `ecl_provision`): Dr ECL expense / Cr Allowance, or the reverse for a release. Refused while a bucket with a balance has no rate, while another provision draft waits, or when there is nothing to adjust. The draft cannot be edited; posting (and C3 approval) recomputes the figures and refuses a stale draft. Switch, expense and allowance accounts on the Expected Credit Loss page; permission `create-ecl-draft` (migration `2026_12_26_000603`).
- Tests: `InvoiceWriteOffTest` 6, `EclProvisionDraftTest` 3 pass; with the credit limit, ECL preview, revert and cancel tests 31 pass.
- Gaps: the invoice list shows a fully written-off invoice as Paid (the invoice page shows the write-off); written-off amounts are not yet a separate column on aging or statements.

### 8.3 D2c build design (2026-12-26)

The source invoice or bill journal is not changed. As in Odoo ("deferral entries generated on validation"), a separate deferral entry moves the scheduled amount, and monthly entries bring it back. This keeps every unscheduled journal identical and leaves tax, A/R or A/P, FX rounding and COGS alone (rule 4 of 8.1 is met without touching the project split or bill grouping).

1. **Activate** an S2 schedule (prepayment on a bill line, deferred revenue on an invoice line; accrual schedules stay preview, they belong to D2d). Allowed only when posting is switched on, the source is posted and not cancelled, the schedule has no flag, and the source line is posted to the schedule's P&L account (then a deferral entry is needed) or to its balance account (then only the monthly entries). Any other account is refused. Activation locks the schedule (no edit) and records who and when.
2. **Deferral entry** (P&L-account case), dated the source date: deferred revenue Dr revenue / Cr deferred revenue; prepayment Dr prepaid / Cr expense. The P&L line keeps the source line's cost centre and project.
3. **Recognition run** for a month: one journal per active schedule and month, dated the month end, for that month's share from `PeriodSchedules::periods()` (shares add up to the amount exactly). Deferred revenue Dr deferred / Cr revenue; prepayment Dr expense / Cr prepaid. Unique `(company, schedule, period)` in `period_schedule_postings`, so a second click or worker posts nothing. Closed months are refused.
4. **Settle**: posts the whole remaining deferred balance back in one entry dated today (key `settle`) and ends the schedule. The source invoice or bill cannot be reverted or cancelled while an activated schedule is not settled.
5. Old S2 schedules are never activated automatically and nothing is back-posted; past months are posted only when the accountant runs them, and only in open periods.
6. Switch `period_schedule_posting_enabled` (provisional, off), permission `post-period-schedules`.

The S2 preview flag "source line posted to another account" now fires only when the line is posted to neither of the schedule's accounts.

#### D2c (2026-12-26, local, not committed)
- Built as designed in 8.3 (`PeriodSchedulePosting`). Activation reads the source's posted journal (invoice credits, bill debits) to see where the line went: to the schedule's P&L account means a deferral entry dated the source date; to its balance account means none; anything else is refused. Bills accept only 5xxx and 1200 line accounts, so a prepayment always uses the deferral entry.
- Recognition run posts every unposted month up to the chosen month (month-end dates, shares from `PeriodSchedules::periods()`); closed months are skipped, future months refused, and the unique `(company, schedule, period)` key stops doubles. Settle posts the rest dated today and ends the schedule.
- An activated schedule cannot be edited or cancelled until settled; its invoice or bill cannot be reverted or cancelled until it is settled. The P&L line carries the source line's project and cost centre.
- The S2 flag "source line posted to another account" now fires only when the line is posted to neither schedule account.
- Migration `2026_12_26_000604` (table `period_schedule_postings`, columns `activated_at`, `activated_by`, `settled_at`, permission `post-period-schedules`; down refuses while postings exist). Switch `period_schedule_posting_enabled`, provisional, off.
- Tests: `PeriodSchedulePostingTest` 3 (deferred revenue: deferral, 3 months, double run, source journal unchanged, lock, cancel refused, settle 900; prepayment on an expense line; refusals, isolation, permission, closed month) + `PeriodSchedulesTest` 7 pass.
- Not built: accrual schedules stay preview (they belong to D2d); credit notes against a scheduled invoice do not reduce the schedule automatically (settle it first, then credit).

#### D2d (2026-12-26, local, not committed)
- `ReversingJournals`: a draft manual journal (DoubleEntry form) can carry "Reverse on", a date after its own date. Posting it posts the mirror on that date in the same transaction (`reference_type` `reversing_journal`, `reversal_of_id` = the original), with the same contacts, cost centres and projects. Both months must be open, otherwise nothing is posted and the draft stays a draft. `JournalReversal` already refuses to reverse a journal twice, so the pair cannot be reversed again by hand.
- Cancel (journal page, with a reason) posts two compensating journals: the mirror of the original dated today and the mirror of the reversal on its own date or today if it has passed. Nothing is edited; a second cancel is refused.
- Migration `2026_12_26_000605` (`journal_entries.reverses_on`, `reversing_cancelled_at`, permission `manage-reversing-journals`; down refuses while a journal has a reversal date). Switch `reversing_journals_enabled`, provisional, off.
- Tests: `ReversingJournalTest` 3 pass.
- Not built: the Accounting journal form (Account package) has no "Reverse on" field; accrual schedules (S2) do not generate reversing journals yet.

## 9. D3 plan: cash and financing postings (Shakir #33, #35, #36), draft for Codex review

Rules come from section 3.3 of `finance-phase-2-plan.md`. Builds on the switched-off previews: `FxRevaluation` (S3), `FinanceLoans` + loan tables (S9), `CashFlowForecast` (S12). Each stage has its own provisional switch, off by default and locked on live, and uses the D1c/D2d pattern for paired journals (one transaction, both months open, unique key, compensating cancel, never `JournalReversal`).

### D3a. FX revaluation posting (#36)
- "Post revaluation" on the S3 page for a date and the closing rates entered: posts the S3 proposed journal (eligible documents only; flagged documents stay out unless reviewed, as today) dated the revaluation date, and its reversal dated the next day, in one transaction. Unrealised gain/loss accounts from the S3 settings.
- Scope added from Odoo: foreign-currency bank accounts (GL balance in the bank's currency x closing rate vs its company-currency balance). Bank accounts with no currency or no clear foreign balance are listed as Unknown and left out.
- Unique run per company and date (`fx_revaluation_runs`, active key as D1c); the lines are stored so the run is reproducible; cancel posts a compensating pair.
- Open question for review: whether the per-document A/R and A/P lines carry the contact (subledger) or one line per control account.

### D3b. Loan postings (#35)
- From the S9 loan page: "Post drawdown" (Dr bank / Cr loan liability, dated the drawdown date) and "Post instalment" for a due instalment (Dr loan liability principal, Dr interest expense, Cr bank), interest first, using the S9 schedule figures. Each journal once (unique loan + instalment key); closed months refused.
- Recorded repayments that are already linked to a bank journal are not posted again (the S9 "linked journal" stays the evidence).
- Period-end reclassification: "Post current portion" for a date moves the principal due in the next 12 months from the long-term to a short-term loan account and reverses it the next day (paired, as D2d). Accounts are new loan settings (short-term account).
- Covenants: a dated checklist per loan (name, due date, done, note), no posting.

### D3c. Cash forecast (#33)
- Keep S12 (open A/R and A/P by due date) and add: starting balance = GL balance of cash and bank accounts on the start date; recurring invoices and bills (RecurringInvoiceBill module, when on) by their next dates; manual assumptions (date, amount in/out, label, company) kept in a table. No posting. Totals stay split into known and Unknown as today.

### Migration
- `fx_revaluation_runs` (company, date, rates json, lines json, journal, reversal, cancel journals, status, active, unique (company, date, active)).
- `finance_loan_postings` (loan, kind drawdown/instalment/reclass, instalment no, journal, unique (company, loan, kind, instalment, date)).
- `finance_loan_covenants`, `cash_forecast_assumptions`.
- Permissions `post-fx-revaluation`, `post-loan-journals`, `manage-cash-forecast-assumptions`; switches `fx_revaluation_posting_enabled`, `loan_posting_enabled`, `cash_forecast_assumptions_enabled`.

### Tests
FX: gain and loss for A/R and A/P, flagged document left out then included after review, bank account, reversal next day, double click, closed month, cancel, isolation. Loans: drawdown, instalment split and rounding, last-instalment rounding, already-linked repayment not doubled, reclassification pair, closed month, cancel. Forecast: starting balance equals GL, recurring documents, assumptions, Unknown kept apart, isolation, screen/print/Excel parity. Arabic for all.


### 9.1 Codex review of D3 (2026-12-26): rules adopted
1. FX documents: do not post the preview totals unchanged. The open amount on the run date is the total less payment allocations dated by then (credit notes reach invoices only through payment allocations, so they are counted there) and, for sales invoices, less active D2b write-offs dated by then. A document whose payments, write-offs and balance do not agree is left out of the posting even if reviewed; a review can still let in a rate-1 document. The journal has one control line (1100 or 2000) per document with its contact and the document number, and one gain and one loss line; each document is rounded once, so no residual is placed on a document.
2. Foreign bank accounts are left out of D3a. The ERP keeps no reconciled foreign-currency balance per bank (only the base GL balance and a separate register figure), so they are listed as not revalued, never as zero. Unlike Odoo, which stores both currency amounts on each bank line.
3. FX runs are month-end only, the reversal is dated day 1 of the next month, both months must be open, the run stores its rates, documents and lines, and one active run per company and date is enforced with the nullable-active unique key (as GRNI). Cancel posts a compensating pair on the same two dates. A currency of an included document with no closing rate stops the run (no partial posting). Separate permissions post-fx-revaluation and cancel-fx-revaluation; reviews stay under manage-fx-revaluation.
4. Loans: base-currency loans only. Each posted instalment is linked to its own repayment; a linked repayment journal is accepted only after checking company, status, bank, liability, interest and amount. Schedule figures are frozen at posting. Unique (company, loan, kind, instalment) regardless of date.
5. Current portion is a month-end reporting adjustment (Dr long-term / Cr short-term on the month end, reversed day 1), rerun each close from the remaining scheduled principal; one active reclass per loan and month end. It does not keep the short-term account accurate between closes.
6. Cash forecast: the starting balance is the GL cash and bank balance at the end of the day before the first forecast day. Recurring schedules are forecast only for cycles not yet generated, by expected due date. Manual assumptions are company-scoped and labelled estimates; unverified FX and missing dates stay Unknown.
7. Guards: account ownership and type and the server lock are checked on every direct route; a loan or linked repayment cannot be edited, cancelled or deleted after posting except through a compensating cancel; rollback refuses while posted runs exist.
8. Tests added to the list: credit notes and partial payments around the cutoff, realised FX before and after the reversal, banks left out, duplicate loan posting after a date change, linked journal with wrong accounts, loan edit after posting, two consecutive current-portion closes, forecast generated draft then posted, first-day flow, overdue and missing rates, permissions and isolation on every route.

### 9.2 D3 results (2026-12-26, local, not committed)

All three parts sit behind provisional switches that are off by default and locked on live by FINANCE_PROVISIONAL_FEATURES.

- **D3a FX revaluation posting (#36).** Migration `2026_12_26_000701` (table `fx_revaluation_runs`, unique company + date + active, permissions `post-fx-revaluation` and `cancel-fx-revaluation`). `FxRevaluationPosting` posts a month-end journal and its reversal on day 1 of the next month in one transaction: one receivables or payables line per document with its contact, one gain and one loss line. Open amount = total less payment allocations and write-offs dated by the run date. Documents whose payments and balance disagree are never posted; rate-1 documents need a current review; a missing closing rate stops the run. Cancel posts a compensating pair on the same dates. Foreign-currency bank accounts are not revalued (rule 2). Switch `fx_revaluation_posting_enabled`. Tests: `FxRevaluationPostingTest` (6).
- **D3b loan postings (#35).** Migration `2026_12_26_000702` (table `finance_loan_postings`, unique company + loan + slot + active, `finance_loans.short_term_account_id`, permissions `post-loan-journals` and `cancel-loan-journals`). `FinanceLoanPosting` posts the drawdown, each instalment in order (interest and principal from the frozen schedule), or verifies and links an existing repayment journal account by account instead of posting a second one. Current portion is a month-end reporting adjustment with reversal on day 1. Loans in base currency only. A loan with postings cannot be edited or cancelled, and a linked repayment cannot be deleted. Switch `loan_posting_enabled`. Tests: `LoanPostingTest` (5).
- **D3c cash forecast (#33).** Migration `2026_12_26_000703` (table `cash_forecast_assumptions`, permission `manage-cash-forecast-assumptions`). The forecast now starts from the GL cash and bank balance at the end of the day before the as-of date, adds recurring drafts and ungenerated cycles by due date (a posted copy counts once, as an open item), and manual assumptions; all are labelled estimates. Projected cash adds only known, dated, not overdue amounts; unknown, past or undated estimates are listed and left out. Uses the existing `cash_forecast_enabled` switch. Tests: `CashForecastEstimatesTest` (3).

Checks: focused tests pass; D3 regression group 222 tests OK; type check and build pass; 82 Arabic strings added. Browser check on local company 664 in the locked state: FX Revaluation, Loans, Cash Forecast and Report Emails pages load with no server error, the FX posting card says it is switched off with no post button, and the assumptions card stays hidden. No commit, push or deploy.

Known limits: foreign-currency bank revaluation and foreign-currency loans are not built; the loan page still shows its preview banner; FX posting allows a future month end, like the GRNI accrual.

## 10. D4 + E3 plan: CWIP, stock counts, close, IFRS mapping, lead sheets (Shakir #41, #45, #54, #68, #61), draft for Codex review

Rules from `finance-phase-2-plan.md` 3.1, 3.4 and 3.6. Everything stays behind provisional switches, off by default and locked on live. No history is rewritten. Paired or compensating journals follow the GRNI pattern (one transaction, nullable-active unique key, never JournalReversal for a cancel in an open period).

### D4a. CWIP capitalisation (#41)

Existing: S9 `CwipPreview`, tables `cwip_projects` and `cwip_costs` (source bill line or journal line), Capitalise button shown but off. Build:
- Capitalise action on a project: user enters the in-service date. Allowed only when every linked cost is posted, not cancelled, belongs to the company and sits in the project's CWIP account; a cost in another account stays flagged ("move it by journal first") and blocks capitalisation.
- In one transaction: post Dr asset account / Cr CWIP account for the sum of linked costs, dated the in-service date (period must be open); create the asset (`assets` row: name, purchase date = in-service date, cost, category, cost centre) and its `asset_depreciations` row with `depreciation_start_date` = in-service date; mark the project capitalised with journal and asset ids. Asset and journal are created together or not at all.
- Partial capitalisation: not in D4 (whole project only).
- Undo: allowed only while the asset has no depreciation postings and no disposal; posts a compensating journal on the original date (open period), removes the draft asset, project back to open. Otherwise refused.
- Switch `cwip_capitalisation_enabled` (also needs `cwip_enabled`); permission `capitalise-cwip`. Borrowing costs only when linked by hand (no automatic IAS 23 calculation).

### D4b. Stock counts (#45)

Existing: C4 `StockCountService` with draft -> submitted -> approved -> reversed / cancelled, posting behind `stock_counts_posting`, unknown cost blocks approval, `unitCost()` uses purchase price or last bill price. Build:
- Statuses shown with Zoho names: draft = Yet to start, counting (new: quantities entered, not submitted), submitted = Pending approval, approved = Completed, cancelled = Cancelled; reversed kept. Data values unchanged except the new `counting` state.
- Approver must differ from the user who submitted (setting `stock_count_separate_approver`, on by default when posting is on); refuse self-approval.
- Gain/loss posts to the configured Inventory Adjustment / Loss accounts, never COGS (existing accounts, now validated as expense/income and inventory as asset at save and at approval).
- Cost: keep the current methods until E1; E1 replaces `unitCost()` with AVCO/FIFO. Shown as "provisional cost" on the count and in the report.
- Reverse: when the count month is open, post a compensating journal on the count date instead of JournalReversal dated today; when closed, keep today's date and say so.
- Stock-count variance report (#45): per count and product: system, counted, difference, unit cost, value, journal; Unknown never zero; totals labelled incomplete when any line is Unknown (C4 report kept).

### D4c. Close: module locks and checklist statuses (#54)

Existing: S11 `CloseChecklist` (tasks, monthly items with evidence, never closes or reopens a month), PeriodLock with one contiguous closed range.
- Module locks (Zoho): new table `module_locks` (company, module: sales, purchases, banking, inventory, journals, payroll; locked_through date; reason; locked_by; unlocked_at, unlock reason). A transaction in a locked module dated on or before its date is refused server-side in the same places that call `PeriodLock::assertOpen` (posting, edit, cancel, revert). The company-wide period lock still applies on top. Lock and unlock need a reason and a permission `manage-module-locks`; every change in the audit trail.
- Checklist statuses (Odoo): item status To review / Reviewed / Anomaly (existing done/undone mapped: done = Reviewed). Anomaly needs a note. The checklist never blocks closing; the close screen lists open and anomaly items before closing.
- Switch `module_locks_enabled`; checklist keeps `close_checklist_enabled`.

### D4d. IFRS mapping (#68)

Existing: S1 `IfrsMapping` with starter lines, manual per-account mapping, preview statements.
- Default line list: IAS 1 paragraph 54 and 82 minimum line items, added once per company (existing lines kept; codes not duplicated).
- Default mapping (Odoo prefix engine): rules table `ifrs_mapping_rules` (account type, optional code prefix, line, priority). An account uses its manual mapping first, else the most specific matching rule, else Unmapped. Rules never write manual mappings; the preview shows the source of each mapping (manual / rule / unmapped).
- Statements by IFRS line (SFP and P&L) for a period with prior-year comparative; unmapped balances shown as their own line, never dropped; totals reconcile to the trial balance, checked on screen.
- Switch stays `ifrs_mapping_enabled`; rule editing needs `manage-ifrs-mapping`.

### E3. Audit lead sheets (#61)

One lead sheet per IFRS line for a year end: each mapped account with opening balance, debits, credits, closing balance and prior-year closing; line totals; drill-down to the GL detail. Unmapped accounts get their own lead sheet. Reconciles to the trial balance and to the D4d statement line. Screen, print and Excel. Read-only, no new switch beyond `ifrs_mapping_enabled`.

### Migrations

`cwip_projects` capitalisation columns (in_service_date, journal_id, asset_id, capitalised_by/at, undo columns) and permission; `stock_counts.counting` status allowed, separate-approver setting; `module_locks` table and permission; `ifrs_mapping_rules` table and permission. All rerunnable with schema guards; down refuses when posted data exists.

### Tests

CWIP: capitalise balances and creates asset with start date, flagged cost blocks, cancelled source blocks, closed month, duplicate request, undo only before depreciation, isolation, permission. Stock counts: counting state, self-approval refused, accounts validated, compensating reversal in open month, Unknown blocks and report totals labelled. Module locks: each module refuses posting, edit, cancel and revert on or before the date; other modules unaffected; unlock with reason; audit; isolation. IFRS: rule priority, manual wins, unmapped line, totals equal trial balance, prior year. Lead sheets: opening + movement = closing, equals statement line and trial balance, drill-down, print/Excel parity, Arabic.

Estimate: D4 6-9 days, E3 2-4 days.

### 10.1 Codex review of D4 + E3 (2026-12-26): rules adopted

1. **CWIP.** Costs are deduplicated by economic source: a bill line and the journal line it produced count once. The eligible total must equal the project's share of the CWIP GL balance it claims, checked at posting. Posting needs project status `ready` (set by the user), not just the preview flag. Category, method, useful life, salvage value and accounts are validated before the transaction. A capitalisation link (`cwip_projects.asset_id`, `journal_id`) replaces the idea of a draft asset; undo is refused when the asset has any depreciation, disposal, assignment or maintenance record. Project stays off the balance-sheet journal lines; the cost centre goes on the asset. Whole-project capitalisation only.
2. **Stock counts.** The `counting` state is handled in every transition, controller, page and report. The submitter is stored and cannot approve, also after a recount. A reversal dates the stock movement and the compensating journal on the same date, in an open period, with the intervening-stock check; neither is backdated alone. Count journals stay behind `stock_counts_posting`, which stays off until E1 validates costing.
3. **Module locks.** A module-aware guard `ModuleLock::assertOpen(company, modules[], date)` sits at the service boundary inside the posting transaction, next to the existing company-wide lock. Map: sales invoices and credit notes = Sales; bills, debit notes, GRNI = Purchases; payments, reconciliation, loans = Banking; stock counts and goods receipts = Inventory; manual journals, FX, IFRS adjustments = Journals; payroll = Payroll. Cross-module actions check every module they touch; paired journals check both dates. Imports, recurring jobs and direct writes are listed and checked separately.
4. **Checklist statuses.** Display mapping only: `done` = Reviewed, open or overdue = To review, `not_applicable` kept. Anomaly is a new additive field (`anomaly_note`, `anomaly_at`, `anomaly_by`); an anomaly item counts as open for reminders and needs a reason. No historical rows are rewritten.
5. **IFRS mapping.** Manual mapping wins. Rules are company-scoped, ordered by priority, conflict-detecting (two rules of equal priority matching one account = conflict, account left unmapped and flagged), and match the original account code string, not the integer cast. Only leaf accounts are mapped. Mapped plus unmapped signed balances reconcile to the trial balance; contra accounts keep their signed balance.
6. **Lead sheets.** Opening basis is effective-dated: balance-sheet lines open at the posted closing balance of the prior year end computed from journals, P&L lines open at zero; the current `chart_of_accounts.opening_balance` and year-end opening records are never added on top of journal history. The year-end closing journal is shown as its own column, not mixed into ordinary movement. Tested before and after a real close.
7. **Migrations and switches.** Additive, nullable, indexed, company-scoped in services; a switch off blocks direct POSTs and jobs. Schema migration never switches anything on.
8. **Tests added** per the review list (duplicate CWIP source, undo after depreciation or disposal, count reversal with intervening stock, counting transitions and self-approval after recount, module-lock bypass attempts and paired journals, checklist history and not applicable, IFRS conflicts and contra, lead-sheet tie-outs across year end).

### 10.2 D4 + E3 results (2026-12-26, local, not committed)

All behind switches that are off by default and locked on live (`FINANCE_PROVISIONAL_FEATURES`).

- **D4a CWIP capitalisation (#41)**, migration `000801`, switch `cwip_capitalisation_enabled` plus `cwip_enabled`, permission `capitalise-cwip`. Needs project status Ready and clean costs; refuses duplicate sources (a bill line and its own journal), a CWIP GL balance below the total, missing category accounts, an in-service date before the latest cost, a closed month and an inactive cost centre. One transaction posts Dr asset / Cr CWIP on the in-service date (no project on these lines), creates the asset with its depreciation record starting that date, and links them to the project. Undo posts a compensating journal and removes the asset only while it has no depreciation posting, disposal, assignment or maintenance. Whole project only. Tests: `CwipCapitalisationTest` (4).
- **D4b stock counts (#45)**, migration `000802` (`stock_counts.submitters`). New Counting state (Yet to start, Counting, Pending approval, Completed); submitters stored and refused as approver, also after a recount (setting `stock_count_separate_approver`, default on when posting is on; no UI yet). Accounts checked by category. A reversal dates the stock movement and a compensating journal together: the count date when its month is open, otherwise today. Count journals stay behind `stock_counts_posting` until E1. Tests: `StockCountControlsTest` (4), `StockCountsTest` updated.
- **D4c close (#54)**, migration `000803` (`module_locks`, permission `manage-module-locks`), switch `module_locks_enabled`. `ModuleLock::assertOpen` runs in the journal save/delete hook next to the company-wide lock, and at goods receipts and stock counts; cross-module journals (refunds, COGS, goods receipts) check every module. Lock and unlock need a reason and are audited. Checklist status Anomaly added as a new status value (no rows rewritten); it counts as open and is listed before closing. Deviation from rule 4: the reason goes in the existing evidence field, not new anomaly columns; display labels stay Done / Not done. Drafts are checked when they post, not when saved. Tests: `ModuleLockTest` (5).
- **D4d IFRS mapping (#68)**, migration `000804` (`ifrs_mapping_rules`). Rules by category and/or code prefix (compared as text) with a priority; manual mapping wins; the longer prefix wins within one priority; a tie on different lines is a conflict and the account stays unmapped; accounts with sub-accounts are never mapped. The preview shows how each line is mapped, a prior-year column, and a check that mapped lines, unmapped accounts and profit to date add up to the trial balance. Tests: `IfrsRulesLeadSheetsTest` (3, shared with E3), `IfrsMappingTest` still passes.
- **E3 audit lead sheets (#61)**, report `audit-lead-sheets`, no migration. One sheet per statement line plus one for unmapped accounts: opening from posted journals (balance sheet) or zero (income and expense), period debits and credits, the `year_end_close` journal in its own column, closing, prior-year closing, and the statement line amount. Checks against the ledger computed separately; chart opening balances are reported, never added. Screen, print and Excel.
- **Checks:** D4/E3 regression group 256 tests OK; type check and build pass; 133 Arabic texts added. Browser on local Brill (664), switches off: CWIP, Stock Counts, Close Checklist (Module locks card) and IFRS mapping (Default mapping rules card) load with no server error and show the switched-off state; both IFRS reports return the switched-off note. Session removed, server stopped.
- **Rollback:** `000804` down refuses while rules exist; `000801` down refuses while a project is capitalised; `000802` and `000803` drop their column and table.

## 11. E1 plan: inventory costing (Shakir #42), draft for Codex review

Rules already adopted (phase 2 plan section 3.1 and line 161): periodic valuation (the bill posts inventory, no journal at a stock move), **AVCO by default, FIFO optional per product category, the method locks once a product has transactions**, one dated opening valuation per company, history never revalued, old manual adjustments and the QAR 50 gap not rewritten but corrected by one dated entry at the costing start date with the user's approval, stock-count differences at the current cost to an adjustment account, units without a cost shown as Unknown.

### What exists today
- `warehouse_stocks` holds quantity only. `stock_movements` has `unit_cost`, but most writers change `warehouse_stocks` without writing a movement: live copy has 9 stock products, 10 stock rows (185 units) and 1 movement.
- Every cost comes from `product_service_items.purchase_price`: sales COGS (`JournalService` ~1807), credit-note COGS (~1952), POS COGS (~2020), transfers (~984), recipes (`RecipeStockService`), stock adjustments (`StockAdjustmentService`), stock counts (`StockCountService::unitCost`), gross margin and inventory reports (latest movement cost, else purchase price: the QAR 50 case, section 738 of the Part C plan).
- Stock writers: purchase bill post/revert (`PostPurchaseInvoiceListener`, D1 matched quantities), goods receipts and their cancel (D1), purchase returns (`ApprovePurchaseReturnListener`), sales invoice post/revert (`PostSalesInvoiceListener`, `InvoiceReversionService`), sales returns and credit notes (`CompleteSalesReturnListener`), POS sale/return/void, transfers (`TransferController`), product create/edit/add stock (`ProductServiceItemController`), stock adjustments, stock counts, recipes/BOM production and opening stock commands, bulk and Zoho imports, CMMS/repair part listeners, retainer conversion.

### Design
- **Valuation ledger** `stock_valuation_layers` (company, product, warehouse, date, quantity +/-, unit_cost nullable, value nullable, remaining_quantity and remaining_value for FIFO, source type/id/line, method). One row per stock change with value; `unit_cost` null = Unknown. Company-level AVCO (warehouses share one average, as Odoo); transfers move quantity only, no value change.
- **One entry point** `StockCosting::in()/out()` called by every writer above inside its existing transaction; the writer keeps updating `warehouse_stocks` as today. A writer not yet converted is listed, and its products are flagged "costing incomplete" in reports rather than silently valued.
- **In costs**: bill line net price in base currency (D1 matched receipt units get the bill price; a receipt before its bill enters at the PO line price and is trued up when the bill posts, with the difference to the remaining units, or to COGS for units already sold); credit-note/sales-return in at the original out cost of that invoice line; adjustments, counts and production with a known cost at that cost; manual stock with no cost = Unknown quantity, never a later price.
- **Out costs**: AVCO = current average at the move date; FIFO = oldest remaining layers. Purchase return out at the original bill-line cost. Negative stock: out at the last known average, flagged; Unknown when there is none.
- **COGS**: invoice, credit-note and POS COGS journals use the layer cost when costing is on for the company; unchanged (`purchase_price`) when off. Unknown cost refuses posting with a clear message once costing is on (configurable later), instead of posting 0.
- **Method**: `product_service_categories.costing_method` (avco default, fifo), locked once any product of the category has a layer; changing it needs a dated revaluation (out of scope, refused).
- **Opening valuation (E1b)**: per company a start date; snapshot of `warehouse_stocks` with a unit cost per product entered or confirmed by the user (prefilled from purchase price, Unknown allowed). One opening layer per product. One dated journal at the start date for the difference between the valuation and GL 1200 (Dr/Cr 1200 against a chosen adjustment account), previewed first, posted only on approval; this is the QAR 50 correction. Nothing before the start date is revalued.
- **Reports**: Inventory Valuation, Inventory to GL, Stock/GRNI/GL, slow-moving stock, stock-count variance, gross margin use the layers when costing is on; Unknown units shown with quantity and no value, totals labelled "known values only". When off, reports stay as today.
- **Switch** `inventory_costing_enabled` (provisional, locked on live), start date setting, permission `manage-inventory-costing`. Off = no layers written, every path as today.

### Stages
- **E1a** schema, `StockCosting` service, AVCO only, layers from bills, receipts, returns, sales/revert, credit notes, counts, adjustments, transfers (quantity only); reports read layers. COGS unchanged.
- **E1b** opening valuation preview and approved opening journal (QAR 50 correction); costing start date.
- **E1c** COGS (invoice, credit note, POS) at layer cost behind the switch; refusal on Unknown; reversal paths use the original layer cost.
- **E1d** remaining writers (POS, recipes/BOM, product create/edit, imports, CMMS/repair, retainer), FIFO per category with method lock, stock-count posting cost from layers (unblocks `stock_counts_posting`).

### Migrations
`stock_valuation_layers` (indexed company+product+date, source unique per line and direction); `product_service_categories.costing_method`; settings for start date; permission. Additive; rollback refuses while layers exist.

### Tests
AVCO two receipts 5.00 and 7.00 give 6.00; out at the average; receipt then bill at a different price trues up remaining and sold units; bill before receipt; return in at original out cost; purchase return out at bill cost; transfer keeps value; unknown units never take a later cost (QAR 50 case: value 25.00 = GL 25.00, 10 units Unknown; the existing `test_a_receipt_cost_revalues_older_units_without_cost` flipped); negative stock flagged; COGS equals layer value and reverses exactly on revert/credit note; switch off leaves every journal and report identical; opening valuation journal balances and posts once; method lock; FIFO layers consumed oldest first; other company never in the average; period lock on every dated layer; concurrent posts on one product (row lock on the product's layers).

Estimate: E1a 3-4 days, E1b 1-2, E1c 2-3, E1d 2-3 (total 8-12).

### 11.1 Codex review of E1 (2026-12-26): rules adopted

1. **Shadow first, authoritative later.** E1a writes layers as shadow capture only: reports keep today's figures, and a separate diagnostics report compares layers with `warehouse_stocks` and GL 1200. Layer-backed valuation and layer COGS are activated only when every writer is covered, the opening snapshot is approved and the tie-out passes; activation refuses otherwise. "Costing incomplete" is a diagnostic, never an authoritative figure.
2. **Writers.** CMMS, mobile repair and repair-part listeners pick the first stock row of a product, not a warehouse: audited and fixed to a defined warehouse before they write layers. Also covered: transfer reversal, sale cancellation versus return, receipt cancellation, import retries.
3. **In costs.** A bill's layers take the **posted inventory debit** of each stock line (after header discount and base-currency rounding, as `purchaseLineDebits` allocates it), not a recomputed line net; tax, freight and service lines are excluded. A receipt enters at PO unit price x rate (as `GrniPosting`); the bill trues up the matched receipt quantities to the bill debit; units already sold get a separate COGS adjustment journal, not only a change to remaining layers. Credit notes: a return line with `original_invoice_item_id` comes back at that line's stored out cost; a manual credit note without an origin never invents a cost (Unknown, or refused when costing is authoritative).
4. **Out costs.** Every outflow stores its quantity, unit cost, value and source line. Revert, cancellation, return and repost use that snapshot; AVCO is never recomputed on a reversal. Purchase returns reverse the original matched receipt/bill cost. Unknown cost blocks a valued posting when costing is authoritative. Negative stock is preview-only until a later-cost reconciliation rule is documented.
5. **Opening valuation.** Snapshot per product **and warehouse**; known and unknown quantities reconciled before activation. Compared with GL 1200 as of the start date; only a genuine difference posts, to an approved adjustment account, in an open period. The QAR 50 case is a report estimate (10 unknown units, no stored journal gap), not a journal difference.
6. **Concurrency and idempotency.** Lock a stable company/product row (a `stock_costing_products` row created on first use, with `SELECT ... FOR UPDATE`) before reading the average or layers, so a product with zero layers is also protected. Unique key `(company, source type, source line, event, generation)`; revert and repost are linked compensations. Stock change, layer and journal in one transaction.
7. **Company AVCO.** Company-level average; layers keep warehouse provenance; transfers move warehouse attribution without changing the average. FIFO's consumption order (company-wide) is fixed before FIFO is built.
8. **Switch off.** No layers written; every report and journal identical. Tests cover every report and journal path with the switch off.
9. **Wording.** This ERP's model is "the bill posts inventory, the sale posts COGS" (perpetual at document level, no journal at stock moves), not plain periodic.

**Revised stages:**
- **E1a** schema (`stock_valuation_layers`, `stock_costing_products`), `StockCosting` service (AVCO, lock, idempotent keys, outflow snapshots), shadow capture from bills (posted debit), receipts and receipt cancel, purchase returns, sales post/revert/cancel, sales returns, counts, adjustments, transfers and transfer reversal; diagnostics report. Reports and COGS unchanged.
- **E1b** remaining writers: POS sale/return/void, credit notes with and without origin, recipes/BOM, product create/edit/add stock, imports with retry keys, CMMS/repair fixed to a warehouse, retainer; bill true-up with sold-unit COGS adjustment.
- **E1c** opening snapshot per warehouse, approval, as-of tie-out, genuine-difference journal; activation check (coverage, snapshot, tie-out).
- **E1d** authoritative: reports from layers, COGS from layers with snapshot reversals, Unknown blocks valued posting; stock-count posting cost from layers. FIFO stays a later item unless time allows.

### 11.2 E1a results (2026-12-26)

Built locally, not committed. Shadow mode only: Inventory Valuation, other reports and every journal are unchanged; the switch `inventory_costing_enabled` is off by default and refused on live by the provisional lock.

- **Migration** `2026_12_26_000901_create_stock_costing_tables` (ran locally): `stock_valuation_layers` (unique company + source key) and `stock_costing_products` (company AVCO totals, also the lock row); permission `manage-inventory-costing`. Rollback refuses while layers exist.
- **Service** `StockCosting`: moving average per product for the company; known and unknown units kept apart (an unknown unit never takes a later cost); outflows store their own cost; `reverseSource` writes mirrored compensation layers; each source line is recorded once per generation, and a repost after a reversal is the next generation. Services and other companies' products are not costed.
- **Writers hooked:** bill post (posted inventory debit shared over items, unmatched quantity only), purchase return (original bill cost), goods receipt in, receipt return and receipt cancel, sales post, revert and cancel, sales return (original out cost, else unknown), stock count gain and loss and reversal, stock adjustment (increase is unknown cost), transfer and transfer reversal.
- **Switch card** on Stock Counts and report **Inventory Costing Diagnostics (Provisional)**: known and unknown units per product, stock on hand outside the history, known value, and GL 1200 (difference shown, not explained until E1c).
- **Tests:** `StockCostingTest` 4 tests (average, unknown units, snapshot reversal, generations, transfer, adjustment, receipt at order price, bill at posted share, bill revert, switch off, isolation, report). Regression group 141 tests OK. tsc and build pass; 18 Arabic texts added.
- **Browser (company 664, locked):** Stock Counts shows the costing card switched off; the diagnostics report returns the switched-off note. No server error.
- **Fixed during the build:** the generation counter also counted compensation keys, so a repost got g3 instead of g2.
- **Left for E1b:** receipt price true-up at bill time with the sold-unit COGS adjustment; POS, credit notes, recipes, product screens, imports, CMMS and repair writers.

## 12. E1b plan: remaining stock writers and bill true-up (Shakir #42, part 2)

Still shadow mode: the switch `inventory_costing_enabled` stays off by default and locked on live; reports and existing journals stay unchanged unless a rule below says otherwise. About 2 to 3 days.

### 12.1 Bill price true-up (receipt first, bill later)

- A goods receipt is costed at PO net unit price x PO rate (E1a). When the bill posts, each matched receipt quantity is re-costed to the bill's posted inventory share (`JournalService::purchaseLineValues`).
- Difference per matched receipt line = (bill unit share - receipt unit cost) x matched quantity. The difference is split by the units of that product still held versus already sold, using the company's known quantity at bill posting:
  - held share: a `true_up` layer (quantity 0, value = held share) raises or lowers the remaining stock value; average cost changes.
  - sold share: a `true_up_sold` layer (quantity 0, value 0) records the amount, and in shadow mode no journal is posted. E1d posts it as Dr/Cr COGS against Inventory when costing becomes authoritative. Shadow mode records it so E1d and the diagnostics report can show it.
- Bill revert or cancel compensates the true-up layers with `reverseSource` (they belong to source `purchase_invoice`).
- Matches use the D1a `goods_receipt_bill_matches` rows (receipt line, matched quantity); no product-level guessing.

### 12.2 Writers still to hook

| Writer | File | Rule |
|---|---|---|
| POS sale | `PosCreateListener`, `RecipeStockService` (recipe ingredients) | out at average per line (`pos:{id}`, line `item:{id}:w{wh}` or `ing:{id}`) |
| POS void | `PosVoidService` | `reverseSource('pos', id)`: mirror the stored out cost |
| POS return | `CompletePosReturnListener` | in at the original POS line out cost; unknown when no origin |
| Retainer convert | `ConvertSalesRetainerListener` | out at average, source `sales_retainer` |
| Product create / edit stock | `ProductServiceItemController` (store line ~127, update ~282) | increase in at unknown cost (no real purchase); decrease out at average; source `product_stock`, the stock-change log row id |
| Bulk product import | `ProductServiceDefinition` | opening quantity in at unknown cost; retry safe through the source key (import row id) |
| CMMS work order, mobile repair, repair parts | `CompleteCmmsWorkOrderListener`, `CompleteMobileServiceRepairListener`, `RepairPartCreateListener` | these take the first stock row of the product, not a set warehouse. Fix: use the document's warehouse when it has one, else the company's default warehouse, else refuse with a clear message; then out at average |
| BOM opening stock command | `app/Console/Commands/BomOpeningStock.php` | sets quantities directly: record the difference as in or out (unknown cost for increases) |
| Credit notes | `CreditNoteController` approve, `JournalService` credit-note COGS | credit notes do not move stock today but post a COGS reversal at current purchase price. No stock change added in E1b. Record a `credit_cogs` note layer (quantity 0) with the original sales out cost when an origin line exists, so E1d can use it; manual notes without origin stay flagged |

Out of scope: PayPal/Stripe booking `decrement('quantity')` (booking add-on items, not warehouse stock; to be confirmed in review) and Zoho migration services (historical, no costing).

### 12.3 Diagnostics

- The diagnostics report removes covered writers from its "not recording yet" list and adds two totals: held true-up value and sold true-up value (not posted).
- New check: on-hand quantity per warehouse less layer quantity per warehouse, so a writer that misses a hook shows up.

### 12.4 Tests

- Bill after receipt at a higher and a lower price, with part of the stock already sold: held and sold shares, average after, revert.
- Two receipts matched by one bill (oldest first) with different order prices.
- Foreign-currency PO and bill with header discount: true-up equals posted debit less receipt cost.
- POS sale, void and return (including a recipe item); retainer convert.
- Product create and edit stock up and down; import retry does not double count.
- CMMS/repair take stock from the set warehouse; refuse when none can be chosen.
- Credit note with and without an origin line.
- Switch off: no layers from any new writer; journals and stock figures unchanged.
- Per-warehouse check in the diagnostics report; company isolation.

### 12.5 Codex review of E1b (2026-12-27): rules adopted

1. **True-up attribution.** Value stays a company moving average, but each known inflow layer also keeps a `remaining_quantity`, and every ordinary outflow records which inflow layers it used, oldest first (`stock_layer_consumptions`, attribution only, like Odoo's remaining quantity on valuation layers). Transfers do not consume attribution. Reversing an outflow gives its attribution back; reversing an inflow sets its remaining to 0. For a bill matched to receipt line L: the receipt's units are assigned to bills in match order, so bill k covers units [a, a+m) of L, where a is the matched quantity of earlier active matches on L. Sold = clamp(consumed of L - a, 0, m), held = m - sold. A match without a receipt-item id, or a receipt with no costed layer, gets a flagged `true_up_unmatched` diagnostic and no value change. True-ups belong to the bill (source `purchase_invoice`), so revert and cancel compensate them and a repost creates new ones from the new matches.
2. **Sold share.** `true_up_sold` is a diagnostic only (no journal, no change to known value). E1c/E1d must reconcile it against the opening valuation and bill debits before any posting; history before the costing start stays separate.
3. **POS.** Non-recipe items go out per sale line; recipe sales take out ingredients keyed by sale line and ingredient position (repeated ingredients kept apart). Void reverses only the sale's own layers (source `pos`); the existing rule that a sale with a non-cancelled return cannot be voided stays. POS returns come back at the original POS line's stored out cost through `original_pos_item_id`, else unknown; an ingredient return has no rule, so a returned recipe item mirrors today's stock code (the item itself, unknown cost).
4. **Product edits and imports.** Product create/edit stock changes are keyed by the stock movement id they write; increases are unknown cost, decreases leave at the average. Imports already go through `StockAdjustmentService` (keyed by movement id): re-importing the same quantity changes nothing and writes no layer; a changed target writes one delta layer.
5. **CMMS and repair parts.** With costing off, behaviour is exactly as today. With costing on, the warehouse is the company's costing default warehouse (new setting on the costing card), or the only warehouse holding the product; otherwise the action is refused with a message. The chosen warehouse is stored on the layer.
6. **BOM opening stock command** is refused while costing is on for the company (run it before switching costing on). PayPal and Stripe booking decrements are on add-on items, not warehouse stock: out of scope.
7. **Credit notes.** A `credit_cogs` entry is a diagnostic, never a valuation layer (no quantity or value change). The cost comes from the linked sales return's layer for the same product; manual credit notes without a return are flagged untraceable, with no invented cost.
8. **Per-warehouse diagnostics.** On hand per warehouse less net layer quantity per warehouse, labelled "opening history not loaded yet, or a missing movement"; a zero difference is not presented as proof that costs are right.
9. **Tests added** per the review: receipts A then B with sales between; known and unknown units at bill time; revert and repost after more sales; legacy match without receipt item; POS recipe with a repeated ingredient; void refused with a return; import retried versus changed; warehouse choice with costing on and off; BOM command refused; credit note diagnostic excluded from valuation; per-warehouse difference.

### 12.6 E1b results (2026-12-27)

Built locally, not committed. Still shadow mode: the switch is off by default and locked on live; reports and journals unchanged.

- **Migration** `2026_12_26_000902_create_stock_layer_consumptions_table` (ran locally): attribution of each outflow to the inflow layers it used. No change to the E1a tables, so the 000901 rerun guard still holds. Rollback refuses while rows exist.
- **Attribution and true-up** in `StockCosting`: ordinary outflows record the inflow layers they used, oldest first; reversing an outflow gives them back. `trueUp()` runs after a bill posts: per receipt match, held units get a value-only `true_up` layer (moves the average), sold units a `true_up_sold` diagnostic; a match without a receipt line or costed receipt gets `true_up_unmatched`. Diagnostics never change value, also when reversed.
- **Writers hooked:** POS sale (items and recipe ingredients by sale line and position), POS void (`reverseSource('pos')`), POS return (original line cost via `original_pos_item_id`), retainer conversion (same key as invoice posting), product create/edit and Add Stock (unknown cost, keyed by movement), CMMS, mobile repair and repair parts (parts warehouse rule; switch off keeps today's first-row rule), BOM opening-stock command refused while costing is on, credit note approval (`credit_cogs` diagnostic from the linked return, else untraceable). Imports already go through `StockAdjustmentService`.
- **Parts warehouse** setting on the Stock Counts costing card (validated as a company warehouse, audited).
- **Diagnostics report:** per-warehouse differences, held and sold true-up totals, unmatched matches, credit note lines without cost; only Zoho migration listed as not recording.
- **Tests:** `StockCostingE1bTest` 5 tests (held/sold split, revert, repost after a sale reversal, legacy match, two layers with sales between, POS sale/return/void refusal and reversal, product stock, import retry, parts warehouse on and off and invalid id, BOM command refused, credit note diagnostic, per-warehouse report). `StockCostingTest` updated: the bill now re-costs the received units (55.00, was 52.00). Regression group 409 tests: one failure, that E1a expectation; after the update both costing test files pass (9 tests). tsc and build pass; 10 Arabic texts added.
- **Browser (company 664, locked):** Stock Counts shows the costing card switched off with the parts warehouse picker; the diagnostics report returns the switched-off note; the Stock page loads. No server error.
- **Not tested:** recipe ingredients with a repeated ingredient (no recipe data in the test company), credit note approval through the controller (the diagnostic call is tested directly), the full POS void path (its journal reversal needs a posted POS journal; the stock reversal call is tested directly).

## 13. E1c + E1d plan: opening valuation and authoritative costing (Shakir #42, parts 3 and 4)

Both stages stay behind switches that are off by default and locked on live. E1c adds an approved opening value; E1d makes reports and cost of sales use the cost history. About 4 to 6 days. Built as two stages, tests after each.

### 13.1 E1c: opening valuation per warehouse

- **Snapshot.** A user with `manage-inventory-costing` creates an opening snapshot for a start date (must be in an open period). One line per product and warehouse from `warehouse_stocks` as of the start date: quantity is today's stock less the net layer quantity recorded after the start date for that warehouse (stock changes since then are already in the history). Products of type `product` only.
- **Proposed cost per line**, editable before approval, with its basis shown: last posted bill price x rate before the start date; else latest stock movement cost; else blank (Unknown). Purchase price is shown as a hint only, never used by default. Lines left Unknown come in as unknown units (they never take a later cost).
- **States:** draft, approved, cancelled. A different user approves when the stock-count separate-approver rule is on (same setting). Approval writes one `opening` inflow layer per line (source `opening_snapshot`, line `p{product}:w{warehouse}`), dated the start date, in one transaction with the product locks; it is refused if any layer for that product is dated on or before the start date (no double opening).
- **Tie-out:** the snapshot shows total known value, Unknown units, and GL 1200 balance as of the start date (journals only, not the chart opening balance). The difference is explained by line: genuine difference versus Unknown units versus stock with no GL history.
- **Difference journal (optional, separate approval):** Dr/Cr 1200 against an approved adjustment account (new setting `inventory_costing_opening_account`, P&L or equity, required), dated the start date, open period only, posted through the normal journal path with period and module locks. Unknown units are never valued into it. Cancelling an approved snapshot compensates its layers and reverses its journal with a compensating entry; refused once later outflows used its layers.
- **QAR 50 case:** handled as a normal snapshot line: its 10 units with no cost come in as Unknown, so no QAR 50 journal is invented.
- **Activation check** (`StockCosting::readiness()`), shown on the costing card and required before E1d can be switched on: approved snapshot exists; no product with on hand outside history (per warehouse); no writer listed as not covered except historical Zoho; tie-out difference journal posted or explicitly accepted with a reason.

### 13.2 E1d: authoritative costing (new switch `inventory_costing_authoritative`)

Off by default and locked on live; refused unless E1c readiness passes. When off, every report and journal is byte-for-byte as today.

- **Cost of sales from the history.** `createSalesCOGSJournal`, `createPosCOGSJournal` and `createCreditNoteCOGSJournal` take cost from the out layers of the same source (sales invoice line, POS line, linked sales-return line) instead of `purchase_price`. Each creator first calls `StockCosting::out` for its lines (idempotent by source key), so listener order does not matter. Project and cost-centre splitting (C1a) keep their grouping; only the amount source changes. Rounded stored layer totals are the target, residual on the last group.
- **Unknown cost blocks valued posting.** If any line's out layer has unknown units, posting the invoice/POS/credit note is refused with the product named (the user can enter an opening cost or a bill first). A setting allows an explicit override with a reason, audited.
- **Reversals** keep using `JournalReversal` (mirror amounts), consistent with layer compensation.
- **Sold true-up posting:** each `true_up_sold` diagnostic created after the start date gets a journal Dr/Cr COGS (5000) / Cr/Dr 1200 when the bill posts; existing diagnostics from shadow mode are listed for one-time review, not posted blindly.
- **Credit notes without an origin** keep the current behaviour (no stock, COGS at purchase price) but are flagged; with a linked return they use the return's layer cost.
- **Stock count posting cost** (D4b) uses the company average from the history instead of `unitCost()`; Unknown blocks the count's journal (existing rule).
- **Transfers** post no journal value change in E1d (the company average does not move); the existing transfer journal is left as is (same account both sides).
- **Reports:** Inventory Valuation, Inventory-to-GL, slow-moving stock and warehouse value use known value from `stock_costing_products` (per warehouse: layer value by warehouse); Unknown units shown with quantity and "Unknown" value, totals marked incomplete. Gross margin uses COGS journal amounts.

### 13.3 Migrations, permissions, rollback

- E1c: `stock_opening_snapshots` (company, start date, status, creator, approver, journal id, reason) and `stock_opening_snapshot_lines` (product, warehouse, quantity, proposed cost, basis, cost, value); settings `inventory_costing_opening_account`. Rollback refuses while approved snapshots exist.
- E1d: no new table; switch `inventory_costing_authoritative`; permission `override-unknown-cost`.

### 13.4 Tests

- E1c: snapshot quantity as of a past start date with movements after it; proposed cost bases; Unknown lines; approval writes layers once and refuses a second opening; separate approver; tie-out against journals only (chart opening excluded); difference journal balanced, period and module locks, cancel before and after outflows; QAR 50 case gives Unknown units and no journal; readiness checks.
- E1d: switch refused without readiness; switch off leaves COGS, reports and journals identical (snapshot comparison); COGS from layers for invoice, POS, credit note with return, project split and FX; unknown blocks posting, override audited; revert and repost; sold true-up journal; stock count posting cost; valuation reports with Unknown; company isolation; screen/print/Excel parity; Arabic.

### 13.5 Codex review of E1c/E1d (2026-12-27): rules adopted

1. **Snapshot is taken today, not for a past date.** It captures, under the product locks, each warehouse's stock that is not yet in the cost history (on hand less net layer quantity) at a recorded cutoff time. Approval recomputes every line under the locks and refuses when stock moved since the draft ("refresh the snapshot"). A negative gap (more history than stock) blocks approval. Prior-date openings would need a full movement replay and are not offered.
2. **Suggested cost is a hint, never a default.** Hints: the last posted bill's posted inventory share per unit (`purchaseLineValues`, includes discounts and rounding), the latest stock movement cost, the purchase price. Every line needs a human-confirmed cost and basis, or an explicit Unknown, before approval ("use suggested costs" and "mark the rest Unknown" are explicit user actions).
3. **One active approved snapshot per company** (unique active key). Opening layers are ordinary `in` layers (source `opening_snapshot`). Cancelling is refused once any of its layers was used, trued up, or followed by a later layer for the same product, and while its difference journal is posted.
4. **Tie-out uses the trial-balance basis** for GL 1200 (journals plus chart opening, as `LedgerHelper`). The difference journal needs an approved adjustment account, a written explanation, open company period and open Inventory and Journals module periods, and is refused while any snapshot line is Unknown (an incomplete valuation is not booked).
5. **Readiness for E1d** must pass every check, no "accepted with a reason": approved snapshot; no per-warehouse gap; no negative known or unknown balance; no unmatched true-up; no untraceable credit note cost; writer coverage complete (only historical Zoho excluded); COGS and inventory accounts exist; layer known value equals GL 1200 within 0.01. Unknown units are a warning (those products cannot be posted under E1d).
6. **E1d COGS:** stock movement and layer capture happen before COGS in one transaction; COGS creators only read stored layer totals (no `out()` inside creators). Recipe sales use ingredient layers. FX does not retranslate base-currency layer cost. A credit note without a physical return creates no inventory value.
7. **Unknown cost:** blocks valued posting inside the posting transaction; no override that posts guessed or zero COGS. A POS sale fails before payment capture with a stock-cost message.
8. **Sold true-up journal** uses the actual COGS account (5100) and sign, only for post-cutoff sales, bill-linked and idempotent, compensated on bill revert or cancel in an open period; shadow-era diagnostics are never posted.
9. **Reports:** each report audited separately; current values come from `stock_costing_products`, per-warehouse value excludes diagnostics; Unknown shows quantity and incomplete totals; as-of reports for a past date are labelled as current value or not offered.
10. **Off-switch proof:** capture journals, report numbers and stock rows for the same fixtures with the authoritative switch off before and after E1d; separate tests for shadow on and authoritative off.
11. **Tests added** per the review (same-day cutoff, chart opening, cancel after use, POS failure rollback, recipe versus menu COGS, credit note without return, concurrent first postings, true-up reversal after a closed month).

### 13.6 Results (2026-12-27, local only, not committed)

**E1c built** (migration `2026_12_26_000903_create_stock_opening_snapshots_tables`, run locally; its down is refused while any snapshot is approved):
- `StockOpening` service, `StockOpeningController`, page Stock Counts > Opening valuation (button on the costing card).
- A snapshot is taken today from the per-warehouse gaps between stock and the cost history. Each line needs a confirmed cost and basis, or Unknown. The suggested cost is the last posted bill's inventory share per unit, else the latest stock movement cost; purchase price is never used.
- Approval needs a different user and rechecks under lock that stock has not moved. It writes one opening layer per product and warehouse. Only one approved snapshot is allowed per company.
- Cancelling is refused once the difference journal is posted, the opening layers are used, or later layers exist.
- The tie-out compares the known value with GL 1200 on the trial balance basis (chart opening included). Posting the difference needs an approved, explained snapshot with no Unknown units, an opening account other than 1200, and open company and Inventory/Journals periods.
- Readiness lists every check from section 13.5 point 5.

**E1d built** (new switch `inventory_costing_authoritative`, PROVISIONAL, off; no migration):
- Switching on is refused unless the server lock allows it, cost history is on and every readiness check passes. Switching off is always allowed; switching cost history off also turns it off. Both are audited. The time it was switched on is stored (`inventory_costing_authoritative_at`).
- **Cost of sales** for sales invoices, POS (including recipe ingredients) and retainer conversion reads the stored cost of each line's outflow layers. When the switch is on, the Account listeners skip cost of sales and the ProductService stock listeners post it after the stock and its history are written, in the same transaction. Project splits and rounding are kept.
- **Unknown cost** (units of unknown cost, or a stocked line with no history) stops the posting. Nothing is saved, and no override exists.
- **POS return:** cost comes back at the original sale line's stored cost. Recipe items put no stock back.
- **Credit note:** reverses only the stored cost of stock that came back on the linked sales return. With no return, no cost of sales reversal is posted. A return with no stock history stops the approval.
- **Sold true-up:** posted as `purchase_invoice_true_up` (Dr 5100 / Cr 1200, or the reverse), once per bill, only for units that left after the switch was turned on. It is reversed with the bill: added to the purchase-invoice journal types used by revert and cancel. Earlier sales stay diagnostic.
- **Stock counts:** valued at the company moving average; no known cost stays Unknown.
- **Inventory Valuation and the other reports that read stock on hand:** use the moving average. A row with Unknown units is labelled, a product with no known cost says "not valued", and the notes flag an incomplete total. The gross margin reports add a note that the GL cost of sales can differ from their purchase-price estimate.
- With the switch off, every path is unchanged (tested).

**Checks:**
- Tests: `StockOpeningTest` 4 OK, `StockCostingE1dTest` 6 OK (switch off unchanged; history cost once with Unknown rollback; POS sale/return and credit note; sold true-up once and reversed with the bill; sales before activation stay diagnostic; stock count and valuation average with the readiness refusal).
- Regression group (stock, costing, GRNI, invoices, returns, POS, recipes, imports, audit, reports): **433 tests OK**.
- TypeScript and build pass. 81 Arabic texts added.
- Browser on local Brill with the server lock off: Stock Counts card shows "switched off"; the Opening valuation page, Inventory Valuation, Inventory Costing Diagnostics and Gross Margin by Product load unchanged with no server error. Session removed, server stopped.

**Not tested:**
- The authoritative switch turned on through the browser (it needs an approved opening snapshot on real data).
- A same-day cutoff replay.
- Two concurrent first postings.
- As-of (past date) valuation from the history: the reports value current stock only.

**Activation blockers remain:**
- An approved opening snapshot per company with every readiness check passed.
- The accounts-team review of the opening difference account and of the true-up posting.
- The live server lock.

## 14. E2 plan: intercompany balances and consolidated statements (Shakir #9, #8), draft for Codex review

Builds on S10 (`GroupReporting`, `group_reporting_grants`, the company selection and the `manage-group-reporting` permission). Rules from section 3.5 of the parent plan:
- Odoo model: account mapping, a group-level adjustment ledger and three translation rates.
- Eliminations only in the group ledger, never in a company's books.
- Intercompany is read-only matching. The Odoo rule that creates the counter document in the other company is **not copied**, because it is a cross-company write.

All new behaviour is PROVISIONAL behind switches that are off, and the server lock `FINANCE_PROVISIONAL_FEATURES` applies.

### 14.1 Who can see what (applies to E2a-E2c)
- **Members:** the home company (the group parent) reads another company only when that company is in the S10 selection and has an active grant to the home company. Revoking a grant removes the company from every E2 report and export at once. Saved maps, rates and adjustments stay but are not shown or used.
- **Where data lives:** every new table belongs to the home company (`created_by`). Nothing is written to a member company's tables. No E2 path creates a `journal_entries` row.
- **Permissions:**
  - `manage-group-reporting` (S10) to view.
  - New `manage-group-consolidation` to edit maps, rates and adjustments.
  - New `approve-group-adjustments` to approve. The approver must not be the user who entered the adjustment.

### 14.2 E2a: intercompany tagging and matching report (#9), about 3-4 days
- **Tagging, data only:** add a nullable `group_company_id` to `customers` and `vendors`. It marks the contact that represents another group company. It is validated as a company with an active grant in either direction, and changes are audited.
  - Manual journal lines get a nullable `counterparty_company_id` on `journal_entry_items`. It is only allowed on receivable, payable or intercompany-type balance-sheet accounts. It is validated the same way and kept on edit, reversal and audit snapshots.
  - Documents are not re-tagged: they follow the contact.
- **Report "Intercompany Balances"** (finance report registry, read-only). For each pair, home and member, as of a date:
  - The home side: open receivable from customers tagged as the member, open payable to vendors tagged as the member, and tagged manual journal lines.
  - The member side: the same figures read from the member's own books for contacts tagged as the home company (only when the member granted access).
  - Each side is shown in its own base currency, plus the difference.
  - A pair in different base currencies is shown but not compared (flagged "different currency"), never converted silently.
  - Document drill-down per side, from posted documents and journals only.
  - **Document matching** where possible: the home invoice number against the member bill's vendor reference, and the reverse. Unmatched documents are listed on each side. Matching is by explicit reference, never by amount alone.
  - **Untagged warning:** a member company that appears as a contact name with no tag. This is a name hint only, never used to match.
- **Pair-period revenue and expense:** tagged sales and purchases between the pair for the period, to support later elimination proposals. Read-only.

### 14.3 E2b: account mapping and currency translation (#8 part 1), about 3-4 days
- **`group_account_maps`:** home, member company, member account id, group account id (from the home chart), timestamps, audit.
  - The default is the S10 rule (same code and category). An explicit map overrides it.
  - A map to a group account in a different category is refused.
  - One member account maps to exactly one group account. Several member accounts may map to one group account.
  - Unmapped accounts with figures are listed and excluded from the consolidated total, and the total is labelled "Partial".
- **`group_translation_rates`:** home, member, period end date, closing rate, average rate (member base currency to group currency), entered by, timestamps, audit. Unique on home, member and date.
  - Rate direction: member amount × rate = group amount.
  - A missing rate means that member is excluded and the total is labelled Partial. A rate is never assumed to be 1 unless both currencies are the same.
- **Historical equity rates:** optional per member equity account, on the map row (`historical_rate`). Missing means it is flagged and the closing rate is used, labelled "not historical".
- **Translation (Odoo):**
  - Assets and liabilities at the closing rate.
  - Revenue and expenses at the average rate for the period.
  - Equity at the historical rate.
  - The difference goes to a "Cumulative translation adjustment" group equity account chosen in E2 settings (it must be an equity account in the home chart).
  - Each translated figure is rounded to the cent. The rounding residual goes to the translation adjustment line, so the translated trial balance of each member nets to zero.
  - A member in the group currency is not translated (rate 1, no adjustment).
- **Report "Translated Trial Balance by Company":** member figures (own currency, rate used, group currency), the map used, and the translation adjustment.

### 14.4 E2c: group adjustment ledger and consolidated statements (#8 part 2), about 4-6 days
- **`group_adjustments` and `group_adjustment_lines`:** home, adjustment date, reference, reason (required), status draft / posted / cancelled, creator, approver, approved_at, cancel reason.
  - Lines: group account, optional member company, debit, credit, description.
  - The lines must balance. Accounts must be in the home chart. Member companies must be current members.
  - Kept apart from `journal_entries`: never in any company's trial balance, ledger or other reports.
  - **Approval:** a different user posts it. A posted adjustment cannot be edited. Cancelling a posted one writes a compensating group adjustment dated in an open group period. A group period close (`group_period_locks`: home, closed_through) refuses new, changed or cancelled adjustments on or before that date.
- **Elimination proposals (Odoo-like, manual approval):**
  - From E2a matched pairs in the same currency, "Propose eliminations" creates a **draft** adjustment: receivable against payable for the matched balance, and intercompany sales against purchases for tagged documents of the period, mapped to group accounts.
  - A difference between the two sides is not eliminated. It is shown on the draft for a person to decide. Nothing posts automatically.
  - Proposing again for the same period and pair refuses a second active draft.
- **Consolidated statements** (finance reports, read-only):
  - Consolidated Statement of Financial Position and Consolidated Income Statement for a period.
  - Columns: each member translated and mapped, posted group adjustments, consolidated total.
  - Prior-period comparison uses the same rules with that period's rates.
  - Drill-down from a member figure goes to that member's ledger only when access is still granted. From an adjustment it goes to the adjustment.
  - Checks: total assets equal total liabilities plus equity (else the gap is shown); the consolidated profit equals the profit in the statement of financial position equity; the statement is labelled Partial when anything is excluded (member, rate, unmapped account).
  - **Ownership:** every member is treated as 100% owned. There is no non-controlling interest, equity-method accounting or acquisition goodwill; this is stated on every statement. An ownership percentage would be a later item.
- **Switch:** new company setting `group_consolidation_enabled`, PROVISIONAL, off. It controls maps, rates, adjustments and consolidated statements. The E2a report runs under the S10 group switch. Every write route calls `refuseSwitchOn` and the permission check server-side.

### 14.5 Migrations, rollback
- One additive migration per stage, all nullable or new tables, with exact-schema rerun guards as for earlier stages. New permissions are seeded for company roles.
- Rollback drops the new columns and tables. The down is refused while any posted group adjustment exists. Company books never change, so rollback never touches journals.

### 14.6 Tests (smoke, `phpunit.smoke.xml` only)
- **Access:** no grant, a revoked grant and a member not selected each mean that company's figures, documents and drill-down links never appear on screen, print, Excel or JSON. A user without the permission gets refused. A direct POST with the switch off or the lock off is refused.
- **Tagging:** a foreign or ungranted company is refused. The tag is kept on edit, reversal and audit. An ineligible account with a counterparty is refused, not silently dropped.
- **Matching:** both sides equal; a difference; one side missing; different currencies flagged, not compared; reference matching; partial payments and credit notes reduce the open balance on each side.
- **Translation:** closing, average and historical rates; the translation adjustment so each member nets to zero; rounding residual; a missing rate means Partial; a member in the same currency is untranslated.
- **Mapping:** default code match, an override, a category mismatch refused, an unmapped account listed and the total labelled Partial.
- **Adjustments:** unbalanced lines refused; self-approval refused; edit after posting refused; cancel compensates; closed group period refused; a proposal does not duplicate; a difference is left for a person to decide.
- **Statements:** assets = liabilities + equity; profit ties to equity; prior period; screen, print and Excel parity; Arabic.
- **Unchanged:** company reports and journals are unchanged by any E2 action.

### 14.7 Not in E2 (stated on the reports)
- Writing the counter document in the other company.
- Automatic posting of eliminations.
- Ownership below 100%, non-controlling interest and goodwill.
- Translation by the temporal method, and hyperinflation.

### 14.8 Codex review of E2 (2026-12-27): rules adopted (override 14.1-14.7 where they differ)
1. **Read access:** a member is read only with an active member-to-home grant, resolved again on every request. This covers reports, print, Excel, JSON, drill-down, proposals and member-dependent writes, and it is rechecked inside approval and proposal transactions. A grant from the home company to a member never lets the home company read the member.
   - Group drill-down is a separate service that resolves home, selection, grant, permission and switch. The generic `DrillDown` stays scoped to `creatorId()` and never takes a caller-supplied company id.
   - Revoking a grant hides saved proposal details and member links too, not only totals.
2. **Tags:** the contact tag is data only. It is allowed when a grant exists in either direction, because it reads nothing.
   - Posting a sales invoice, bill, credit note or debit note snapshots the contact's tag on the document (`counterparty_company_id`), so a later contact edit cannot reclassify old documents.
   - Manual journal lines may carry `counterparty_company_id` only on accounts marked as intercompany accounts (a new flag on `chart_of_accounts`, set by a user with the permission), never on the generic A/R or A/P control accounts. It is copied on edit and reversal and added to audit snapshots.
3. **Matching:**
   - `purchase_invoices.supplier_invoice_number` and the invoice number are **candidates** only.
   - A match is an explicit confirmed document-pair link (`intercompany_document_links`). The link records the home document, the member document, the member company, the currency, both amounts and the confirming user. Both documents are checked to belong to their companies.
   - Open balances are labelled **current open balance** (today's `balance_amount`). An "as of" date applies only to period figures until a dated subledger rebuild exists, and the report says so.
   - E2a also reconciles tagged open balances to each side's control account and shows the part not explained.
4. **Translation:**
   - Closing rate for assets and liabilities; period average for P&L. Equity is translated from **dated equity movements** at their historical rates.
   - Opening retained earnings come from the prior translated close, and prior-year CTA is carried forward.
   - CTA is the substantive difference that balances each complete translated member. The cent-rounding residual is a separate, visible line.
   - Rates carry period, source, entered by, an approver (a different user) and are immutable once approved; a change is a new version.
   - A missing historical rate makes the statement Partial. The closing rate is never used as though it were historical.
5. **Group ledger:**
   - Proposals use a database unique key on (home, pair, period, type, source revision). A balance elimination is capped at the amount verified on confirmed links; any mismatch stays visible.
   - Sales versus purchases elimination is proposed only from confirmed document pairs, never from tagged totals.
   - Unrealised profit in closing inventory is not eliminated. The statement says so and is labelled Partial whenever intercompany stock exists or cannot be ruled out.
   - Cancelling appends a compensating group entry in an open group period.
6. **Statements:**
   - The same profit-to-equity bridge as `StatementReports`: unclosed profit is shown in equity as "current period profit".
   - A prior period uses its own member set, maps, rates and adjustments, or it is labelled restated.
   - Partial labelling covers: revoked or unselected members, missing rates or maps, unresolved intercompany differences, missing historical equity rates, and the omitted stock-profit elimination.
   - **Ownership:** the title is "Consolidated" only when each member's 100% ownership has been confirmed (stored, audited, with a date). Otherwise the title is "Pro-forma combined statement".
7. **Mapping:**
   - Exact code strings are kept, never cast to int. Auto-match only on a unique exact code plus a verified category, and manual maps win.
   - Mapped plus unmapped reconciles to each member's full trial balance.
   - The opening basis is effective-dated: the chart opening balance is used only for dates on or after the company's opening date, not added to every past period (the S10 behaviour is fixed for E2 reports).
8. **Rollback and switch:**
   - The down migrations are refused while any tags, links, maps, rates, drafts, approved adjustments or group locks exist.
   - Every new service entry point and route checks `ProvisionalFeatures` and the permission server-side.
   - The S10 report is unchanged while the E2 switch is off.
9. **Tests added** per the review:
   - Revoke between page load and drill-down or approval; a reverse-direction grant only; forced ids in print, Excel and JSON.
   - Stale maps, rates or adjustments; a contact retagged after posting; duplicate invoice references.
   - Payments and credits after the as-of date (current-balance label); historical opening balances; retained earnings and CTA roll-forward.
   - Mixed-currency elimination refused; duplicate proposal race; cancellation after group close.
   - Off-switch snapshots proving S10 and company books unchanged.
10. **Products:**
    - Odoo 19 has no standalone Consolidation app. Its guide combines account mapping, multi-ledgers, multi-company reports and CTA, and its multi-company feature can auto-create counterpart documents (not copied).
    - Zoho's documented consolidation is Zoho Analytics, with a combined balance sheet in one base currency. It is not evidence for an FX or elimination policy.
    - Sources: https://www.odoo.com/documentation/19.0/applications/finance/accounting/get_started/consolidation.html, https://www.odoo.com/documentation/19.0/applications/general/multi_company.html, https://www.zoho.com/analytics/help/connectors/zohobooks.html.

**Revised stages:**
- **E2a**, about 4-5 days:
  - Tags, document snapshots, intercompany account flag and line counterparty.
  - Confirmed document links.
  - The Intercompany Balances report with group drill-down.
- **E2b**, about 4-5 days:
  - Maps with exact codes.
  - Effective-dated opening basis.
  - Versioned and approved rates.
  - Dated equity translation with a CTA roll-forward.
  - The Translated Trial Balance report.
- **E2c**, about 4-6 days:
  - Group ledger, group lock and keyed proposals.
  - Ownership confirmation.
  - Consolidated or pro-forma statements with the Partial rules.

### 14.9 E2a results (2026-12-27, local only, switched off)

Built:
- Migration `2026_12_27_000001_create_intercompany_tables` (DoubleEntry). It adds `group_company_id` on customers and vendors, `counterparty_company_id` on sales invoices, bills, credit notes, debit notes and journal lines, and `chart_of_accounts.is_intercompany`. It also creates `intercompany_document_links`. Rollback is refused while any mark, flag or link exists.
- Contacts are marked on the Group Reporting page. A mark needs an active grant in either direction. Posted documents take the mark when they leave draft and keep it if the contact is marked again later.
- Intercompany accounts are asset or liability accounts only. Codes 1100 and 2000 are refused, and an account cannot be unflagged while lines use it. A manual journal line can name a group company only on a flagged account and only for a company with a grant. Reversal copies the group company, and the audit snapshot shows it.
- The report "Intercompany Balances (Provisional)" shows open balances (labelled as the current open balance), period sales and purchases, intercompany account lines and link counts per member. A pair in different currencies is shown but not compared.
- The Intercompany documents page has a separate group drill-down. It shows our and their marked documents, candidates by supplier reference (a hint only), confirmed links and cancel with a reason. Linking needs the matching pair type, posted documents with the mark on both sides and the same currency, and is checked again under lock. Reading the member is rechecked on every request and inside the link transaction. It needs selection plus a member-to-home grant, so a revoke hides the member at once.
- Not built in E2a: control-account reconciliation of tagged balances, dated (as-of) balances, eliminations (E2c).

Checks:
- `IntercompanyTest`: 6 OK, 75 assertions. It covers off-switch refusal, marks and the posting snapshot, the account flag rules, manual-line validation and reversal, report figures with a different-currency bill, link rules, cancel, relink, revoke and nothing posted.
- Regression group: OK, 317 tests, 13423 assertions.
- tsc and build pass. 77 Arabic strings were added.
- Browser check while locked: the Group Reporting page shows the section with controls disabled. The documents page refuses with "switched off", and the reports load with no server error. The session was removed and the server stopped.

## 15. E2b plan: account mapping and currency translation (Shakir #8 part 1), draft for Codex review

Builds on section 14 and the adopted rules in 14.8. Read-only for the books: nothing is posted, in any company. Everything is behind the existing group reporting switch and the server lock, plus a new provisional key `group_translation` (off by default). About 4-5 days.

What the code has today (checked 2026-12-27):
- S10 `GroupReporting` maps by `code|category` and casts codes to int for the category fallback. It also adds `chart_of_accounts.opening_balance` to every past date.
- E3 lead sheets (`IfrsMapping::leadSheets`) already use a journals-only opening basis. Balance-sheet accounts open at the posted-journal balance before the start, P&L opens at zero, and the `year_end_close` journal is a separate column. Chart openings are shown only as a check.
- No company has a non-zero chart opening balance or a year-end close journal in the local copy.
- `company_currency_rates` and `fx_revaluation_rates` are empty. They are company-level FX tables and are not reused for group translation.

### 15.1 Account mapping (`group_account_maps`)
- Columns: `created_by` (home), `member_company_id`, `member_account_id`, `group_account_id` (home chart), `source` (manual), `set_by`, timestamps. Unique on home, member and member account.
- Auto-match (no row stored): the member account's exact code string (leading zeros and sub-codes kept, never cast) equals exactly one reportable home account code, and both categories are the same. Otherwise the account is unmapped.
- A manual map always wins. The group account must exist in the home chart, be reportable (not a parent) and have the same category, otherwise the map is refused. Many member accounts may map to one group account, and a member account maps to one group account only.
- A map is changed by replacing the row, not by editing history. Each change is audited with the old and new group account. Reports always use the current maps. A closed translation (15.5) keeps its own copy, see below.
- Saving a map needs: switch on, `manage-group-reporting`, and the member readable now (selected plus an active member-to-home grant), all checked inside the transaction.
- Unmapped accounts with any figure are listed per member and left out of group totals. The member's mapped plus unmapped total must equal its full trial balance, and the check row shows the gap (0 when they agree).

### 15.2 Opening basis (fixes the S10 behaviour for E2 reports only)
- Same rule as the E3 lead sheets. A balance-sheet account's balance at a date = posted journals up to that date. The P&L for a period = posted journals in the period, excluding `year_end_close`, which is shown on its own line.
- `chart_of_accounts.opening_balance` is never added. If a member has one without a journal, the member is marked Partial with the amount shown.
- The S10 Group Report by Company is not changed in E2b (it stays as live). Its notes point to the translated report for the corrected basis.

### 15.3 Rates (`group_translation_rates`), versioned and approved
- Columns: home, member, `rate_type` (`closing` | `average` | `spot`), `date_from`, `date_to` (the same date for closing and spot), `rate` (decimal 20,10, > 0), `source` (free text, required, e.g. "QCB 31-12-2026"), `version`, `status` (`draft` | `approved` | `superseded`), `entered_by`, `approved_by`, `approved_at`, `supersedes_id`, timestamps.
- Direction: member amount × rate = group amount. A member in the group currency needs no rates; its rate is 1 by definition, with no translation lines.
- An approver must be a different user from the one who entered the rate. Once approved, a rate is never edited. A correction is a new draft version that supersedes the old one when approved.
- One active approved rate per home, member, type and period: enforced with a nullable `active` unique key (the GRNI pattern).
- Lookup:
  - The closing rate is the approved rate dated on the period end.
  - The average rate is the approved rate whose `date_from`..`date_to` equals the period.
  - A spot rate for an equity movement is the approved spot rate on the movement date, else the latest one before it in the same month. Otherwise it is missing.
  - A missing rate is never filled with 1 or with another type.

### 15.4 Translation of one member for one period
- Assets and liabilities: the closing balance × closing rate.
- Revenue and expenses: the period movement × average rate.
- Equity: the opening translated equity (15.5) plus each posted equity movement in the period × the spot rate of its date. A missing spot rate marks that line Partial: it is shown untranslated and left out of the group total.
- Current-period profit: the translated P&L total, shown in equity as "current period profit". This is the same bridge as `StatementReports`.
- Year-end close journal lines: the P&L side follows the average rate, and the retained-earnings side follows the translated profit it closes. This keeps closed profit consistent; it is tested when a close exists.
- CTA (cumulative translation adjustment):
  - CTA for the period is the amount that balances the translated trial balance, before cent rounding. It is added to the opening CTA brought forward.
  - The cent-rounding residual (the sum of each line rounded to 2 decimals versus the unrounded total) is a separate line, "translation rounding". It is never folded into CTA silently.
  - The CTA group account is chosen in E2 settings and must be an equity account of the home chart, otherwise translation is refused.
- A member is "complete" only when it has the closing and average rates, all needed spot rates, no unmapped accounts with figures, and no chart opening outside journals. Otherwise the member and the group total are labelled Partial, with the reasons listed.

### 15.5 Translated opening and close (`group_translation_closes`)
- A close is an approved, immutable snapshot of one member's translated trial balance at a period end. It holds the lines (member account, group account, own amount, rate type, rate id, group amount), translated equity, profit, CTA and rounding. Entered by one user, approved by another.
- The next period's opening translated equity and opening CTA come from the latest approved close before the period start. The opening balances of assets and liabilities are not needed: they are retranslated at each closing rate.
- First period: there is no prior close. The accountant enters an "opening translation". This holds the historical group-currency amount for each equity account at the start date (share capital, retained earnings) and the opening CTA (default 0), with a source note, approved by another user. Without it, the member's equity is Partial.
- A close cannot be approved if a later approved close exists, and it cannot be undone once a later close uses it. A correction is a new version that supersedes it. Reports for a past period use that period's approved close, its own maps and its own rates. A later change is labelled "restated" (14.8).
- Members in the group currency still get a close, so the opening equity flow is uniform, with rate 1 and zero CTA.

### 15.6 Pages and report
- The Group Reporting page gets a "Translation (provisional)" card per member. It shows the map status (mapped, auto, unmapped count), a link to a Maps page, and the rates for a period (enter, approve, supersede), with the opening translation and closes listed with their status.
- Maps page per member: member accounts with their figures, the current group account (auto or manual), a set/clear action, and filters to show only the unmapped accounts.
- New finance report "Translated Trial Balance by Company (Provisional)", with a period filter and a member filter limited to readable members. Per account it shows: member code and name, group account, own-currency amount, rate type and rate, group amount. After that come the subtotals per category, translated equity, current period profit, opening CTA, the period CTA, rounding, and a check row (translated TB nets to 0). It ends with the Partial reasons. Screen, print and Excel use the same rows. The drill-down goes through the separate group drill-down (14.8), never the generic `DrillDown` with a company id.
- Arabic for all new strings.

### 15.7 Migrations, switch, permissions
- One additive migration, `2026_12_27_000002_create_group_translation_tables`, with `group_account_maps`, `group_translation_rates`, `group_translation_closes` plus close lines, and `group_translation_openings` plus lines. It adds indexes on home and member, and nullable-active unique keys. Type guards make it safe to re-run. The down is refused while any row exists.
- New permission `approve-group-translation` (company role), separate from `manage-group-reporting`, for approving rates, openings and closes. Entering needs `manage-group-reporting`.
- Every route and service entry checks: the server lock, the group reporting switch, the `group_translation` key, permission, and that the member is readable now (inside transactions too). Revoke hides maps, rates and closes for that member at once; the rows are kept.
- No journal, no change to any company's books, no change to the S10 report output.

### 15.8 Tests (smoke, `phpunit.smoke.xml` only)
- Mapping:
  - Exact code strings, including a leading-zero code and a sub-code like "1100-01".
  - Auto-match needs a unique code and the same category.
  - A manual map wins, and a map to another category or a parent account is refused.
  - Mapped plus unmapped equals the member's full TB.
- Opening basis:
  - A chart opening on a member makes it Partial and is never added.
  - The year-end close journal sits on its own line.
  - The S10 report output is unchanged.
- Rates:
  - Direction, approval by another user, and immutability.
  - A superseding version, one active rate per key, and a missing rate leading to Partial (never 1).
- Translation:
  - A USD member with a balance sheet at closing rate, P&L at average rate, and an equity movement at the spot rate. The translated TB nets to 0, and CTA plus rounding are shown separately.
  - A same-currency member has zero CTA.
- Openings and closes:
  - The opening translation must come from another user.
  - Close then next period: the opening equity and CTA are carried forward.
  - A close cannot be undone after a later close, and a restatement is labelled.
- Access:
  - Revoke between page load and save is refused, and forced member ids in report, print, Excel and the maps page are refused.
  - A user without permission is refused, as is a direct POST with the key off or the lock off.
- Screen, print and Excel parity. Arabic. Nothing is posted (journal counts unchanged).

### 15.9 Not in E2b
- Eliminations, the group adjustment ledger, ownership confirmation, and consolidated or pro-forma statements: all E2c.
- No translation postings into any company's books.
- No automatic rates from a bank feed.

### 15.10 Codex review of E2b (2026-12-27): rules adopted (override 15.1-15.9 where they differ)
1. **Stale closes:**
   - Each close stores its sources: the latest journal id and updated time for the member and period, a journal fingerprint (count and sum of debits and credits up to the period end), the map version (latest map change id) and the ids of the rates it used.
   - On read, the close is recomputed against current data. Any difference marks the close and every later close **stale**. A stale close cannot be the base of a new approval until the chain is restated.
   - The opening for a period comes only from the close dated the day before the period start (the consecutive prior period). A gap means the opening is missing and the member is Partial.
2. **CTA:**
   - Closing cumulative CTA is the amount that balances the translated closing position, computed from unrounded figures.
   - Period CTA movement = closing CTA minus opening CTA, shown as its own line.
   - Lines are rounded to the cent one by one (half up). Only the resulting residual goes to the "translation rounding" line.
3. **Year-end close journals:**
   - The `year_end_close` lines are taken out of the period P&L and shown as a bridge.
   - The profit transferred is the translated profit of the year being closed, taken from that year's approved closes (the sum of each period's translated profit). It is not the current period's average rate.
   - If those closes are missing, the transfer line is Partial and shown untranslated. The retained-earnings transfer is reconciled once against the clearing lines.
4. **Reconciliation population:**
   - The check covers every account that `ChartOfAccount::reportableSql` selects, plus any account with journal lines in range. That includes inactive accounts with history, contra accounts and accounts with no category, all at their signed amounts.
   - Accounts that cannot be mapped (no category, parent account) appear as "excluded" amounts and make the member Partial; they are never dropped.
   - A duplicate home code makes the auto-match refuse that code and list it.
5. **Opening basis:**
   - Journals-only stays.
   - Per member, the report shows the signed per-account difference from the ordinary trial balance basis (the chart opening). A non-zero difference makes the member Partial.
   - The first-period opening translation needs a dated tie-out: the entered group-currency equity amounts sit beside the member's own-currency equity at the start date and the implied rate. Opening CTA has no default: the user must enter it, 0 included, with a source note.
6. **Rates and access:**
   - Average-rate periods for one member must not overlap. Each rate stores the member's and the group's currency codes when entered, and is refused later if either company's currency changed.
   - A spot rate from an earlier day in the month is labelled "estimate (rate of :date)".
   - Approval needs `approve-group-translation` and current member access; entry rights are not needed for approval.
   - Every read and write, including print, Excel, JSON, drill-down and the maps page, rechecks the switch, the server lock, the key, permission and selection plus an active member-to-home grant (the E2a check), and does it inside write transactions.
7. **Migration:**
   - New tables only, with indexes and decimal(20,10) rates.
   - The down is refused while any row exists in any new table, child lines included.
   - The permission is seeded for company roles. The live engine was checked for the unique keys.
8. **Tests added to 15.8:**
   - A back-dated journal, a reopen, a map change and a rate supersede after a close all lead to stale and a refused next approval.
   - A skipped prior period gives a missing opening.
   - Nonzero prior CTA over two periods gives a correct movement.
   - A year-end close translated with different yearly average rates.
   - Inactive, contra, uncategorized and duplicate-code accounts.
   - Chart opening difference leading to Partial.
   - An exact-date spot rate versus an earlier-in-month estimate.
   - Concurrent approve and supersede.
   - A revoke between report and export or drill-down.
   - The off switch and the server lock on direct calls.

Build stages:
- **E2b-1:** migration, maps and the reconciliation check.
- **E2b-2:** rates and the opening translation.
- **E2b-3:** translation, closes and stale detection, plus the Translated Trial Balance report.

### 15.11 E2b results (2026-12-27, local, not committed, switched off)

- Built in three stages: E2b-1 account maps and the reconciliation check; E2b-2 versioned rates (closing, average, spot) and the opening translation, each approved by a second user; E2b-3 translation of one member for one period, closes with stale detection, and the report "Translated Trial Balance by Company (Provisional)".
- Migration `2026_12_27_000002_create_group_translation_tables` (6 new tables, permission `approve-group-translation`). Rerun guard checks the columns; rollback is refused while any of the tables has rows. No existing table is altered.
- Translation: assets and liabilities at the closing rate, income and expenses at the average rate of the period, equity at its historical group amount plus each movement at the spot rate of its date (an earlier spot rate in the same month is used and shown as an estimate). A missing rate is never 1.
- Closing CTA = rounded negative of the unrounded translated total; CTA movement = closing CTA minus opening CTA; the cent residual is a separate rounding line. A Partial member (unmapped or excluded balance, missing rate, missing opening, chart opening balance, stale base) has no CTA.
- Closes store the journal fingerprint, map fingerprint, rate ids, base (prior close or opening) and the carry. A close goes stale on a back-dated or reversed journal, a map change or a superseded rate, and down the chain; the next period cannot be closed until it is restated. A skipped period has no opening.
- Year-end close: the P&L clearing lines are shown as one bridge line that moves the translated unclosed profit (earlier periods plus this period) to retained earnings; the own-currency transfer is checked against the year-end journal and a mismatch is flagged.
- Fixed during the build: parent equity accounts with a balance were skipped silently, now flagged; a zero unclosed profit in the opening was read as missing, now 0.
- Evidence: GroupTranslationTest 15 OK (290 assertions); regression group 336 OK (13898 assertions); tsc and build pass; 158 Arabic strings added; local browser check with translation locked: the section shows switched off, the setup and maps pages redirect back, the report returns no rows with the switched-off note.
- Not in E2b: eliminations, group adjustment ledger and consolidated statements (E2c, sections 14.4 and 14.8). Nothing is posted in any company.
## 16. E2c plan: group adjustments, eliminations and consolidated statements (Shakir #8 part 2), draft 2026-12-27

Builds on E2a (confirmed intercompany document links, home company to member only) and E2b (maps, rates, translation, closes). PROVISIONAL, switched off, locked on live. Nothing is ever posted in any company's books: group adjustments live in their own tables and never appear in a company trial balance, ledger or report. Sections 14.4 and 14.8 still apply; where this section differs, this section wins.

### 16.1 Scope and switch
- Switch: reuse the E2b key `group_translation` (one switch for maps, rates, closes, adjustments and consolidated statements), behind the server lock `FINANCE_PROVISIONAL_FEATURES` and the S10 group switch. Every new route checks permission, switch and current member access on the server, again inside each write transaction.
- New permissions: `manage-group-adjustments` (enter, propose), `approve-group-adjustments` (post, cancel), `manage-group-ownership` (confirm ownership), `close-group-period` (group period lock). Seeded for the company role like the E2b permission.
- Only members whose currency equals the group currency can have eliminations in E2c (USD member: its translated figures are consolidated, but eliminations against it are refused with a clear message). Intercompany links exist only between the home company and a member (E2a); member-to-member trade is not eliminated and the statement says so when tagged member-to-member documents exist.

### 16.2 Group adjustment ledger
- Tables `group_adjustments` (home, group period_from/period_to, adjustment date = period_to, kind manual / elimination_balance / elimination_trade / cancellation, reference, reason required, status draft / posted / cancelled, carry_forward, source_key, active nullable for the unique key, entered_by, approved_by, approved_at, cancelled_by, cancel_reason, cancels_id) and `group_adjustment_lines` (adjustment, group account id of the home chart, member company id nullable, debit, credit, description, source type/id nullable).
- Rules: lines balance to the cent; accounts are non-parent accounts of the home chart with a category; a member on a line must be a current readable member; draft editable by the enterer only; posting by a different user with `approve-group-adjustments`; a posted adjustment is never edited. Cancelling a posted adjustment creates a posted compensating adjustment in an open group period, linked by `cancels_id`; the original is never deleted.
- Period effect: an adjustment belongs to one group period. A statement for period P includes every line of adjustments of P. From earlier periods it includes only income and expense lines (rolled into "group adjustments of earlier periods" inside retained earnings) and balance-sheet lines of adjustments marked carry_forward. Eliminations are never carry_forward: they are proposed again for each period.
- Group period lock `group_period_locks` (home, closed_through, set_by, reason, history kept): refuses creating, posting, cancelling or changing adjustments, ownership confirmations and translation closes dated on or before it. Reopen only the latest lock, with a reason, audited.

### 16.3 Elimination proposals (manual approval, never automatic)
- Balance elimination for period end D, per member: confirmed active E2a links where both documents are posted and in the group currency. Open amount of each side as of D = document total less payments, credit notes and write-offs dated on or before D (dated reconstruction, same rules as the FX preview's cleared allocations; any side that cannot be reconstructed is left out and listed). Eliminated amount = the smaller of the two open amounts; the difference is shown on the draft, not eliminated.
  - Lines: Dr the group account mapped from the payable side's control account, Cr the group account mapped from the receivable side's control account, member set on each line. Unmapped control account: refused for that pair, listed.
- Trade elimination for the period: confirmed links whose two documents are dated in the period. Amount = each document's posted net (before tax) from its own journal lines, by line account. Lines: Dr seller's mapped revenue accounts, Cr buyer's mapped purchase or expense accounts. Different net amounts: the smaller is eliminated per pair, the difference is shown. Tax lines are never eliminated.
  - If the buyer's line went to an inventory account, or a stock product is on the buyer's document, the unrealised profit in closing stock is not eliminated: the proposal and the statement say so and the statement is Partial.
- One active draft per (home, period, member, kind, source fingerprint) through a unique key on `source_key`; proposing again while a draft exists is refused; after a link is cancelled or a document changes, the fingerprint differs and the old draft is marked stale and cannot be posted.
- Proposals are drafts: a person reviews and a different user posts.

### 16.4 Ownership confirmation
- Table `group_ownership` (home, member, percent, effective_from, evidence text required, confirmed_by, confirmed_at, superseded_id, active). E2c supports only 100%: any other percent is refused with "non-controlling interest is not supported".
- The statement title is "Consolidated" only when every included member has an active 100% confirmation effective on or before the period start. Otherwise the title is "Pro-forma combined statement". Every statement states: 100% ownership assumed, no non-controlling interest, no goodwill, no equity method.

### 16.5 Consolidated statements (finance reports, read-only)
- Consolidated Statement of Financial Position (as of period end) and Consolidated Income Statement (period), plus prior-period comparison computed with that period's own members, maps, rates, closes and adjustments.
- Columns: home company (own figures, already in group currency), each member translated and mapped (E2b `translate()`), posted group adjustments, consolidated total. Rows: home chart accounts grouped by category with subtotals.
- Translation adjustment: each complete member's closing CTA and rounding go to the CTA account set in E2b (refused, statement Partial, if none is set).
- Close status: a member figure comes from its approved, non-stale close for exactly that period when one exists; otherwise from the live translation, and the statement is labelled "Draft: not closed".
- Checks shown on the statement: total assets = liabilities + equity (gap shown); income statement profit = profit in equity; member totals reconcile to their translated trial balances; adjustments balance.
- Partial when any of: a member excluded (revoked, unselected, Partial translation, missing CTA account), an unresolved intercompany difference, member-to-member trade, possible unrealised stock profit, a stale elimination draft, a stale close. Each reason is listed.
- Drill-down: home figure to the home ledger; member figure to the E2b translation page (not the member ledger) and only while access is granted; adjustment figure to the adjustment.
- Print and Excel have the same rows, labels and Partial reasons as the screen. Excel text cells keep the formula-injection guard.

### 16.6 Pages
- Group Reporting page: new cards "Ownership", "Group adjustments" (list, new manual adjustment, propose eliminations for a period, post, cancel) and "Group period lock". A Group adjustment page shows lines, the source pairs, the difference and the stale reason.

### 16.7 Migration and rollback
- One migration: `group_adjustments`, `group_adjustment_lines`, `group_ownership`, `group_period_locks`, the four permissions. New tables only, no change to existing tables. Rerun guard checks columns; down refused while any of these tables has rows.

### 16.8 Tests (smoke, `phpunit.smoke.xml` only)
- Adjustment: unbalanced, parent or foreign-company account, non-member line, self-approval, editing posted, cancel creates compensation, group lock refusals (create, post, cancel, ownership, translation close), reopen latest only.
- Balance elimination: partial payment before and after D, credit note, unmatched amounts (difference shown), USD member refused, unmapped control account, link cancelled after proposal (stale), duplicate proposal and race through the unique key.
- Trade elimination: tax excluded, different net amounts, stock purchase flags unrealised profit, documents outside the period ignored.
- Statements: home plus QAR member plus USD member; assets = liabilities + equity; profit ties; adjustments of earlier periods roll into retained earnings; carry_forward; prior period; title Consolidated versus Pro-forma; Partial reasons; draft not closed versus closed; revoke hides the member in screen, print, Excel and drill-down; switch off returns nothing; nothing posted in any company (journal count unchanged).

### 16.9 Build stages
- E2c-1: migration, ownership, group period lock, manual adjustments with approval and cancellation.
- E2c-2: elimination proposals (balance, trade) with stale detection.
- E2c-3: consolidated statements, prior period, print and Excel, Arabic.

### 16.10 Not in E2c
- Non-controlling interest, goodwill, equity method, acquisitions and disposals during the year, unrealised profit in stock, member-to-member eliminations, eliminations in a foreign currency, consolidated cash-flow statement.
### 16.11 Codex review of E2c (2026-12-27): rules adopted (override 16.1-16.10 where they differ)
1. **Later-period effect of a whole entry.** An adjustment's later effect is decided for the entire balanced entry, never line by line. carry_forward = true: in later periods its balance-sheet lines are carried and its income and expense lines are shown inside retained earnings ("group adjustments of earlier periods"). carry_forward = false (all eliminations, and manual entries by default): no effect after its own period, neither balance-sheet nor P&L lines. Every posted entry stays counted after cancellation; the compensating entry (same carry_forward, own period) offsets it, so nothing is excluded by status. Each period's statement checks assets = liabilities + equity after adjustments.
2. **Dated open balances.** A new per-document reconstruction as of D for both sides: document total less payment allocations, credit or debit note applications, write-offs and their reversals, each dated on or before D. The FX preview's bill-side debit-note figure is current, so it is not reused. When D is today or later, the reconstruction must equal the stored current balance; any difference excludes the pair and lists it. Balance elimination uses invoice/bill pairs only; a linked note reduces its invoice through its dated application and is never a second balance pair. An unapplied linked note at D is listed and not eliminated (Partial).
3. **Control accounts from posted journals.** For each document, the A/R or A/P control line is taken from its own posted journal (reference type and id), never from account codes. Missing, several, reversed or unmapped control lines refuse that pair, listed with the reason. The eliminated amount (smaller of the two open amounts) is a proposal; the difference is shown prominently and needs review.
4. **Trade allocation.** Each side's posted net (no tax, no FX, no control lines) by account. The eliminated amount (smaller net) is allocated to each side's accounts in proportion to their net, cents rounded, the residual on the largest line (then lowest account id). Allocated lines must sum to the eliminated amount on both sides. Stock on the buyer side keeps the Partial flag (unrealised profit not eliminated). Only confirmed, active E2a links.
5. **USD and member-to-member.** A non-group-currency member keeps its translated column, its intercompany links are listed as not eliminated, and the statement is Partial for uneliminated intercompany activity. The same applies when tagged member-to-member documents exist.
6. **Statement source.** For a period where a member has an approved, non-stale close for exactly that period, the statement uses the stored close lines and CTA. Otherwise it uses live translation and the statement is labelled "Draft: not closed" (or "Restated" when the close is stale). Prior period uses its own close, members, maps, rates, adjustments and ownership at that date. CTA once per member, the home company's own profit bridge once, adjustments once. A zero balance gap proves arithmetic only: every Partial reason stays.
7. **One active proposal per pair.** Unique key on (home, period_to, member, kind, pair key) with the nullable active column, independent of revision; the source fingerprint is stored separately. A source change marks the draft stale; a new proposal requires discarding the stale one first. Posting rechecks under locks: documents and links, dated amounts, maps, member grant, translation close, group period lock, permission and switch. Cancelling an E2a link stales its draft. Reopening a group period does not change approved translation closes or posted adjustments; it only allows new entries and cancellations dated in the reopened range.
8. **Access in the service.** Every public entry point that reads or writes member data (translate, closes, proposals, adjustments, statements, drill-down, print, Excel) validates switch, permission, current selection and active member-to-home grant itself; E2b `translate()` gets the same guard. Revoke hides member figures, member names, adjustment source documents and lines naming that member.
9. **Migration and export.** New tables only; down refused while any parent or child row exists; check the nullable unique index and permission seeding on MySQL. Test untrusted descriptions and references in print and Excel, including formula-like prefixes (=, +, -, @, tab).
- Tests added to 16.8: mixed adjustment over three periods; cancellation counted once; late payment, note application and write-off on both sides; invoice plus linked note without duplicate elimination; multi-account trade with an odd-cent residual; changed source with no second active draft; revoke between build and export and inside approval; stale close versus live translation; USD and member-to-member Partial; ownership changes; concurrent approve, cancel and period close.
- Build stages unchanged: E2c-1 (migration, ownership, group period lock, manual adjustments, E2b translate guard), E2c-2 (dated reconstruction and proposals), E2c-3 (statements, prior period, print, Excel, Arabic).

### 16.12 E2c results (2026-12-27, local, not committed, switched off)
- Migration `2026_12_27_000003_create_group_consolidation_tables` (group_adjustments, group_adjustment_lines, group_ownership, group_period_locks; permissions manage-group-adjustments, approve-group-adjustments, manage-group-ownership, close-group-period). Rerun guard checks the columns; rollback is refused while any of the four tables has rows.
- E2c-1: services `GroupConsolidation` (group period lock with history, 100%-only ownership, manual adjustments entered by one user and posted by another, cancel by a posted compensating entry counted once, whole-entry carry-forward) and page Group Reporting > Group adjustments. E2b `translate()` now checks access in the service.
- E2c-2: elimination proposals from confirmed E2a links only, members in the group currency only. Open amounts are rebuilt as of the period end from dated payment allocations and write-offs; a document whose current balance they do not explain, a bill with a debit note applied (no date), notes and foreign-currency documents are left out and listed. Control and net lines come from the posted document journal, not account codes. The smaller side is proposed; the difference is shown, not eliminated. Trade allocates proportionally with the odd cent on the largest weight, then the lowest account id; stock on the buyer side flags unrealised profit. One active proposal per company, period and kind; a draft whose sources changed is marked stale and cannot be posted.
- E2c-3: finance reports Consolidated Statement of Financial Position (Provisional) and Consolidated Income Statement (Provisional), service `GroupStatements`. Columns: home company, each member (translated by E2b), group adjustments, total, prior period total. Profit of the period and earlier unclosed profit are equity lines; each member's closing CTA plus rounding goes to the E2b CTA account (a line of its own and Partial when none is set). A Partial member is left out of the total; an adjustment naming a left-out member is left out whole. Checks shown: assets minus liabilities and equity, and income-statement profit minus profit in equity. Partial reasons are listed on screen, print and Excel (eliminations not posted, differences, unrealised stock profit, stale drafts, restated closes, other-currency members, home chart openings). Title is "Consolidated" only when every selected member is included and has a confirmed 100% ownership in force at the period start, otherwise "Pro-forma combined statement". Close status is "Closed" only when every included member has an approved close for the period end that is not stale (a non-stale close equals the live translation, so the live figures are shown); otherwise "Draft: not closed". Home figures drill to the home ledger; member figures link to the E2b translation page, only while the grant is active; adjustment figures link to the Group adjustments page.
- Tests: GroupConsolidationTest 13 (E2c-1 7, E2c-2 4, E2c-3 2), with GroupTranslation, GroupReporting and Intercompany 43 OK. Excel keeps formula-like account names as text. Arabic: 132 keys.
- Still not built (16.10): non-controlling interest, goodwill, equity method, member-to-member trade detection, eliminations for other-currency members, unrealised profit removal. These need their own design.
