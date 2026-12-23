# HR Advanced: install on the local ERP (database `erp_app_local`)

HR Advanced is a normal add-on package (`packages/workdo/HrAdvanced`). The app finds it by folder (`PackageServiceProvider` reads every `packages/workdo/*/composer.json`), so there is NO composer autoload change and nothing to "install" with composer except `mpdf/mpdf` and `minishlink/web-push`, which are already in `vendor/` here (on another copy run `composer require mpdf/mpdf:^8.2 minishlink/web-push:^11.0`). Hrm is the parent module and must be active. The Hrm payroll/leave/employee hooks are guarded by `class_exists`, so Hrm behaves as before for companies that do not use HR Advanced.

Checked on 2026-12-22: on the local database exactly 59 migrations are pending (after the watermark and payroll-posting work) and all are HrAdvanced (`php artisan migrate:status`), so a plain `php artisan migrate` touches nothing else. Nothing has been run on `erp_app_local` yet.

## Steps (in this order)
1. **Back up first** (MySQL, adjust user/password): `mysqldump -u root -p erp_app_local > backup_before_hr_advanced.sql`
2. **Branch:** stay on `hr-advanced-r4-2026-12-22` (do not commit or push yet). Files to keep: `packages/workdo/HrAdvanced/**`, the 4 edited Hrm files, `composer.json` + `composer.lock` (mpdf, web-push), `resources/lang/ar.json`, `resources/js/utils/workspace/module-rules.json`, `tests/Smoke/HrAdvanced*`, docs.
3. **Migrate:** `php artisan migrate` (59 HrAdvanced migrations; a few also add permissions and seed templates/chains for companies that already exist). If it fails half way, restore the backup, fix, repeat.
4. **Build the front end:** `npm run build`.
5. **Clear caches:** `php artisan optimize:clear` (the module list is cached per module name).
6. **Register the add-on:** sign in as superadmin, open the Add-on Manager (Modules page) and enable "HR Advanced". Enabling runs `package:seed HrAdvanced`, which creates the Release 1 permissions (`view-hra-profiles`, `manage-hr-advanced` ...). If you enable it by script instead, run `php artisan package:seed HrAdvanced` yourself, otherwise the profile, document and import pages answer "Permission denied". It appears because `module.json` exists. Hrm must already be enabled.
7. **Give it to the company:** add HR Advanced to the plan (or the company's active modules). Enabling for a company runs `Listeners/DataDefault` (document types, leave policies, approval chains, form templates) and `GiveRoleToPermission` (permissions for the company role).
8. **Scheduler** must be running (`php artisan schedule:work` locally) for: `hra:document-alerts`, `hra:leave-sync` 06:15, `hra:approval-escalations` (hourly), `hra:salary-sync` 06:20, `hra:loan-sync` 06:30, `hra:work-alerts` 06:45, `hra:exit-clearance` 07:00.
9. **First look (menu "HR Advanced" and "Money and exit"):** Dashboard, Import, Employees, Leave, Forms, Loans, Exits, Reports, Settings. Use the checklist `hra-advanced-acceptance-checklist.md`.
10. **Encrypt the stored scans (new):** after migrating run `php artisan hra:scans-encrypt --dry-run` (counts only), then `php artisan hra:scans-encrypt`. New uploads are always encrypted; this converts files stored before. Run `php artisan hra:scans-encrypt --verify` to prove every file still opens. **Keep a copy of the key apart from the database backup**: by default it is derived from `APP_KEY`; set `HR_ADVANCED_SCAN_KEY` in `.env` (`base64:` + 32 random bytes, or a long passphrase) to make the files independent of `APP_KEY`. Without the key the files cannot be read. To change the key: put the new key in `HR_ADVANCED_SCAN_KEY`, the old one in `HR_ADVANCED_SCAN_KEY_PREVIOUS` (the word `app` means the key derived from `APP_KEY`), run `php artisan hra:scans-encrypt --rekey`, then remove the old key.
11. **Alert e-mail:** off until HR switches it on (HR Advanced > Alert e-mail settings). It uses the platform's central SMTP (super admin mail settings); use the test-email button first.
12. **Settings to fill before real use:** leave policies, approval chains (approvers and escalation targets), loan limits, end-of-service rules, form format numbers (all placeholders today).

## Do not
- Import real staff files on a dev machine; use the demo workbooks (`Nabco HR/` folder, not part of the code) until you have decided to go live.
- Run the full test suite on this database. Tests only on `erp_scratch`: `DB_DATABASE=erp_scratch php vendor/bin/phpunit -c phpunit.smoke.xml -d memory_limit=1G --filter HrAdvanced`.

## Undo
- Easiest: restore the backup from step 1.
- Or: disable the add-on in the Add-on Manager (data stays); `php artisan migrate:rollback --path=packages/workdo/HrAdvanced/src/Database/Migrations` removes the tables (permission rows added by data migrations stay unless the migration `down()` removes them).

## What changed outside the package (Hrm and shared files)
- `Hrm/.../PayrollCalculationService.php`: HR payroll items (unpaid days, delay days, undertime, loan instalments, settlement lines), hours-per-day setting, joining/last-month pro rata.
- `Hrm/.../PayrollController.php`: leave items block a run; pending HR items block completing/paying a payroll (delete and re-run); absconded staff skipped.
- `Hrm/.../EmployeeController.php`: guard before deleting an employee with HR Advanced history.
- `Hrm/.../LeaveApplicationController.php`: guard for leave linked to an HR form; company check on status change.
- `composer.json/lock`: `mpdf/mpdf`, `minishlink/web-push`. `resources/lang/ar.json`: HR Advanced strings. `module-rules.json`: page rules.

## Installing on another ERP copy (add-on package)
A ready package is in `build-packages/hr-advanced/` (zip, base-update patch, INSTALL.md). The Arabic strings now live in the module (`src/Resources/lang/ar.json`), not in the shared `resources/lang/ar.json`.
- Push notifications: off until HR switches them on (Alert settings). Needs HTTPS in production.
