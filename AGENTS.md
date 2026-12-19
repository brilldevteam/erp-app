# ERP Agent Hub (Project Manager)

Every AI agent (Claude, Codex) and developer working in this repository reads this file first. It is the project manager: it says who does what, what is claimed right now, and which file to read next. Keep it short. Detail lives in the role and module files below.

## Primary Rule

Do not assume another agent's work is absent just because it is not on the current branch. Check this file, `git status`, the current branch and recent commits before starting. Never overwrite, revert, reformat or delete another agent's changes without the user's approval.

## Start of every session

1. Read this file.
2. Run `git status --short`, `git branch --show-current`, `git log -5 --oneline`.
3. Pick the role(s) for the task from the routing table and read those role files.
4. Read the module file(s) for the area you will touch (`docs/modules/`).
5. Read the top of the current month log (`docs/log/YYYY-MM.md`) for recent work.
6. Claim the files/area in "Current Claims" before editing shared code.

## Routing: which role file to read

| Task | Read |
| --- | --- |
| Any code change | `docs/agents/developer.md` + `docs/agents/architect.md` |
| New page, layout, styling, wording | `docs/agents/ui-ux-designer.md` |
| Testing locally or on live, demo checks | `docs/agents/qa-tester.md` |
| Secrets, permissions, tenant isolation, audits | `docs/agents/security-officer.md` (Codex owns) |
| Live data fixes, imports, Zoho, accounting numbers | `docs/agents/data-accounting.md` |
| Commit, push, deploy, server | `docs/agents/release-devops.md` |
| Demo accounts, client messages, client data | `docs/agents/client-demo.md` |

A normal feature goes: developer (+ designer for UI) -> QA locally -> user approves -> release -> QA on live -> log.

## Module knowledge

`docs/modules/` holds how each part of the system works (rules, tables, gotchas). Index: `docs/modules/README.md`.

## Workstreams

| Track | Owner | Status |
| --- | --- | --- |
| Features, fixes, demo checks, live data | Claude | Active on `country-dropdown-2026-12-04` |
| Security hardening | Codex | Active; see `docs/agents/security-officer.md` |
| Data correction / Zoho import | Claude (data), Codex (app foundation) | Customer + vendor data matched to Zoho (Oct 2026); history in `docs/log/data-correction-and-zoho-2026-10.md` |

## Current Claims

Before editing a shared file, add a row. Mark it `Released` when committed and handed off; move old rows to `docs/log/claims-archive.md`.

