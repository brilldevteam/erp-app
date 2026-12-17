# Period lock (Shakir step 3, stage 5)

Status: version 2, changed after the review by Codex (section 10). All four parts are built and committed locally on `shakir-finance-phase1`, 2026-12-17. Not deployed; goes live together with stage 6.

## 1. Goal

After a month is closed, nothing can change its figures in the books. The owner can open it again, with a reason. Every closing and opening is recorded.

Shakir's list asks for a "Period open / close log" (monthly, Should). A log only means something when the month is really locked, so the lock is built with it.

Not in this stage: correcting an entry of a closed month (stage 6), year-end close (stays switched off), separate locks for sales, purchases or banks.

## 2. What the code does today

Checked on 2026-12-17.

- Nothing stops a posting in an old month. The forms accept any date.
- Every journal is created through the model `JournalEntry`. No code writes the journal table directly. Creators: `JournalService` (47 places), `JournalEntryController`, `ManualJournalEntryController`, `BalanceSheetService` (year-end close, switched off), `JournalEntryDefinition` (Excel import) and `ZohoJournalWriter`.
- Most automatic journals take the date of their document. Some take today: salary payment, retainer converted to an invoice, and every reversal.
- **A reversal changes the old month.** Reports count only journals with status `posted`. A reversal gets today's date, but the original and the reversal are both set to `reversed`, so the original disappears from its own month. This happens when an invoice or bill goes back to draft, when a POS sale is voided, and when a manual journal is reversed.
- Journals are deleted in two places besides drafts: when a stock transfer is deleted and when petty cash spending is taken back (`PettyCashLedger::reverse`). Both journals keep the date of their document.
- Account forms and imports can change the opening balance, normal balance, type and code of an account. The reports use all four for every month, so this changes closed months too.
- The Excel import of journals replaces the lines of a posted journal with a query that fires no model event.
- Deleting a payroll, or one payslip, with a paid salary removes the payslip but leaves its salary journal and bank transaction (`PayrollController::destroy` and `destroyEntry`).
- The command `RepairDoubleEntryReports` can change the date of a posted journal.
- Brill has posted journals from 2021-05-10 on, from the Zoho import.

## 3. The rule

One date for each company: **closed through** (the last day of a month). Every date up to and including it is closed.

- Months are closed in order, and opened again from the last one back. A balance sheet adds up all earlier months, so opening March while April stays closed would change April.
- Only a month that is over can be closed. An entry with today's date is therefore always possible.
- No company has a closed month at the start. Nothing changes for anyone until the first month is closed.

In a closed month these are refused, for everyone including the owner:

| Action | Refused when |
|---|---|
| Post a document or a journal | The journal date is closed |
| Change a posted journal (date, amount, lines) | The old or the new date is closed |
| Reverse, void, back to draft | The date of any original journal is closed |
| Delete a posted journal with its document | The journal date is closed |
| Change an opening balance, or create an account with one | Any month is closed |
| Change the normal balance, type or code of an account | The account has posted lines in a closed month |
| Change the category or code of an account type (the reports do not use its normal balance) | An account of that type has posted lines in a closed month |
| Excel import, Zoho tool, repair command | The same rules; the row or run is refused with the reason |

Still allowed: drafts with an old date (they count only when posted, and posting is refused), payments today for an old invoice, bank reconciliation, reports, and changes to names and addresses. A refused action changes nothing at all: its stock, bank, petty cash and document changes are in the same transaction as the journal and are undone with it.

Message to the user, for example: "October 2026 is closed. Choose a date in an open month, or ask the owner to open it again."

**Paid salaries, in every month, open or closed:** a paid payslip cannot be deleted, and neither can a payroll that has one. This is the rule posted expenses already have. The payslip is read again and locked inside the transaction, so it cannot be paid and deleted at the same moment. Message: "This payroll has paid salaries and cannot be deleted." Undoing a paid salary belongs to stage 6.

A late bill: the user enters today's date as the bill date and the supplier's date in the description or reference. The ERP does not change a date by itself.

## 4. How it is built

**Table** `accounting_period_locks`: `company_id` (unique), `closed_from` and `closed_through` (dates, empty when nothing is closed), timestamps. The migration adds a row for every company with journals. A company without a row gets one at its first posting or closing.

**`PeriodLock` service** in `packages/workdo/Account/src/Services`:

- `assertOpen(int $companyId, $date)` throws `PeriodClosedException` with the message above;
- `close(string $month)` and `reopen(string $month, string $reason)` for the company of the signed-in user. They take no company as input;
- `closedThrough(int $companyId)`.

**The guard has two layers.**

1. The model, so no posting method can be forgotten: `JournalEntry` and `JournalEntryItem` check on `saving` and `deleting`. `saving` also fires when nothing in the header changed; `updating` does not. The check looks at the old and the new status and date. Drafts pass. A new journal with status `reversed` passes, because the check that counts is the one on its original. The company comes from the journal, so imports and commands are covered.
2. An explicit `assertOpen` before every query that replaces or deletes the lines of a journal that can be posted: `JournalEntryDefinition::import`, `deleteStockTransferJournal` and `deletePettyCashExpenseJournal`.

A test searches the code for new queries of this kind and for direct writes to the journal tables, so a later one is noticed.

**Two requests at once.**

