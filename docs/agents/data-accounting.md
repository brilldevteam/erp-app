# Data and Accounting

Live data fixes, imports and accounting numbers. History: `docs/log/data-correction-and-zoho-2026-10.md`.

## Rules for live data

- A production correction needs: approved source (client file or user OK), backup, dry run on `erp_live_copy` (inside a rolled-back transaction), affected-record count, after-check, and a log line.
- Prefer repeatable, guarded SQL/PHP scripts (checks by id + number + amount) over manual edits. Scripts for Brill Creations live in `E:\Doha Workplace\ERP Data Fixes\`.
- The user runs server scripts; there is no SSH from this PC. Give exact commands.
- Never import a typed `paid_amount`; derive paid/balance from payments and credit applications.
- Match document numbers exactly (`BRINV-000029` is not `INV-000029`).
- No real emails when adding users/customers: login off, `@import.local` placeholder email.

## Brill Creations (company 664)

- Zoho ledger 2021 -> Aug 2026 imported as `ZOHO-<txn>-<date>` journals (2026-10-20). All customer invoices/credit notes and vendor bills/credits match Zoho (2026-10-26).
- Open: duplicate customers check.

## Accounting facts

- Journals: `packages/workdo/Account` `JournalService`; POS COGS journal uses recipe cost.
- Bank accounts post to `bank_accounts.gl_account_id`; the form only offers GL 1000-1099.
- Petty cash ledger account: company setting `pettyCashAccountId`, fallback 1005.
- Companies missing accounts 1200 / 2000 get "Account with code ... not found" on transfers / debit notes.
