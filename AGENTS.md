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
| Claude | `hr-advanced-r4-2026-12-22` (local) | Rebrand leftovers of the original vendor name: `app/Http/Controllers/ModuleController.php` (no more call to the vendor catalogue), `resources/lang/*.json`, `packages/workdo/LandingPage/src/Resources/lang/*.json` (+ `public/packages` copy), package `composer.json` author blocks, 2 comments. Folder/namespace `workdo` is internal and NOT renamed. | 2026-12-22 | Done locally - not committed |
| Claude | `hr-advanced-r4-2026-12-22` (local, from `hr-advanced-r3-2026-12-21`) | HR Advanced Release 4 (Money and exit): `packages/workdo/HrAdvanced/**` (new `hra_loan*`, `hra_exit*`, `hra_settlement*` tables, services, controllers, pages, commands), `tests/Smoke/HrAdvanced*Test.php`, `docs/modules/hr-advanced.md`, `resources/lang/ar.json`, `resources/js/utils/workspace/module-rules.json`. Hrm payroll edits approved by the user 2026-12-22: (A) money items + undertime hours setting in the HR payroll hook, (B) skip absconded employees in payroll, (C) pro-rata joining/last month; all guarded by class_exists. Tests on scratch DB `erp_scratch` only. Generic naming: never the client name in code. | 2026-12-22 | Released locally - Release 4 built, tested (scratch DB, 314 tests), reviewed, browser-checked; extras: alerts e-mail/push, probation alert, encrypted scans, open-orders lookup, two-step sign-in (`hra_two_factor`); installed on local `erp_app_local` with demo data in company 664; not committed, not pushed; needs `npm run build`, all HrAdvanced migrations up to 2026_12_31_000002, scheduler |
| Claude | `hr-advanced-r3-2026-12-21` (local, from `hr-advanced-r2-2026-12-21`) | HR Advanced Release 3 (Approvals and forms): `packages/workdo/HrAdvanced/**` (new `hra_approval_*`, `hra_form_*`, `hra_signatures` tables, services, controllers, pages, escalation command), `tests/Smoke/HrAdvanced*Test.php`, `docs/modules/hr-advanced.md`, `resources/lang/ar.json`, `resources/js/utils/workspace/module-rules.json`, `composer.json`/`composer.lock` (add `mpdf/mpdf`, approved). Hrm edit approved by the user 2026-12-21: ONE guard in the Hrm employee delete for employees with leave history (only when HR Advanced is present). Tests on scratch DB `erp_scratch` only. Generic naming: never the client name in code. | 2026-12-21 | Released locally - Release 3 built, tested (scratch DB), reviewed, browser-checked; not committed, not pushed; needs `composer install`, `npm run build`, 22 migrations; start Release 4 in a NEW session |
| Claude | `hr-advanced-r2-2026-12-21` (local, from `hr-advanced-r1-2026-12-21`) | HR Advanced Release 2 (Leave): `packages/workdo/HrAdvanced/**` (new `hra_leave_*` tables, services, controllers, pages, command), `tests/Smoke/HrAdvancedLeave*Test.php`, `docs/modules/hr-advanced.md`, `resources/lang/ar.json` (leave strings), `resources/js/utils/workspace/module-rules.json` (leave pages). Hrm edits limited to ONE minimal payroll hook (`PayrollCalculationService` + payroll close) for HR items, approved by the user 2026-12-21. Tests on scratch DB `erp_scratch` only. Needs `npm run build` + new HrAdvanced migrations on deploy. Generic naming: never the client name in code. | 2026-12-21 | Released locally - Release 2 built, tested (scratch DB), reviewed, browser-checked; not committed, not pushed; start Release 3 in a NEW session |
| Claude | `hr-advanced-r1-2026-12-21` (local, from `industry-profiles-2026-12-13`) | HR Advanced Release 1 (Foundation): new package `packages/workdo/HrAdvanced/**` (table prefix `hra_`), `docs/modules/hr-advanced.md`, `docs/modules/README.md`, `resources/lang/ar.json` (HR Advanced strings), `resources/js/utils/workspace/module-rules.json` (HR Advanced pages), module registration only (no edits to Hrm code unless approved). Tests on scratch DB `erp_scratch` only. Needs `npm run build` + HrAdvanced migrations on deploy. Generic naming: never the client name in code. | 2026-12-21 | Released locally - Release 1 built and tested, not committed, not pushed; start Release 2 in a NEW session |
| Claude | `industry-profiles-2026-12-13` (local only) | Construction BOQ, progress claims, retention, variation orders in Taskly: `packages/workdo/Taskly/src/{Http/Controllers/ProjectBoqController.php,ProjectVariationController.php,Models,Services,Support,Routes/web.php,Resources/js/Pages/ProjectBoq,Database/Migrations/2026_12_15_*,2026_12_16_*}`, `config/industries.php` (boq_industries), `Industry.php` (allowsBoq), `resources/lang/ar.json`, `resources/css/app.css` (print rule). Needs `npm run build` and 5 Taskly migrations (2026_12_15_000001/2, 2026_12_16_000001/2, 2026_12_17_000001). Claim->draft invoice uses `SalesInvoiceService` (app/Services). | 2026-12-15 | Released locally - committed on this branch, not pushed; tracking only (no journals) |
| Claude | `industry-profiles-2026-12-13` (local, from `ui-login-redesign-2026-12-10`) | Industry profiles: `config/industries.php`, `app/Services/Industry/`, `Helper.php` (ActivatedModule), `HandleInertiaRequests.php`, `resources/js/utils/workspace/modules.ts`, `resources/js/utils/menu.ts`, `resources/js/hooks/use-workspace.ts`, `resources/js/pages/onboarding.tsx`, `bootstrap/app.php` (middleware), `routes/web.php`. Needs `npm run build` and one data migration. | 2026-12-13 | Released locally - committed on this branch, not pushed; run migration `2026_12_13_000001` on deploy |
| Claude | `ui-login-redesign-2026-12-10` (pushed, no PR; built on `workdo-update-2026-12-10`) | Sign-in screens redesign, black and white, full screen: `resources/js/layouts/auth/auth-simple-layout.tsx` (rewritten, shared by login/register/forgot/reset), `resources/js/pages/auth/login.tsx` and `register.tsx` (icon z-index; sign-up link moved into the layout's switch), `resources/js/components/language-switcher.tsx` (new optional `minimal` prop, used only on sign-in screens). Frontend only, no migration. Needs `npm run build`. | 2026-12-10 | Released - pushed without PR; verified in browser (login, register, light); dark mode and forgot/reset pages not checked |
| Claude | `country-dropdown-2026-12-04` | Day-to-day fixes (POS, ProductService recipes/stock, Purchases, Taskly milestones, POS reports) | 2026-12-04 | Active - pushed, deployed in steps |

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
