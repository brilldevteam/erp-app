# Accounting

Code: `packages/workdo/Account/src/`, `packages/workdo/DoubleEntry/`, `packages/workdo/PettyCashManagement/`.

- Journals are created by listeners through `JournalService`; payments clear through `BankTransactionsService`.
- Bank account -> GL account link `bank_accounts.gl_account_id` (form offers 1000-1099 only). A payment fails if the bank account has no GL link.
- Reports read journal lines (books). Some dashboard cards read running totals instead (known gap).
- Overdue documents: customer payments accept them; check vendor side and aging reports before relying on status filters.
- Petty cash: fund approval debits the bank and posts a journal in one transaction; only drafts can be approved; approver = signed-in user. Ledger account setting `pettyCashAccountId` (fallback 1005).
- Stock transfer create/delete runs stock + journal in one transaction; needs account 1200.
- Document and journal numbers go past 999 / 1000 correctly (fixed Nov 2026).
- `bank_accounts.account_type` is mixed: old rows store 0-3 (checking/savings/credit/loan), newer rows store text (checking, savings, cash). Filters must match both.
- Do NOT use Year-End Close: it can double balances (see docs/log/workdo-update-8.7.md, addon 8).
- Ledger Summary `?view=journals` makes draft journals; a draft counts in the books only once posted. Same permissions as Journal Entries.
- Delete rule (CEO, Dec 2026): only draft documents can be deleted (sales invoices, bills, notes, returns, expenses, revenues, retainers, quotations; payments only while pending). Year-End Close is switched off (`YEAR_END_CLOSE_ENABLED`) because WorkDo's version can double balances and run twice.
- Petty cash approvals: no self-approval for staff (owner may), approved amount <= requested; imported petty cash history (no `petty_cash_expense` journal) cannot be deleted from the Petty Cash menu, correct it with a journal; deleting newer spending carries the money forward to later funds (`PettyCashLedger::reverse`).
- Manual journals (Dec 2026): posted ones are never deleted; Reverse (`account.journal-entries.reverse`, permission `reverse-journal-entries`) creates a mirrored journal and marks both `reversed`, so reports (posted only) drop both.
- Bulk petty cash requests (Dec 2026, Sithari #5): Petty Cash Requests > Bulk Request, one requester, up to 50 lines (date, category, amount, description, files per line; table `petty_cash_request_lines`). Statuses add 3 Draft and 4 Returned. Approved as a whole claim (`.../bulk/{id}/decide`: approve, reject, return with a reason); approval checks every line's category account and the fund balance, then posts one `petty_cash_expense` journal per line (`petty_cash_expenses.request_line_id` is unique, so a line cannot post twice). Transaction number = request number + `-01`, `-02`. Documents of a bulk request live on its lines only. Document changes and request deletes lock the request and check status and rights again inside the transaction (fund rows are locked when spending is reversed). The old single request stays.
- Menus (Dec 2026): Accounting Reports moved from Accounting to the top Reports group (same route). HRM Reports (Attendance, Payroll, Leave) sits under Reports when Smart Reports is on for the company. Menu items can carry `module` to show only when that add-on is active.
- Several Ledgers to Excel (General Ledger page, permission `print-general-ledger`): up to 50 accounts and 20,000 posted lines per file; Summary sheet + one sheet per ledger; text cells are written as text (no formulas).
- Fixed Asset Register (Reports > Fixed Asset Register, `assets.fixed-asset-register.*`): NBV as at a date. Straight line rolls the saved accumulated figure by 1/12 of the yearly charge per month end; declining balance and sum of years use their yearly schedule from the start month. The GL check (accounts named like 'accumulated dep' / 'acc. dep') shows the gap and is shown only to users who see every asset. Assets now have a supplier (vendor) and a purchase voucher number.
- Amounts in the company's own currency show the company symbol (`getCurrencySymbolForCode`); AI Agent chat answers use the company symbol, greet, and answer how-to questions with the text of `config/ai_agent_help.php` notes only (no AI wording; notes filtered by active modules and the user's permissions, picked by keywords).