| Owner | Branch | Files or area claimed | Started | Status |
| --- | --- | --- | --- | --- |
| Claude | `sithari-review-2026-12` (pushed 2026-12-15) | Sithari review list: Home tiles check, HRM + accounting report menus (Account/DoubleEntry/SmartReports `menus/company-menu.ts`), QAR display + `app/Services/AIAgentService.php`, DoubleEntry `ReportController` + `GeneralLedger.tsx` multi-ledger Excel, Assets supplier/voucher + Fixed Asset Register, PettyCashManagement bulk requests + `Account/Listeners/CreatePettyCashExpenseListener.php`, tests | 2026-12-14 | Pushed; live since 2026-12-15 |
| Claude | `shakir-finance-phase1` (local only) | Finance reports Phase 1: DoubleEntry `Services/FinanceReports/`, `FinanceReportController.php`, finance routes, `Reports/Index.tsx` tab, `FinanceReportsTest.php` | 2026-12-13 | Active - steps 1 and 2 (Parts A+B, also Bank Reconciliation in Account and Dispose in Assets) done locally; Part C waits for Shakir; step 3 (audit trail, period lock) stages 1-5 of 7 done, all 7 stages done locally (2026-12-19); step 4 cost centres (plan `docs/plans/cost-centres-step-4-plan.md`, reviewed by Codex) stage 1 of 4 done locally (2026-12-19); not deployed; step 5 later, one new branch at the end |
| Claude | `sithari-review-2026-12` (pushed 2026-12-15) | CEO review decisions: Sales/PurchaseInvoiceController destroy, DoubleEntry BalanceSheet year-end close, Timesheet controller + Index.tsx, PettyCashManagement ledger/request/reimbursement controllers, NoticeBoard controller + Edit/Index.tsx, Pos discount trait/controller/request/Create.tsx + permission migration, Account JournalEntryController + Journal Entries Index.tsx + reverse permission migration, resources/lang/ar.json, tests (JournalReverse, DraftOnlyDelete, PosDiscount, PettyCashApprovalSafety, NoticeBoard, Timesheet) | 2026-12-13 | Pushed (`10d22ec42`); live since 2026-12-15 |
| Claude | `industry-profiles-2026-12-13` (local only) | Construction BOQ, progress claims, retention, variation orders in Taskly: `packages/workdo/Taskly/src/{Http/Controllers/ProjectBoqController.php,ProjectVariationController.php,Models,Services,Support,Routes/web.php,Resources/js/Pages/ProjectBoq,Database/Migrations/2026_12_15_*,2026_12_16_*}`, `config/industries.php` (boq_industries), `Industry.php` (allowsBoq), `resources/lang/ar.json`, `resources/css/app.css` (print rule). Needs `npm run build` and 5 Taskly migrations (2026_12_15_000001/2, 2026_12_16_000001/2, 2026_12_17_000001). Claim->draft invoice uses `SalesInvoiceService` (app/Services). | 2026-12-15 | Released locally - committed on this branch, not pushed; tracking only (no journals) |
| Claude | `industry-profiles-2026-12-13` (local, from `ui-login-redesign-2026-12-10`) | Industry profiles: `config/industries.php`, `app/Services/Industry/`, `Helper.php` (ActivatedModule), `HandleInertiaRequests.php`, `resources/js/utils/workspace/modules.ts`, `resources/js/utils/menu.ts`, `resources/js/hooks/use-workspace.ts`, `resources/js/pages/onboarding.tsx`, `bootstrap/app.php` (middleware), `routes/web.php`. Needs `npm run build` and one data migration. | 2026-12-13 | Released locally - committed on this branch, not pushed; run migration `2026_12_13_000001` on deploy |
| Claude | `ui-login-redesign-2026-12-10` (pushed, no PR; built on `workdo-update-2026-12-10`) | Sign-in screens redesign, black and white, full screen: `resources/js/layouts/auth/auth-simple-layout.tsx` (rewritten, shared by login/register/forgot/reset), `resources/js/pages/auth/login.tsx` and `register.tsx` (icon z-index; sign-up link moved into the layout's switch), `resources/js/components/language-switcher.tsx` (new optional `minimal` prop, used only on sign-in screens). Frontend only, no migration. Needs `npm run build`. | 2026-12-10 | Released - pushed without PR; verified in browser (login, register, light); dark mode and forgot/reset pages not checked |
| Claude | `country-dropdown-2026-12-04` | Day-to-day fixes (POS, ProductService recipes/stock, Purchases, Taskly milestones, POS reports) | 2026-12-04 | Active - pushed, deployed in steps |
| Claude | `workdo-update-2026-12-10` (local, not committed) | Finance reports Phase 1 (Shakir's list): `packages/workdo/DoubleEntry/src/Services/FinanceReports/`, `FinanceReportController.php`, DoubleEntry routes, `Pages/Reports/FinanceReports.tsx`, `Pages/Reports/Print/FinanceReport.tsx`, `Pages/Reports/Index.tsx`, `tests/Smoke/FinanceReportsTest.php` | 2026-12-13 | Active - Phase 1 built and tested locally, not committed |

Shared files that need a claim first: controllers that build customer/vendor options, import controllers, `HandleInertiaRequests.php`, settings services, user models/resources, `resources/js/components/list-kit.tsx`, `summary-cards.tsx`, tests, `CHANGELOG.md`.

## Keeping the knowledge current (all agents)

At the end of every task:

1. Add one line at the TOP of `docs/log/YYYY-MM.md`: date, agent, what changed, branch/commit, local or live, test result.
2. If you learned how something in the system works, add it to the matching `docs/modules/*.md` file (short, factual, with file paths).
3. If the user gave a new working rule, add it to the matching `docs/agents/*.md` file.
4. Update "Current Claims" above.

Write for the next agent: facts, paths, numbers. No secrets, passwords or customer personal data in any of these files.

## Definition of Done

Code committed (when the user asks), tests recorded, the flow checked in the browser when it has a UI, migrations and deploy steps written down, `CHANGELOG.md` updated when users/security/data are affected, and a log line written.

## Handoff entry (long form, for big tasks)

Short tasks: one line in the month log is enough. Big tasks: put this block at the top of the month log.

```text
### YYYY-MM-DD HH:MM TZ - Agent - Short Task Name

- Branch:
- Commit:
- Files changed:
- Database records/migrations affected:
- What was implemented:
- Decisions and assumptions:
- Tests run and results:
- Manual verification:
- Known issues or blockers:
- Deployment or rollback notes:
- Files/areas still claimed:
- Exact next step:
```
