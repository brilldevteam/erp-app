# Release runbook: finance phase 2, provisional features locked (draft, 2026-12-27)

Status: DRAFT. Not approved. Do not run any step until the user approves the release, the code is committed and
pushed, and the commit id is written below. The user runs every command on the server as root. PHP and npm run as
the site user. erp.wazely.io and dasherp.brillcrew.com are the same folder and the same database.

- Site folder: `/home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com`
- Site user: `brillcrew-dasherp`
- Release branch: `shakir-finance-phase1`
- Release commit: `<to be written after commit and push>`
- Live before release: `94efe3b9efad534644f4e5be4ce99fd5e82b3e4a` (phase 1). Step 0 records the exact commit as `PREV`.

What goes live: the finance phase 2 code (Shakir items built locally since phase 1: planning and budgets, projects,
postings D1-D4, stock costing E1, group translation and consolidation E2, controls E3) and 34 new migrations. Every
provisional feature stays locked by the server: `FINANCE_PROVISIONAL_FEATURES` is not set on live, so each one reads
as off and nobody can switch one on. No dependency changes unless step 0 of the release check says otherwise.

Intentional behaviour change with all switches off: debit and credit notes in a foreign currency now post their
journals in the base currency (amount x exchange rate). Phase 1 posted the foreign amount unconverted. Notes in the
base currency post exactly as before.

Expected downtime: `<measured on a fresh live copy, see 0.2>`. The backup is taken while the site is down, so the
rollback point has no later writes.

## 0. Before the window (site still up; read-only)

### 0.1 Server and data checks
Run as root and paste the output. Nothing is written. It prints no credentials and counts only.

```bash
set -o pipefail
cd /home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com || exit 1
echo "== 1 git";      git remote get-url origin | sed -E 's#//[^/@]*@#//***@#'; git branch --show-current; git rev-parse HEAD
echo "== 2 owners";   stat -c '%U %n' . .git artisan storage bootstrap/cache
echo "== 3 worktree"; git status --short | head -20
echo "== 4 lock";     grep -c '^FINANCE_PROVISIONAL_FEATURES' .env; grep -c '^FINANCE_EMAIL_DELIVERY' .env   # both must print 0
echo "== 5 remote release commit"; git ls-remote origin refs/heads/shakir-finance-phase1
echo "== 6 migrations pending now"; sudo -u brillcrew-dasherp php artisan migrate:status | grep -c Pending
echo "== 7 space";    df -h /root /home/brillcrew-dasherp
DBN=$(grep '^DB_DATABASE=' .env | cut -d= -f2- | tr -d '"'); DBU=$(grep '^DB_USERNAME=' .env | cut -d= -f2- | tr -d '"')
echo "== 8 db (asks for the DB password once; nothing is echoed)"
mysql -u "$DBU" -p "$DBN" -e "
SELECT @@version AS mysql;
SELECT ROUND(SUM(data_length+index_length)/1024/1024) AS db_mb FROM information_schema.tables WHERE table_schema = DATABASE();
SELECT table_name, table_rows, ROUND((data_length+index_length)/1024/1024) AS mb FROM information_schema.tables
 WHERE table_schema = DATABASE() AND table_name IN ('journal_entry_items','sales_invoice_items','purchase_invoice_items',
 'credit_note_items','debit_note_items','expenses','revenues','customers','goods_receipts','goods_receipt_bill_matches');
SELECT COUNT(*) AS posted_goods_receipts FROM goods_receipts WHERE posting_mode = 'posted';
SELECT COUNT(*) AS foreign_notes FROM (SELECT currency_code, base_currency_code FROM credit_notes UNION ALL SELECT currency_code, base_currency_code FROM debit_notes) n
 WHERE n.currency_code IS NOT NULL AND n.base_currency_code IS NOT NULL AND n.currency_code <> n.base_currency_code;
SELECT COUNT(*) AS provisional_switches_on FROM settings WHERE value = 'on' AND \`key\` IN ('journal_approval_enabled','statement_email_enabled',
 'depreciation_posting_enabled','credit_limit_check_enabled','invoice_write_off_enabled','ecl_draft_enabled','period_schedule_posting_enabled',
 'reversing_journals_enabled','fx_revaluation_posting_enabled','loan_posting_enabled','cwip_capitalisation_enabled','module_locks_enabled',
 'inventory_costing_enabled','inventory_costing_authoritative','group_translation','goods_receipts_enabled','goods_receipts_posting',
 'three_way_block_posting','stock_counts_enabled','stock_counts_posting','group_reporting_enabled','report_schedules_enabled');"
```

