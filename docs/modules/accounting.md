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
- Finance reports (Reports > Finance Reports, Dec 2026): registry `packages/workdo/DoubleEntry/src/Services/FinanceReports/FinanceReportRegistry.php`; each report returns columns/rows/summary/notes so one page, print view and Excel serve all. Add a report = one method + one registry line. Ledger maths in `LedgerHelper` (signs like the Trial Balance: + debit, - credit, master opening balance added, posted journals only). Account groups come from account type/category (CA, FA, CL, LTL, COGS...), with code ranges as fallback. Cash = asset accounts linked to a bank account or coded 1000-1099.
- Control accounts used by reconciliations: AR 1100, AP 2000, Inventory 1200. Journal lines carry no customer/vendor (`journal_entry_items.contact_id` empty), so reconciliations compare totals, not per party.
- Zoho-linked bank records can point at payables or a credit card (e.g. Brill 2010, 2050); Cash Position lists them separately and does not count them as cash.
- Delete rule (CEO, Dec 2026): only draft documents can be deleted (sales invoices, bills, notes, returns, expenses, revenues, retainers, quotations; payments only while pending). Year-End Close is switched off (`YEAR_END_CLOSE_ENABLED`) because WorkDo's version can double balances and run twice.
- Petty cash approvals: no self-approval for staff (owner may), approved amount <= requested; imported petty cash history (no `petty_cash_expense` journal) cannot be deleted from the Petty Cash menu, correct it with a journal; deleting newer spending carries the money forward to later funds (`PettyCashLedger::reverse`).
- Manual journals (Dec 2026): posted ones are never deleted; Reverse (`account.journal-entries.reverse`, permission `reverse-journal-entries`) creates a mirrored journal and marks both `reversed`, so reports (posted only) drop both.
