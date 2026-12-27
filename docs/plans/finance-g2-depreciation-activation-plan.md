# G2: switch on depreciation posting (Shakir #38), plan

Status: draft for Codex review, 2026-12-27. Local only; nothing on live changes without approval.

## 1. What exists
- Item #38 "Depreciation by cost centre". Built in phase 2 stage C5:
  - `packages/workdo/Assets/src/Services/DepreciationPosting.php`
  - `DepreciationPostingController`, page Assets > Depreciation posting
  - migration `2026_12_24_000205_add_depreciation_posting`
  - test `DepreciationPostingTest`
- Rule (Odoo depreciation board): one journal per asset and month. Dr the category's expense account (with the asset's cost centre), Cr its accumulated depreciation account.
- The amount is the register's accumulated depreciation at the month end minus the previous month end, so the journals agree with the Fixed Asset Register.
- Guards already in place: company start month, unique (asset, month), closed month, disposal, future month, the company switch `depreciation_posting_enabled` and the server lock.
- The posting is not yet live. It ships with the phase 2 release, switched off.

## 2. Gaps found before activation
1. **Global server lock.** `ProvisionalFeatures::on()` needs `FINANCE_PROVISIONAL_FEATURES=true`, which opens all 22 provisional switches at server level. Each company switch would still be off, but one wrong click or a stale setting could then turn on an unapproved feature.
2. **No undo.** There is no way to reverse a posted month. A wrong start month or a wrong category account would need a manual journal and a direct database edit of `asset_depreciation_postings`.
3. **No tie-out before the first post.** Nothing compares the register's accumulated depreciation at the month before the start month with the GL balance of each accumulated depreciation account. The Zoho history holds depreciation up to its import cut-off. If the two disagree, posting adds to an already wrong balance.
4. **Overlap with the Zoho history.** If the start month is on or before the last month of depreciation in the imported Zoho journals, that month is posted twice. Nothing checks this.
5. **Catch-up months.** Months between the start month and today must each be posted on their own. There is no plain list of which months are posted, due or blocked.

## 3. Plan
### G2a: per-feature server allow-list (code)
- New env `FINANCE_PROVISIONAL_ALLOW`, a comma list of switch keys, for example `depreciation_posting_enabled`. Config `provisional.allow`, default empty.
- `ProvisionalFeatures::allowed(?string $key = null)`: true when the global lock is open, or when `$key` is in the allow-list. `on($key)` and `refuseSwitchOn` pass the key.
- Keys not in the list stay locked. The global lock keeps its meaning, so nothing existing changes.
- The locked message names the feature.
- Tests:
  - the allow-list opens only its own key
  - a direct POST to another switch is still refused
  - all 22 keys stay locked with an empty list
  - works with `config:cache`

### G2b: reverse a posted month (code)
- Action "Reverse month" per company and month, with a new permission `reverse-asset-depreciation`.
- Effect: for each posting row of that month, post a reversal journal dated the first day of the next open month (the same pattern as the journal reversal service), with `reversal_of_id` set.
- The posting row gets `reversed_at` and `reversal_journal_id`. A nullable migration with an exact guard adds both columns. The unique key moves to (asset, month, active): either a generated column, or the reversed row moves to a history table. Codex to advise which.
- Refused when:
  - the original month is closed and the reversal month is also closed
  - the asset has a later posted month that is not reversed (reverse the latest month first)
- Audit summary, plus a reason the user must enter.
- Tests:
  - reverse, then repost
  - reverse in a closed month
  - wrong order
  - another company's month
  - a double reverse request
  - P&L by cost centre returns to zero for that month

### G2c: activation checks page (code, read-only)
On the Depreciation posting page, a "Before you switch on" panel. It shows:
- Assets with no schedule, no category accounts, or no cost centre (counts and links).
- For each accumulated depreciation account: the register total at the month before the start month, the GL balance at that date, and the difference. A non-zero difference is shown as a blocker. Posting stays allowed only after the user ticks "difference reviewed" with a reason, which is audited.
- The last month that has depreciation in the GL from Zoho or manual journals, found from journal lines on the accumulated accounts, with a warning if the start month is not later than it.
- A month list from the start month to today: posted, due, closed, or blocked, with the reason.
- Tests:
  - tie-out with and without a difference
  - an overlap warning
  - company isolation
  - screen and Excel parity for the panel numbers

