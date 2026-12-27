# G3 plan: payroll cost with gratuity, pension and WPS (Shakir #52)

Status: plan, waiting for the Codex review. Local only; nothing built yet. Branch `shakir-finance-phase2`.

## 1. What Shakir asked and what exists

Shakir #52: payroll cost by department, including pension, end-of-service gratuity and the WPS salary file.

Already built (phase 1 and 2, switched off where provisional):

| Piece | Where | What it does today |
|---|---|---|
| Payroll cost by department report | `FinanceReports` `payroll-cost-by-department` | Subtotals of payslips by department. |
| Gratuity preview (S5) | `DoubleEntry/Services/GratuityPreview.php` | Configurable days per year, daily divisor (30 or 365), minimum years, partial years, employment types. No journal. |
| Pension preview (S6) | `DoubleEntry/Services/PensionPreview.php` | Configurable nationalities, employee and employer rates. No salary caps. No journal. |
| WPS reconciliation (S7) | `DoubleEntry/Services/WpsReconciliation.php` | Flags missing QID and bank details and compares net pay with bank payments. No file. |
| Salary payment journal | `Account/Services/JournalService::createPayrollJournal` | Dr 5200 net pay, Cr bank, dated `now()`, no department or cost centre. Gross pay, deductions and loans never reach the ledger. |

Data: the local copy has 0 payroll entries, so every test uses its own fixtures. Employees already hold
`department_id`, `employment_type`, `nationality_code`, `qid_number`, `bank_name`, `account_number`,
`bank_identifier_code`, `account_holder_name`.

What is missing: the payroll cost does not reach the ledger in full, gratuity and pension are never accrued, and no
WPS file can be produced.

## 2. Approach (Odoo/Zoho as the workflow reference, our rules configurable)

The user decided not to wait for Shakir: follow the Odoo and Zoho workflow and make every legal value a company
setting. Nothing is assumed as Qatar law in code. A value that is not set shows as Unknown and blocks posting.

Odoo payroll posts one journal per payslip batch from salary rules (gross to expense, deductions and net to payable
accounts) and keeps provisions for end-of-service as separate rules. Zoho Payroll is not available for Qatar; its
general pattern (pay run journal, then payment) is used only as a comparison. Codex to confirm with exact links.

## 3. Stages

### G3a. Full payroll journal (switch `payroll_gross_posting`, off)

