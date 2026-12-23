# HR Advanced: acceptance checklist (all 4 releases)

How to use: work top to bottom on a COPY of the database (or `erp_scratch`) with the DEMO workbooks only (`Nabco HR/STAFF_LIST_Demo.xlsx`, `Nabco_Forms_Demo.xlsx`). Never use real staff files on a dev PC. Tick each box only after you saw the result yourself. "Source" says which plan item it checks. Test accounts: one user per role (employee, direct superior, department head, HR officer, HR manager, payroll accountant, accounts, GM, IT manager).

## 0. Before you start
- [ ] Branch `hr-advanced-r4-2026-12-22`; `php artisan migrate` ran all HrAdvanced migrations (`2026_12_22_*` to `2026_12_28_*`); `npm run build` done; scheduler running (`hra:document-alerts`, `hra:approval-escalations`, `hra:loan-sync`, `hra:work-alerts`, `hra:exit-clearance`).
- [ ] The module is switched on for the test company (document types, permissions, approval chains, form templates are seeded).
- [ ] Test run on scratch: `DB_DATABASE=erp_scratch php vendor/bin/phpunit -c phpunit.smoke.xml -d memory_limit=1G --filter HrAdvanced` is green.
- [ ] Settings that HR must confirm are filled in (section 9), not left as placeholders.

## 1. Import of the demo workbook (Requirements section 12, plan section 13 box 1)
- [ ] Staff import dry run on `Master List` lists errors and saves nothing; the real run saves everything or nothing.
- [ ] Result: 60 active employees; `Cancelled` import gives 45 ex-employees.
- [ ] Spelling variants of status and exit type are mapped to the fixed lists (7 spellings of cancelled, 3 of change sponsor).
- [ ] Leave import: leave days by type equal the Excel sheets (On Leave, sick, local, absences, maternity/pilgrimage, unpaid).
- [ ] Loan import: loan count and balance per employee equal the `Loans Record` sheet (35 loans in the demo).
- [ ] Re-import changes nothing (idempotent); dry run reports missing employee, unknown master, bad date, duplicate, salary not equal to parts.

## 2. HR control center (box 2)
- [ ] Headcount tiles show 60 total, 49 working, 7 on leave, 3 under termination, 1 absconded.
- [ ] Document bands (expired, 30, 31-60, 61-90) equal the demo CONTROL CENTER sheet for QID, passport, work permit, health card, licence, health certificate.
- [ ] Every tile opens the list behind it; every list filters by establishment, location, department, nationality, grade and exports to Excel and PDF (HR manager only).
- [ ] Missing core documents, leave monitor, pending approvals, open exits, loans, passport custody tiles show correct numbers.

## 3. Employee master and documents (Release 1)
- [ ] All 62 fields exist; age, years of service, total salary, days to renew, increment amount and % are calculated, not typed.
- [ ] Only the 6 fixed statuses can be picked.
- [ ] A renewal makes a new version and keeps the old one; passport custody moves are logged with who handed over and received.
- [ ] Alerts arrive at 90, 60, 30 days and on expiry day (HR); employee and manager get the 30-day alert; each alert lists renewal steps.
- [ ] QID, passport, IBAN, salary are masked for a user without `view-hra-sensitive-data`; every change shows in the audit log (who, when, old, new).
- [ ] A user limited to one establishment cannot see another establishment's staff.
- [ ] An employee cannot open another employee's data (try the URL by hand).

## 4. Leave (Release 2)
- [ ] All 10 leave types work on one ledger: opening, accrued, taken, adjusted, closing, every change traceable.
- [ ] Annual leave: handover-to confirms on screen, ticket option, destination, HR section filled by the system, conditions and undertaking in English and Arabic.
- [ ] Emergency leave: max 10 days, extra days from annual balance, once a year.
- [ ] Leave is blocked when QID or passport expires during the leave, unless HR overrides with a reason.
- [ ] Approved annual leave updates balance, On Leave list and last leave date.
- [ ] Re-joining: delay days = actual return - approved end - 1; items handed back are confirmed; delay days go to payroll as unpaid or to annual balance; status returns to Working.
- [ ] Alerts: due back within 14 days, overdue, leave overlapping document expiry; department calendar works.

