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