- When a payslip is paid and the switch is on, post the **accrual** first and the payment second, in one transaction:
  - Accrual, dated the payroll pay date: Dr salary expense (gross pay, by employee department's cost centre),
    Cr deductions payable (each deduction type to its mapped account), Cr employee loans receivable (loan
    repayments), Cr salaries payable (net pay).
  - Payment: Dr salaries payable, Cr bank (net pay).
- Switch off: the current Dr 5200 / Cr bank journal is unchanged, byte for byte.
- Accounts: a settings page maps salary expense, salaries payable, loan receivable and each deduction type. Missing
  mapping blocks the switch.
- Cost centre: a new department-to-cost-centre map (`department_cost_centres`), optional. Unmapped departments post
  without a centre and show in a warning list.
- Balance check: gross minus deductions minus loans must equal net pay to the cent; otherwise refuse with the payslip
  named.
- Revert: cancelling a paid payslip reverses both journals (existing reversal service), period lock respected.

### G3b. Monthly gratuity accrual (switch `gratuity_accrual_posting`, off)

- Uses the S5 settings unchanged as the formula.
- Month-end run per company: for each employee in scope, target provision = gratuity preview amount at month end;
  journal amount = target minus the provision already posted for that employee (delta method). Positive: Dr gratuity
  expense (department cost centre), Cr gratuity provision. Negative (salary cut, leaver): the reverse.
- Leavers: final settlement is outside scope; the run shows them and stops accruing after the leaving date.
- One active run per company and month (`gratuity_accrual_runs`, `gratuity_accrual_lines` per employee, unique active
  key like G2). Reverse the latest month first. Closed months: correcting journal in an open month.
- Unknown salary basis or service dates: employee excluded and listed, never valued at zero.

### G3c. Pension accrual (switch `pension_accrual_posting`, off)

- Adds two settings to S6: salary cap per month (total) and housing allowance cap. Empty means "no cap set": posting
  is blocked until the user enters the cap or ticks "no cap applies".
- Employee share: added as a deduction on the payslip by G3a's journal (Cr pension payable). Not posted when G3a is off.
- Employer share: monthly run like G3b (Dr pension expense by cost centre, Cr pension payable), one active run per
  month, reversible.
- Payment to the pension authority: an ordinary bill or payment against pension payable; no new screen.

### G3d. WPS salary information file (switch `wps_file_export`, off)

- Export a SIF file for one paid payroll from the S7 page.
- Format: a configurable template (company setting): employer establishment ID, payer bank short name, file version,
  header and line field order, separator, date formats. The built-in template follows the Qatar WPS SIF layout as
  published by the Ministry and banks (Codex to cite); the user must confirm it with their bank before first use.
- Refuses when any line lacks QID, bank code or account/IBAN, or when net pay differs from the payroll; lists the
  employees instead.
- Bank numbers leave the server only in this file, only for users with `export-wps-file`, and each export is audited
  (who, when, payroll, row count, file hash). Nothing is sent to a bank automatically.

## 4. Locks, permissions, migrations

- All four switches are provisional keys: blocked by `FINANCE_PROVISIONAL_FEATURES` and allowed one by one with
  `FINANCE_PROVISIONAL_ALLOW`.
- Permissions: `manage-payroll-posting`, `post-gratuity-accrual`, `post-pension-accrual`, `export-wps-file`.
- Migrations (all additive, guarded like phase 2): `department_cost_centres`, payroll account map settings (company
  settings, no table), `gratuity_accrual_runs` + lines, `pension_accrual_runs` + lines, `wps_exports` audit table.

## 5. Tests

Gross journal balance with allowances, deductions and loans; switch off unchanged journal; cost centre by department
and unmapped department; payslip cancel reversal in open and closed month; gratuity delta over three months with a
salary rise and a cut; leaver; Unknown basis excluded; reverse latest first; pension caps and no-cap tick; employee
share only with G3a on; SIF refused on missing data; SIF content and totals; bank numbers absent from every report;
permission and company isolation on every route; server lock and allow-list per key; Arabic; screen, print and Excel
parity of the run pages.

## 6. Estimate

About 6 to 7 hours of build and tests, plus the regression group and full smoke suite (about 1 hour). Everything stays
switched off; live untouched.

## 7. Open points for the review

1. Is the two-journal (accrual then payment) design right, or should the paid payslip post one combined journal?
2. Delta method for gratuity: per employee or per company total?
3. Pension caps: monthly cap on basic plus housing, or on total pay?
4. SIF template: exact header and record fields and the current version.

## 8. Codex review folded in (2026-12-27)

Verdict: revise before building. Two journals stay. Changes adopted:

1. **G3a scope and atomicity.** Applies only to payslips still unpaid and with a pay date on or after an approved
   start month (setting `payroll_posting_start`). Paid payslips are never re-posted. Paying a slip with the switch on
   writes the accrual journal, the payment journal, the bank transaction, the paid status and the audit in one
   transaction, each with its own reference (`payroll_accrual`, `payroll`). Accrual date = payroll period end (pay
   date when no period end); payment date = the payment day. Both months must be open. The switch-off path,
   including `UpdateBudgetSpending`, is unchanged.
2. **Balance from stored totals.** gross = basic + allowances + overtime - attendance/leave deductions, net = gross -
   total_deductions - total_loans (PayrollCalculationService). Each JSON breakdown must sum to its stored total to the
   cent; null, stale or unmapped components refuse posting with the payslip named. Deductions map by deduction type
   ID, not name; loans to one loan receivable account. Account types are checked (expense, liability, receivable)
   and must belong to the company. Department and cost centre are snapshot on the payslip at posting
   (`payroll_entries.posted_department_id`, `posted_cost_centre_id`). Unmapped department posts without a centre and
   is listed.
3. **Correction, not cancel.** Paid payslips are not cancelled in G3. A correction workflow (reverse both journals and
   the bank record, open month in place, closed month by compensating entries) is a later stage, not part of this
   build. G3a refuses nothing new for existing slips.
4. **Gratuity per employee with a baseline.** Each employee has a stored provision balance: an approved opening
   balance (entered per employee, default empty = Unknown) plus posted run lines. Run target = preview amount at
   month end; line = target - balance. Unknown opening, salary or service dates block that employee; the run shows
   as partial and posts only when the user confirms the blocked list. Leavers stop accruing; their provision is not
   released automatically. Each line snapshots formula settings and source values. Latest active run reversed first;
   closed month reversed by a compensating journal in an open month.
5. **Pension from the payslip.** Settings become versioned: base (basic, basic + housing, total), cap on that base,
   eligibility by nationality. The employee share is snapshot on the payslip (`payroll_entries.pension_employee`) by
   G3a and credited to pension payable there. The employer-share run uses the same base snapshot per paid payslip,
   one line per payslip, idempotent. Paying the authority must debit pension payable (journal or bill line to that
   account), never expense again.
6. **WPS SIF fixed schema.** Built-in template = the published Qatar SIF layout (2 header rows, a record header,
   11 header fields, 22 record fields; CBQ WPS file format). Versioned, not reorderable. Requires payer EID, payer
   IBAN, payer bank short name (company settings), salary month YYYYMM, totals; per employee QID or visa ID
   (new nullable `employees.visa_id`), bank short name (new nullable `employees.wps_bank_code`), account or IBAN,
   working days, net, basic, overtime, extra income, deductions with a reason code when nonzero (deduction type
   `wps_reason_code`). Missing or malformed values refuse the export. Unsafe text (leading = + - @, tab, CR) is
   refused, not altered. Raw numbers never in reports, audit or logs; audit keeps user, payroll, rows, total and
   SHA-256 of the file. Before live use the company must check against its bank's accepted version and sample.
7. **Locks.** Every route, service entry and export checks its own key with `ProvisionalFeatures::on($key)` and
   switches use `refuseKeySwitchOn`. Separate permissions: posting, run reversal, settings, WPS export (WPS export
   also needs manage-payrolls and employee access). Migrations guarded, additive, unique active keys, rollback
   refuses once rows exist. Live paid payslips are audited before a start month is chosen; nothing is backfilled.
8. **Tests added to section 5:** every item listed by the review (malformed JSON, unmapped account, two dates with a
   closed month, duplicate click, bank failure rollback, existing paid slips untouched, department transfer snapshot,
   gratuity opening/leaver/salary change, pension cap boundaries and employee/employer tie, SIF golden file, visa ID
   alternative, deduction reason, CSV injection, raw-number leakage, cross-company IDs, direct routes locked, export
   audit hash).

Odoo 19 maps salary rules to accounts and separates journal creation from payment (Saudi localisation); Zoho Payroll
splits payroll expense and liabilities from wage payment. Odoo has UAE EOS and WPS but **no Qatar localisation**;
neither UAE nor Saudi rules are used as Qatar defaults.

Build order: G3a, G3b, G3c, G3d. Payslip correction workflow deferred (section 8.3).

## 9. Build result (2026-12-27, local only)

Built on `shakir-finance-phase2`, all four switches off by default and each behind its own server lock key (`payroll_gross_posting`, `gratuity_accrual_posting`, `pension_accrual_posting`, `wps_file_export`).

- G3a full payroll journal: `PayrollPosting` plus a guarded branch in `JournalService::createPayrollJournal`. For an unpaid payslip in or after the chosen start month it posts an accrual journal on the payroll period end (Dr salary expense gross, with the department's cost centre; Cr each deduction type's account, employee loans, salaries payable net) and a payment journal (Dr salaries payable, Cr bank), inside the existing pay transaction with the bank record. Gross, net and every breakdown must match the stored totals to the cent and every deduction must map to one deduction type with an account; otherwise payment is refused and nothing is written. The department and centre are stored on the payslip. Switch off, before the start month, or server lock closed: the old single journal is unchanged.
- G3b gratuity and G3c employer pension: `PayrollAccruals`, one journal per company and month. Gratuity posts per employee the change between the approved formula's target and the opening provision plus earlier active runs; an employee without an approved opening provision, or with Unknown data, is blocked and the run needs an explicit confirm. Pension uses paid payslips in the month, the chosen base (basic, basic plus housing, or gross), the cap (or an explicit no-cap) and the employer rate, once per payslip. Months post in order and reverse latest first; a closed month gets a correcting journal on an open date. The employee share is an HRM deduction type mapped to the pension payable account, so it posts through G3a rather than a new payslip column.
- G3d WPS file: `WpsSif` builds the published Qatar SIF CSV (11 header fields, 22 record fields, CRLF, `SIF_<EID>_<BANK>_<YYYYMMDD>_<HHMM>.csv`). It refuses the whole file and lists every problem: QID 11 digits or a visa ID, name, bank short name, account (IBAN when the bank differs from the payer), net = basic + extra - deductions, reason codes for deductions, loans and leave, formula text. Each export is audited with its SHA-256 and record count, never the file or bank numbers. Needs `export-wps-file`, `manage-payrolls` and access to all employees.
- Page: Accounting > Payroll Posting (`manage-payroll-posting`). Migration `2026_12_28_000001_create_payroll_posting_tables` (adds payslip snapshot columns, employee `visa_id` and `wps_bank_code`, four tables, four permissions; rollback refuses once rows exist).

Defect found while testing and fixed: the per-employee WPS checks used a PHP arrow function, which copies the problem list, so employee problems were never reported. It is now a closure by reference, and a test proves a bad file is refused.

Security review fix: pension preview and posting now need the right to see all employees, like gratuity, so a user limited to some employees cannot see salary-based amounts for everyone.

Tests: `tests/Smoke/PayrollPostingTest.php`, 12 tests, 104 assertions, OK. Regression group (payroll, gratuity, pension, WPS, locks, depreciation, migration guards, HRM, employees): 126 tests, 1886 assertions, OK. Full safe smoke suite: 1063 tests, 22386 assertions, 2 skipped, OK. tsc and build OK. Browser, locked state: the page loads with all four switches Off and the server-lock message, a Switch on click is refused and nothing is saved, no bank numbers on the page. Not done here: the correction workflow for a paid payslip (deferred, section 8), and activation, which needs the accounts team's approval of accounts, opening provisions, the pension base and cap, and the bank's accepted SIF version and sample file.