### G2d: live activation runbook (after the phase 2 release; each step approved)
1. Read-only on live: asset count, categories with accounts, assets with a cost centre, the last depreciation month in the GL, and closed periods, per company. Counts only.
2. The accounts team picks one company and its start month (first month after the last GL depreciation month).
3. Add `FINANCE_PROVISIONAL_ALLOW=depreciation_posting_enabled` to `.env`, then run `config:clear` as the site user.
4. In that company: set the category accounts and start month, read the checks panel, and resolve or review each difference.
5. Switch on. Preview one month, then post it. Check:
   - the journal lines
   - P&L by Cost Centre
   - the Trial Balance
   - the register tie-out difference now 0 for that month
6. If anything is wrong: Reverse month, switch off, report.
7. Then the catch-up months one at a time, then other companies.

## 4. Not in scope
- Changing depreciation methods, lives or the register calculation.
- Back-posting months before the start month.
- Rewriting Zoho history.
- The QAR 50 inventory valuation mismatch (separate blocker; unrelated to assets).
- #52 payroll (waits for the payroll facts).

## 5. References
- Odoo 19 assets: https://www.odoo.com/documentation/19.0/applications/finance/accounting/vendor_bills/assets.html
- Zoho Books fixed assets: https://www.zoho.com/us/books/help/fixed-assets/
These are workflow references only.

## 6. Revised after Codex review (2026-12-27)
These rules replace section 3 where they differ.

1. **G2a key-aware lock.** `on($key)` checks that exact key against the global lock or the allow-list. A new `refuseKeySwitchOn($key, bool $turningOn)` is used by the depreciation switch. The no-argument `allowed()` keeps meaning "global lock only", so no other caller can be unlocked by the list. The allow-list is parsed in `config/provisional.php` (array), never read with `env()` at runtime, so it works with `config:cache`. The depreciation page's `locked` state and message use the key. Tests run every provisional key with only depreciation allowed, through direct POSTs and service calls.
2. **G2b two reversal cases.**
   - **Original month open:** reverse in that month (dated its last day), so its P&L returns to zero.
   - **Original month closed:** post a compensating journal in an open month the user chooses; the closed month stays as it was, and reports show the correction where it lands.
   - Period and module locks are checked for the reversal date inside the transaction.
   - The existing `JournalReversal` is not reused as is (it ignores the date when the month is open and marks both journals `reversed`). A small depreciation-specific reversal writes the opposite lines with `reversal_of_id` and leaves the original journal posted.
3. **One active posting, full history.**
   - Posting rows become immutable history, with `reversed_at`, `reversal_journal_id` and a nullable generated `active_key` (asset and month when not reversed, else null) under a unique index. This replaces the old unique `(asset_id, month)`.
   - Preview and readiness read active rows only.
   - Reverse the latest active month first. Lock the asset and posting row, then atomically create the reversal, mark the row reversed, update balances and audit.
   - Original journals are never deleted.
4. **Tie-out by account.**
   - Group all relevant assets by accumulated account, aggregating across categories that share one account.
   - Show disposed assets and assets bought after the date separately.
   - Include chart opening balances where the account has one.
   - Split GL lines into depreciation-origin journals (`reference_type` asset_depreciation, or imported Zoho depreciation journals identified by description/source) and other entries of uncertain provenance, listed for review.
   - A non-zero difference blocks activation. A tick does not clear it: it needs a reconciliation note plus an approved adjustment journal (which the user posts), or the difference becomes zero.
   - "Last depreciation month" comes only from depreciation-origin journals.