Stop and report if: the remote commit is not the release commit, `lock` is not 0, `provisional_switches_on` is above 0,
`posted_goods_receipts` is above 0 (the D1a migration would mark them as stock moved; check them first), `git status`
shows code changes, or free space on `/root` is under 3x `db_mb`. `foreign_notes` above 0 is not a stop: existing
posted notes keep their journals; only notes posted after the release use the converted amounts.

### 0.2 Timing (on a copy, before approval)
Restore a fresh live dump into a local copy with the same MySQL major version, run the 34 migrations and record the
time per migration (`php artisan migrate --force -v`). Expected downtime = migration time + build (about 2 minutes) +
backup time + checks (about 10 minutes).

## 1. Maintenance mode, then the backup

```bash
set -o pipefail
cd /home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com
sudo -u brillcrew-dasherp php artisan down --retry=60 --secret="<one-time-token>"
STAMP=$(date +%Y%m%d-%H%M)
mysqldump --single-transaction --routines --triggers -u <DB_USERNAME> -p <DB_DATABASE> | gzip > /root/backups/erp-$STAMP.sql.gz \
  && gunzip -t /root/backups/erp-$STAMP.sql.gz && ls -lh /root/backups/erp-$STAMP.sql.gz
cp .env /root/backups/env-$STAMP
```

Stop if the dump or `gunzip -t` fails (pipefail makes a failed dump fail the line). `/root/backups` exists from phase 1.

## 2. New code (still down)

```bash
git fetch origin
git checkout shakir-finance-phase1
git pull --ff-only origin shakir-finance-phase1
git rev-parse HEAD            # must equal the release commit
chown -R brillcrew-dasherp: .
```

## 3. Database, build and caches (still down)

```bash
sudo -u brillcrew-dasherp php artisan migrate --force
sudo -u brillcrew-dasherp php artisan migrate:status | grep -c Pending    # must print 0
sudo -u brillcrew-dasherp npm run build
sudo -u brillcrew-dasherp php artisan permission:cache-reset
sudo -u brillcrew-dasherp php artisan optimize:clear
```

If `migrate` stops with an error, do not bring the site up and do not run `migrate:rollback`. Each migration checks the
exact schema when it runs again and stops with a clear message if a table or column exists in another form. If it
cannot be fixed within the window: restore the backup from step 1 and roll the code back (see Rollback).

## 4. Checks while down (open `https://erp.wazely.io/<one-time-token>` once; it sets a bypass cookie)

1. Log in; the dashboard opens.
2. In a test company: post a draft invoice and a draft bill; check their journals and the stock (same lines as before).
3. Manual journal: save and post one; it posts directly (journal approval stays off). Turning approval on shows
   "Provisional finance features are locked on this server".
4. Open Profit & Loss, Trial Balance, Balance Sheet and one finance report; download its Excel.
5. Open Budgets, Projects, Group Reporting, Stock Costing and one posting page (FX revaluation or Loans): each shows
   "switched off" or locked; the consolidated statements show no rows with the switched-off note.
6. Cash Position as a staff user with only the finance-report right: bank account numbers show as `•••• 1234`.
7. Switch the language to Arabic and open one report.