- A posting reads the lock row with a shared lock and keeps it until its transaction ends. Every posting of the installed modules already has a transaction. The payment callbacks without one belong to modules that are not installed. There the month is still checked, only a closing at the very same moment is not held back; refusing them would stop online payments.
- Closing and opening lock the row for update as the first statement of their transaction, then check, save and write the audit record. They lock nothing else. A posting may therefore hold its document first: closing never waits for a document, so the two cannot block each other in a circle.
- POS sales at the same time share the lock and do not wait for each other.

**Errors.** Most controllers already show the message of an exception. Each path is tried. `PeriodClosedException` also shows itself where the code around it does not: back with the message for screens, status 422 for JSON and the mobile API.

**Nothing half saved.** Postings already run in one transaction (stage 2), so a refusal leaves nothing behind. Emails go out after it. The `catch` blocks in `JournalService` (29) surround only the budget update after the journal, so they cannot hide the refusal. Part 2 tests this for each path.

## 5. The screen

Accounting > Period Closing.

- List of months with the status Open or Closed, the newest first, from the first journal of the company on.
- "Close month" on the oldest open month that is over. "Close all up to" for the start, because Brill has more than five years of history.
- Before closing, the screen shows what is unfinished in that period. These are warnings and the user confirms them: draft invoices, bills, expenses, revenues, payments and journals; bank accounts that have been reconciled before but not up to the end of the month. The confirmed warnings are stored in the audit record.
- A posted journal in the period that does not balance blocks the closing. The screen names the journals.
- "Open again" on the last closed month, with a reason of at least a few words.
- Log: who, when, which month, closed or opened, reason. It is stored in the audit trail as type `accounting_period`, and shown on the screen itself from there. No second log table. "Close all up to" writes one record for each month. The record is written in the same transaction as the lock.
- English and Arabic.

Permissions, given by migration to the company owner only: `view-accounting-periods`, `close-accounting-periods`, `reopen-accounting-periods`. The owner can give them to others under Roles. Closing and opening are separate, so an accountant can close without being able to open. The server checks each right, and the list, warnings and log show only the user's own company.

## 6. Parts, one local commit each

| Part | Work | Done when |
|---|---|---|
| 1 Base | Table, `PeriodLock`, both layers of the guard, exception, audit record. No screen | A test tries create, change, reverse and delete in an open and a closed month, also an import that changes only the lines; nothing changes for a company without a closed month |
| 2 All paths | Sales, purchases, payments, notes, returns, expenses, revenues, transfers, petty cash, payroll, POS sale, return and void, stock transfer, retainers, project payments, manual journals, imports, Zoho, repair command, mobile API, accounts and account types; the rule for paid salaries | Each path refused in a closed month with a clear message, books and stock unchanged. A paid payslip and its payroll cannot be deleted; an unpaid one still can |
| 3 Screen | Section 5 | Browser check in English and Arabic |
| 4 Check | Close and post at the same moment with two real connections, also the first closing of a company; another company's month; a user without the right; time of a POS sale, full smoke | All clean |

Part 2 uses the comparison of the books from `AuditAssertions`: send the request with a closed month, compare every table, expect no difference and no audit record.

## 7. Release

- Stages 5 and 6 go live together. Until stage 6 exists, the only way to correct a closed month is to open it again.
- Deploy needs the new migrations and `npm run build`.
- The Zoho import of a company must be finished before its first month is closed.

## 8. Defaults until Shakir answers

1. Only the owner closes and opens months.
2. A late bill goes into the open month.
3. A closed month can be opened again, with a reason.
4. Unfinished items give a warning and do not block the closing. An unbalanced journal does.

Each can change later without a rebuild: 1 is a permission, 4 is one condition.

## 9. Known limits

- The lock protects the books (journals). Reports that read documents as they are today, such as AR and AP aging, can still show a past date differently, because they use what is unpaid today.
- The asset register uses the purchase date, cost and depreciation of an asset as they are today. A depreciation record covers many months and posts no journal, so a date rule would stop the normal calculation. Changes are recorded, not refused.
- Recording or undoing an asset disposal is not refused. It posts no journal; the journal the accounts team posts for it is locked like any other.
- A bank reconciliation can be completed or undone for a closed month. It changes no figure in the books, and both are recorded.
- A person with direct database access can change anything.
- "Today" follows the time zone of the application, not of the company. Around midnight at the end of a month the two can differ.

## 10. Review by Codex, 2026-12-17

Each finding was checked in the code.

| Finding | Result |
|---|---|
| 1 The model guard misses queries on lines | Correct. The import can replace the lines of a posted journal without a change in the header. Second layer added |
| 2 Lock order and missing row | Partly. The row now exists before use and a transaction is required. Taking the period lock before the documents is not needed, because closing locks nothing but its own row |
| 3 Account type and normal balance | Correct. Added, also for account types, codes and imports |
| 4 Swallowed exceptions | Not the case. All 29 `catch` blocks in `JournalService` surround only the budget update. Kept as a test |
| 5 Refuse reversals | Agreed, it was already the rule. Wording made clear for several journals |
| 6 Scope beside the journals | Agreed. Journal workflows are undone as a whole; disposals and depreciation post nothing to the books and are known limits; reconciliation stays allowed |
| 7 Company and rights | Agreed. Added |
| 8 Block an unbalanced ledger | Agreed. Added |
