# Finance phase 2: release plan (all provisional switches off)

Branch `shakir-finance-phase1`, live at `94efe3b9e` (phase 1, deployed 2026-12-23). Written 2026-12-27.
Goal: ship all phase 2 work (Shakir items done locally since phase 1) with every provisional feature switched off and the server lock `FINANCE_PROVISIONAL_FEATURES` off. Activation of any feature is a separate, later approval.

## 1. Finish E2c (local)
1. Browser check, locked state (local `.env` has no `FINANCE_PROVISIONAL_FEATURES`): Group adjustments page refuses or shows switched off; both consolidated statements return no rows with the switched-off note; Group Reporting page shows the button disabled.
2. Log line in `docs/log/2026-12.md`, AGENTS.md claim (migration `2026_12_27_000003`, plan 16.12), `python -m graphify update .`.

## 2. Release readiness (local, no commit until approved)
### 2.1 Scope
- Worktree: about 396 changed or new files outside `public/build`. Build the exact pre-commit list: source, migrations, tests, docs. Exclude `public/build`, `.env*`, secrets, session files, scratch files and generated graph output unless they were committed before.
- Check for unrelated changes from other agents (AGENTS.md claims) and leave them out or flag them.

### 2.2 Migrations
- 34 new migrations, plus 1 modified migration already run on live (`2026_12_23_000002_add_grni_posting_to_goods_receipts`, rerun guard only; it will not run again on live).
- Several new files are dated 2026_12_23 (before the phase 1 deploy). Laravel runs any migration not yet in the `migrations` table, so date order is not a problem, but confirm no new file depends on a table created by a later-dated file.
- For each new migration check: filename unique, rerun guard (schema must match exactly or the migration stops), rollback refused when data exists in new financial tables, permission seeding, no change to existing rows, feature-off behaviour.
- Time the full set on a copy of live (`erp_live_copy` restored from a fresh live dump if possible) to size the maintenance window.

### 2.3 Switches and server lock
- List every provisional feature key added in phase 2 and confirm its default is off.
- With `FINANCE_PROVISIONAL_FEATURES` off, direct POSTs to every new write route are refused (posting, stock, email, write-off, FX, loans, accruals, CWIP, stock counts, module locks, group adjustments, eliminations, closes). Use the existing ProvisionalLock tests and add any missing route.
- Confirm with `php artisan config:cache` that the lock still reads off.

### 2.4 Shared-path regression with switches off
- Shared posting, billing, stock and report paths changed in phase 2 (projects on lines, debit note currency, D1 receipts, E1 costing hooks, journal approval). With switches off, outputs must match phase 1 behaviour: untagged invoices and bills post identical journals; no stock layers written; reports unchanged.
- Security: report permissions and company isolation on every new report, JSON, print and Excel; bank-number masking; Excel formula guard.

### 2.5 Tests and build
- Full safe smoke suite (`phpunit.smoke.xml` only; never the default suite or `tests/Feature` against `erp_live_copy`), `npx tsc --noEmit -p .` for the touched pages, `npm run build`.
- Known local-data failure: PettyCashLedgerImportTest (record separately, not a release blocker if unchanged).
- Short browser checklist with switches off: sales invoice, bill, payment, credit note, debit note, journal, P&L, balance sheet, trial balance, and each new page shows switched off.

### 2.6 Deliverables
- GO/NO-GO table: blockers, fixes, backup, migration sequence, rollback, live smoke checks, estimated time.
- Runbook `docs/release/2026-12-finance-phase-2-runbook.md` based on the phase 1 runbook: read-only prechecks, backup, maintenance mode before pulling, pull as root, chown, `migrate --force` while down, build as site user, `optimize:clear`, `permission:cache-reset`, verify, up. Rollback: restore DB backup and `git checkout` the previous commit; never `migrate:rollback`.
- Stop. Commit, push and deploy only on explicit approval.

## 3. Not in this release
- Activation of any provisional feature (each needs its own approval and live data check).
- #22 and #65 email delivery (needs a mail server and queue worker on live).
- #52 payroll (needs the 4 payroll facts).
- QAR 50 inventory valuation mismatch stays an activation blocker.

## 4. Release review results (2026-12-27)
Codex release review: NO-GO with two blockers. Both are fixed locally.

| Finding | Result |
|---|---|
| Journal approval ignored the server lock | Fixed. `JournalApproval::enabled()` now uses `ProvisionalFeatures::on()`, and the settings toggle calls `refuseSwitchOn()`. Test: `ProvisionalLockPhase2Test` covers all 16 phase 2 switches reading off when locked, and the approval toggle being refused. |
| Migration rerun guards and rollback overstated | Fixed. New `App\Support\MigrationGuard`: `expectColumn` (exact type, nullability, default and foreign key, or the migration stops), `expectTable`, `requireTable` (a missing table stops instead of skipping), `refuseDropWithData` (rollback refuses when the table or column holds data). Applied to every column added to an existing table and to the 21 rollbacks that drop data. New tables keep the exact column-name check (they do not exist on live). Test: `ReleaseMigrationGuardsTest` reruns all 34 phase 2 migrations with DDL blocked before it executes (no DDL ran), and checks each guard. Never use `migrate:rollback` on live. |
| D1a backfill of `stock_moved` | Only migration that updates existing rows. Expected 0 rows on live (GRNI posting was off). Runbook precheck counts them first. |
| Migration time on large tables | Not measured yet. Needs a fresh live copy; runbook step 0 records table sizes. |
| Foreign-currency debit and credit notes | Intentional change (approved fix): they now post converted base amounts even with switches off. Recorded in the runbook. |
| Group report security | Tested in `Phase2ReportSecurityTest`: a revoked member, a forced selection without a grant, and staff without the group right see no member in the 4 new group reports (screen, print, Excel). Formula-like names stay text in Excel. |
| Member bank numbers (found by the new tests) | Fixed. The translated trial balance and the account map page showed another company's bank numbers in full. `GroupReporting::safeAccountName()` now cuts another company's long numbers to the last four; this company's names follow the normal bank-account rights. Also applied to the S10 group report. |