8. Report schedules shows "Finance emails are locked"; a customer statement tab shows no email button.
9. Response headers on a signed-in page include `X-Frame-Options: SAMEORIGIN` and `Strict-Transport-Security`; a booking
   page has no `X-Frame-Options`. Run `php artisan security:check`; if it flags the session cookie, add
   `SESSION_SECURE_COOKIE=true` to `.env` and run `php artisan config:cache` (users sign in again once).

## 5. Up

```bash
sudo -u brillcrew-dasherp php artisan up
```

Then write "LIVE check after deploy @ <commit>" in `docs/log/2026-12.md`.

## Rollback

Never run `php artisan migrate:rollback` on live.

Before step 5 (inside the window), restore the backup, then the code:

```bash
set -o pipefail
cd /home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com
gunzip < /root/backups/erp-<STAMP>.sql.gz | mysql -u <DB_USERNAME> -p <DB_DATABASE>
git checkout --detach <PREV>
chown -R brillcrew-dasherp: .
sudo -u brillcrew-dasherp npm run build
sudo -u brillcrew-dasherp php artisan permission:cache-reset
sudo -u brillcrew-dasherp php artisan optimize:clear
sudo -u brillcrew-dasherp php artisan up
```

After step 5 (users have saved data): code only, with the user's approval. The new tables and nullable columns stay;
the phase 1 code ignores them. A database restore after step 5 loses everything saved since the backup.

Rollback downtime: `<restore time from 0.2>` plus about 5 minutes.

## After release: finance emails (separate approval)
Only after approval: add `FINANCE_EMAIL_DELIVERY=true` to `.env`, run `php artisan config:clear` as the site user, and add this CloudPanel cron entry for the site user (check the PHP path with `which php` first):

```
* * * * * cd /home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

This release also adds migration `2026_12_27_000004_add_statement_email_request_key` (35 migrations in total).

## After release: depreciation posting (separate approval)
This release also adds migration `2026_12_27_000005_add_depreciation_posting_history` (36 migrations in total). Steps, each approved: read-only counts per company; choose one company and its first month; add `FINANCE_PROVISIONAL_ALLOW=depreciation_posting_enabled` to `.env` and run `php artisan config:clear` as the site user; in that company set the category accounts and first month and clear every blocker on Assets > Depreciation posting; switch on; post one month and check the journal lines, P&L by Cost Centre, the Trial Balance and the checks panel. If wrong: Reverse month, then switch off (switching off does not undo posted journals). Plan: `docs/plans/finance-g2-depreciation-activation-plan.md`.

## After release: payroll posting (separate approval)

This release also adds migration `2026_12_28_000001_create_payroll_posting_tables` (37 migrations in total). Four separate switches on Accounting > Payroll Posting, each with its own server key in `FINANCE_PROVISIONAL_ALLOW`: `payroll_gross_posting`, `gratuity_accrual_posting`, `pension_accrual_posting`, `wps_file_export`. Steps, each approved: read-only count of paid and unpaid payslips per company; the accounts team approves the salary, payable, loan and deduction accounts and the start month (only unpaid payslips from that month are posted this way; paid ones are never touched); for gratuity, an opening provision per employee from the books; for pension, the base, cap and employer rate; for WPS, the bank's accepted SIF version and a sample file compared with one exported file before any real upload. Switching off stops new postings and files but does not undo posted journals; reverse accrual months latest first. Plan: `docs/plans/finance-g3-payroll-plan.md`.

## Combined release with HR Advanced (Aadhil)

If the release ships from `shakir-phase2-with-hr`: run `composer install --no-dev` as the site user (new packages `minishlink/web-push`, `mpdf/mpdf`); `php artisan migrate --force` also runs the 62 `hra_` migrations (26 s on the local copy, all new tables plus permissions); then install the add-on the Add-on Manager way (Add-on Manager > HR Advanced > Enable, which runs `package:seed HrAdvanced`) for it to have permissions and menus. Check HR Advanced pages for one company after enabling. Rollback of the add-on: disable it in Add-on Manager; never `migrate:rollback`.