## 5. Approvals and forms (Release 3)
- [ ] Each of the 11 forms fills every lookup for any employee number with no blank, #N/A or #REF!.
- [ ] A form cannot be submitted with a required field empty; request numbers and 7 statuses work.
- [ ] Each chain follows the placeholder order; sequence, parallel checklists, conditions (GM only above the limit) work.
- [ ] Approve, reject and return with comment; returned form keeps all comments.
- [ ] Delegation to a deputy for a date range works; escalation after 2 working days reminds, then goes to the next level.
- [ ] Signing records name, role, date, time, IP/device and signature image; a signed section locks; stored hash is checked (tamper test: change data in the database, approve, expect refusal).
- [ ] Print A4 and PDF: logo, format box (format no., issue date, revision), English and Arabic side by side, all signatures, comments, QR code, "page x of y", conditions on page 2.
- [ ] Blank print, bulk download (PDF or ZIP, max 50), form designer with revisions (old forms keep their revision).
- [ ] Sick-leave comments show "Hidden" without `view-hra-sensitive-data`.
- [ ] After the last signature the form goes to its distribution list and is filed in the employee documents.
- [ ] Approval inbox on web and 390px mobile with one-tap approve.

## 6. Loans (Release 4)
- [ ] Loan form shows years of service, basic salary, end-of-service estimate (basic / 30 x 21 x years), open loan balance, loans of the last 2 years.
- [ ] GM sets the approved amount (can differ from the asked amount); final approval creates the loan and instalments (start month = month after approval unless set).
- [ ] Each payroll run deducts the instalment once and marks it paid; the loan closes at zero balance; running payroll twice does not double-deduct.
- [ ] Skip or reschedule a month, early settlement (payroll and cash), write-off: each needs the right permission, a reason, and is logged.
- [ ] Limits (maximum amount, maximum instalments, one open loan, minimum service) refuse or warn as set; override needs `override-hra-loan-limits`.
- [ ] Balance appears on the employee profile and in the loan form lookup; masked as `****` without the sensitive-data permission.
- [ ] Import of the `Loans Record` sheet matches balances.

## 7. Exit and final settlement (Release 4)
- [ ] One exit case from request to close; the 7 exit types and 2 residence outcomes only.
- [ ] Approval chain: department head, HR supervisor, HR manager, GM; clearance opens at least 7 days before the last working day; each department has 3 days; overdue items alert.
- [ ] Clearance items per department with Returned Yes/No, Damaged, Missing, N/A, notes and a charge value.
- [ ] Final settlement: salary to last day (information), unused leave payout from the ledger, end of service, ticket, additions, less loan balance, charges, deductions; negative net becomes deductions only.
- [ ] Settlement summary page, print and PDF in both languages; Accounts approves; posting creates payroll items once; the employee status and documents update.
- [ ] Loan lines that no longer match (balance changed) block submit and post with "recalculate".
- [ ] Submitting before the clearance form is approved needs `override-hra-exit-close` and a reason (reason field on the settlement page); without the permission the server message shows.
- [ ] Close: status Cancelled or Transferred, passport custody closed, login disabled, sessions and tokens revoked, record kept (never deleted).
- [ ] Absconded: mark with a date, pay frozen in the payroll run, report-to-authorities task created, case stays open until HR closes it; "found" reverses it.
- [ ] Payroll: joiner and leaver months are pro rata; undertime uses the hours-per-day setting; payroll cannot close while approved HR items are unposted.

## 8. Reports, alerts, security (Release 4 and plan section 10)
- [ ] The 8 standard reports and the employee lookup (by number, name, QID, passport) work; Excel and PDF export need the export permission.
- [ ] Alerts: documents, due back tomorrow, not returned, approval waiting over 2 days, clearance late, contract end in 30 days.
- [ ] Two-step sign-in is switched on for HR, payroll and GM roles (platform setting, check it).
- [ ] Every form view, signature, print and download is in the log.
- [ ] Arabic: every screen and form right to left, no English leftovers, dates DD/MM/YYYY, amounts in QAR; dark mode readable; 390px mobile has no sideways scrolling.
- [ ] A native Arabic speaker has read the new strings (see the list of drafted terms: loan, settlement, clearance, instalment).