5. **Frozen inputs.**
   - Each posting row stores cost, method inputs, schedule id, category, both accounts and the cost centre used.
   - Once an asset has an active posting, edits to cost, category, cost centre or depreciation terms that change posted months are refused. The user reverses back to the month first, or the change applies only from the next unposted month (Odoo "modify" style).
   - Deleting an asset or schedule with postings is refused.
   - Category accounts are validated by type: expense account for depreciation, a contra-asset or asset-category account for accumulated.
   - Tests cover the partial first month, final month and disposal month.
6. **No partial month.** A company-month posts in one transaction: preview is re-evaluated under locks, the month is checked open inside the transaction, and any failure rolls back the whole month. After posting, the expense lines by cost centre and the accumulated credits are checked against the trial balance.
7. **Activation proves continuity.**
   - Before switching on, confirm:
     - the release commit and migrations
     - the parsed allow-list under `config:cache`
     - every other switch effectively off
     - who holds the posting permission
     - category mapping
     - missing schedules or cost centres
     - disposals
     - opening balances
     - the last depreciation month
     - open periods
   - Freeze the approved start month and a tie-out snapshot.
   - After one month, reconcile by account and cost centre:
     - register movement against the new journals
     - closing accumulated balance against the register
     - no duplicate rows
     - no other company's figures changed
   - The runbook states that switching off stops new posts but does not undo existing journals.

### Extra tests
- Allow-list with cached config, with every other key off.
- Direct service and POST bypass.
- Reversal in an open month and in a closed month, out of order, and a double request.
- Concurrent post and reverse; repost after a reversal.
- A shared accumulated account; Zoho and chart opening balances.
- Disposed and deleted assets; cost, category or schedule edited after posting.
- Partial first, final and disposal months; a failure part way through the month rolls back all of it.
- Cross-company asset and account ids.
- Before and after report reconciliation.

### References
- Odoo 19 assets: https://www.odoo.com/documentation/19.0/applications/finance/accounting/vendor_bills/assets.html
- Zoho Books fixed assets: https://www.zoho.com/us/books/help/accountant/fixed-assets.html
These are workflow references only; neither sets our start month, reversal policy or opening balance.

## 7. Built locally (2026-12-27)
- G2a: `FINANCE_PROVISIONAL_ALLOW` (config `provisional.allow`, parsed to an array so `config:cache` keeps it). `ProvisionalFeatures::keyAllowed($key)` and `refuseKeySwitchOn($key, $on)`; `on($key)` checks that key only; no-argument `allowed()` still means the global lock.
- G2b: migration `2026_12_27_000005_add_depreciation_posting_history` (posting inputs, `reversed_at`, `reversal_journal_id`, `reversed_by`, `reversal_reason`, generated `active_key` unique; old unique (asset, month) dropped; permission `reverse-asset-depreciation`). Reversal in the month itself while open; a correcting journal on a chosen open date after a closed month; latest month first; originals stay posted. The 000205 rerun check accepts the new columns.
- Frozen inputs: each row stores schedule, cost, category, cost centre and both accounts. Cost, category, cost centre and schedule changes are refused while a month is posted; assets or schedules with postings are never deleted; the first month to post is frozen while anything is posted. Category accounts are checked by type (expense / asset).
- Whole month: one transaction with asset locks; a failure posts nothing.
- G2c: "Before you switch on" panel and Excel export: missing data, register vs ledger per accumulated account at the day before the start month (shared accounts aggregated, disposed assets shown, opening balance included), last month with depreciation already in the ledger (journals whose description names depreciation, ours excluded), other entries to review, and a month list. Any difference, a missing start month or an overlap blocks switching on and posting. Switching on records the start month and tie-out in the audit trail.
- Tests: DepreciationActivationTest (8) and DepreciationPostingTest (5): 13 tests, 172 assertions. Regression group 120 tests, 1507 assertions OK. tsc clean, build OK. 38 Arabic keys.
- Browser, locked (company 664): the panel shows, blocked until a first month is set; Excel downloads; no page errors.
- Not built: applying a cost or schedule change from the next unposted month (Odoo "modify"); for now the months must be reversed first.