## 9. Values HR must confirm (all editable company data)
- [ ] Leave policy per grade and establishment (paid days, entitlement, accrual, ticket rules).
- [ ] Approvers and escalation targets for every chain, including the `final_settlement` chain.
- [ ] Approval limits (GM threshold for loans and long leave).
- [ ] Loan limits and rules; end-of-service rules beyond the legal minimum; clearance days; undertime hours per day.
- [ ] Form format numbers, issue and revision dates for each of the 11 forms.

## 10. Known gaps found by the audit on 2026-12-22 (re-test each after it is closed)
Demo import run on `erp_scratch` (throwaway company, deleted afterwards):
- [x] Duplicate emails in the demo file: now a warning, the later row gets a placeholder login (fixed 2026-12-22).
- [x] Ex-staff import: the `Cancelled` sheet is imported with the staff file (option "Include the ex-staff sheet"), then the exit import creates the 45 closed cases (fixed 2026-12-22).
- [x] Control center, dashboard, documents list, renewals, document alerts and passport custody count current staff only (fixed). Re-run on the demo file: 60 total, 49/7/3/1, QID expired 5, due 30 days 8, 45 exit cases, 35 loans, balance 700, leave days equal Excel.
- [ ] Half days are rounded up on `leave_applications.total_days` (Hrm table). HR Advanced reports read the exact ledger; only Hrm payroll reads the rounded figure (Hrm code, not changed).
- [ ] Passport location "NABCO" (company) is not a known holder; 7 rows are recorded as "other".
Built after the audit (re-test; payroll cannot be completed/paid while approved HR items are unposted): scan watermark, alert e-mail, ticket allowance and salary change posted to payroll.
- [ ] Scan download shows user name and time on every page/image; a non-PDF/image needs the original-scan permission.
- [ ] Alert e-mail: master switch off sends nothing; test email arrives; document and approval alerts arrive once.
- [ ] Annual leave with ticket allowance: one payroll item, paid with the chosen timing; salary increment mid-month gives the right adjustment.
Not built (from the plan text): "customers with open orders" clearance lookup, two-step sign-in enforced for HR/payroll/GM roles (platform has the 2FA package; enforcement not checked), real-phone check of the approval inbox.

## 11. Scans encrypted at rest (built 2026-12-22)
- [ ] After migrating, `php artisan hra:scans-encrypt --dry-run` shows the number of plain files; `php artisan hra:scans-encrypt` converts them; running it again shows `Encrypted now: 0`.
- [ ] `php artisan hra:scans-encrypt --verify` ends with `failed: 0`.
- [ ] Upload a QID scan: open the file in `storage/app/private/hr-advanced/<company>/documents/` with a text editor: it starts with `HRAENC01` and is unreadable. Download it in the app: it still opens, watermarked with your name.
- [ ] A medical certificate, a handover note, a stored signature and a finished form/settlement PDF are encrypted the same way, and still show/download.
- [ ] Damage one stored file (change a byte): the download shows an error message instead of a broken file.
- [ ] The key is written down apart from the database backup (`APP_KEY`, or `HR_ADVANCED_SCAN_KEY` if you set one).

## 12. Push notifications
- [ ] Alert settings: switch on "Send alerts as push notifications"; on the Alerts page press Turn on, allow the browser prompt, press Send a test: a notification appears (HTTPS or localhost; on iPhone add the site to the Home Screen first).
- [ ] Switch it off for a kind (e.g. contract ending): that alert is not pushed. Turn the device off: no more notifications.
- [ ] The notification text has no salary, loan or document numbers; tapping it opens the alerts page inside this site.
- [ ] Arabic user gets Arabic text; 390px and dark mode look right.

## 13. Probation-end alert (built 2026-12-23)
- [ ] Settings > Probation: set the probation length (months) and alert days; leave months blank to alert only employees with their own date.
- [ ] Employee form (salary section): set a probation end date; after `php artisan hra:work-alerts` HR and the direct superior get one alert on the Alerts page, once per end date; a changed date alerts again.
- [ ] Employees who left (cancelled/transferred) and dates outside the window give no alert. Alert settings page has a Probation ending e-mail/push switch.
