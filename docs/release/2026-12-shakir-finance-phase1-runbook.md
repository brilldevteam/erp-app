# Release runbook: shakir-finance-phase1, provisional features locked (draft, 2026-12-23)

Status: DRAFT. Not approved. Do not run any step until the user approves the release, the code is committed and
pushed, and the commit id is written below. The user runs every command on the server as root. PHP and npm run as
the site user. erp.wazely.io and dasherp.brillcrew.com are the same folder and the same database.

- Site folder: `/home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com`
- Site user: `brillcrew-dasherp`
- Release commit: `<fill in after the commit is approved>`
- Live before release: `dc4e7bfdb`; the runbook records the exact commit as `PREV`.

What goes live: steps 1-4 (finance reports, audit trail, period lock, cost centres), the QA fixes, the read-only
Part C reports and the code of every provisional feature. The provisional features stay locked by the server: the
variable `FINANCE_PROVISIONAL_FEATURES` is not set on live, so every such feature reads as off and nobody can switch
one on. No dependency changes (composer and npm lock files are unchanged).

Expected downtime: about 5-10 minutes (maintenance page). Total work: about 45 minutes.

## 0. Before the window (site still up; read-only)

First prove which folder serves erp.wazely.io. The folder above comes from the server's nginx file as read on
2026-11-19 (`/etc/nginx/sites-enabled/dasherp.brillcrew.com.conf` serves both names) and from the deploys of
2026-12-05 to 2026-12-15; it was not re-read for this release. Stop if any answer differs, and correct this runbook
before going on.

```bash
grep -l 'erp.wazely.io' /etc/nginx/sites-enabled/*          # expect dasherp.brillcrew.com.conf
grep -E '^\s*(server_name|root)\b' $(grep -l 'erp.wazely.io' /etc/nginx/sites-enabled/*)
#   expect: server_name ... erp.wazely.io ...; root /home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com/public;
cd /home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com
git remote -v                     # expect the brilldevteam/erp-app repository (SSH key is under root)
git branch --show-current         # last recorded: sithari-review-2026-12 at dc4e7bfdb (2026-12-15)
stat -c '%U' . .git artisan       # expect brillcrew-dasherp for all three ('dubious ownership' = .git owned by root: chown it)
ps -o user= -p $(pgrep -f 'php-fpm: pool' | head -1)    # expect brillcrew-dasherp
```

```bash
cd /home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com
git status --short            # must be empty apart from known server files (package-lock.json was seen changed on
                              # 2026-12-13: run `git checkout -- package-lock.json`); stop if code was changed on the server
git rev-parse HEAD            # write this down as PREV
grep -c '^FINANCE_PROVISIONAL_FEATURES' .env   # must print 0 (the lock stays closed)
sudo -u brillcrew-dasherp php artisan migrate:status | grep -c Pending
mysql --version
```

Read-only database checks (use the DB name and user from `.env`; `-p` asks for the password):

```bash
mysql -u <DB_USERNAME> -p <DB_DATABASE> -e "
SELECT @@version, @@explicit_defaults_for_timestamp, @@sql_mode;
-- 1. Draft debit notes that would need a purchase account before approval (service or missing product lines)
SELECT dn.created_by, dn.debit_note_number, i.id AS line_id, i.product_id, p.type
  FROM debit_notes dn JOIN debit_note_items i ON i.debit_note_id = dn.id
  LEFT JOIN product_service_items p ON p.id = i.product_id
 WHERE dn.status = 'draft' AND (p.id IS NULL OR p.type <> 'product');
-- 2. Companies with a chart of accounts but without 5100 or 1200 (POS sales and credit notes need both)
SELECT u.id, u.name FROM users u
 WHERE u.type = 'company' AND EXISTS (SELECT 1 FROM chart_of_accounts c WHERE c.created_by = u.id)
   AND (SELECT COUNT(DISTINCT account_code) FROM chart_of_accounts c WHERE c.created_by = u.id AND c.account_code IN ('5100','1200')) < 2;
-- 3. No provisional switch may be on
SELECT \`key\`, created_by FROM settings WHERE value = 'on' AND \`key\` IN ('goods_receipts_enabled','goods_receipts_posting',
 'three_way_block_posting','stock_counts_enabled','stock_counts_posting','ifrs_mapping_enabled','period_schedules_enabled',
 'fx_revaluation_enabled','ecl_preview_enabled','gratuity_preview_enabled','pension_preview_enabled','wps_preview_enabled',
 'credit_limit_preview_enabled','loan_register_enabled','cwip_enabled','group_reporting_enabled','close_checklist_enabled',
 'cash_forecast_enabled','report_schedules_enabled');
-- 4. Staff roles that hold the finance-report right (they will see User Access and Cash Position)
SELECT r.id, r.name, r.created_by FROM roles r JOIN role_has_permissions rp ON rp.role_id = r.id
  JOIN permissions p ON p.id = rp.permission_id WHERE p.name = 'manage-double-entry-reports' AND r.name <> 'company';"
```

Stop and report if: check 1 lists rows (they are repaired after the release in the debit note screen, "Save purchase
accounts", before approval; note them), check 2 lists rows, check 3 lists rows, MySQL is not 8.x with
`explicit_defaults_for_timestamp = 1`, or `git status` shows changes.

## 1. Backup (site still up)

```bash
mkdir -p /root/backups
STAMP=$(date +%Y%m%d-%H%M)
mysqldump --single-transaction --routines --triggers -u <DB_USERNAME> -p <DB_DATABASE> | gzip > /root/backups/erp-$STAMP.sql.gz
gunzip -t /root/backups/erp-$STAMP.sql.gz && ls -lh /root/backups/erp-$STAMP.sql.gz
cp /home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com/.env /root/backups/env-$STAMP
```

## 2. Maintenance mode, then the new code

The site goes down BEFORE the new code is pulled, so no request runs new code against the old database.

```bash
cd /home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com
sudo -u brillcrew-dasherp php artisan down --retry=60 --secret="<one-time-token>"
git fetch origin
git checkout <release-branch>
git pull --ff-only origin <release-branch>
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

If `migrate` stops with an error, do not bring the site up: read the message. The two migrations that add columns to
existing tables can be run again; they stop with a clear message if a column exists in another form. Go to
"Rollback" if it cannot be fixed within the window.

## 4. Checks while down (open `https://erp.wazely.io/<one-time-token>` once; it sets a bypass cookie)

1. Log in; the dashboard opens.
2. In a test company: post a draft bill and a draft invoice; check their journals and the stock.
3. Approve a draft debit note (or check one that needs a purchase account shows the account column).
4. Open Profit & Loss, Trial Balance, Balance Sheet and one finance report; download its Excel.
5. Customer detail report with another company's customer id: same answer as a missing id, no data.
6. Open Goods Receipts, Stock Counts and FX Revaluation: each shows "switched off"; "Switch on" shows
   "Provisional finance features are locked on this server ...".
7. Cash Position as a staff user with only the finance-report right: bank account numbers show as `•••• 1234`.
8. Switch the language to Arabic and open one report.

## 5. Up

```bash
sudo -u brillcrew-dasherp php artisan up
```

Then write "LIVE check after deploy @ <commit>" in `docs/log/2026-12.md`.

## Rollback

Use this if a check in step 4 fails and cannot be fixed in the window, or if a serious fault appears after step 5.

Code only (the default; the database keeps the new tables and columns, which the old code ignores: every new column is
nullable or has a default):

```bash
cd /home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com
sudo -u brillcrew-dasherp php artisan down --retry=60
git checkout --detach <PREV>
chown -R brillcrew-dasherp: .
sudo -u brillcrew-dasherp npm run build
sudo -u brillcrew-dasherp php artisan permission:cache-reset
sudo -u brillcrew-dasherp php artisan optimize:clear
sudo -u brillcrew-dasherp php artisan up
```

Do not run `php artisan migrate:rollback`: it would undo the whole batch, including the cost-centre values and every
company's onboarding setting.

Database restore (only if data was damaged; everything saved after the backup is lost, so only inside the window
before step 5 or with the user's approval):

```bash
sudo -u brillcrew-dasherp php artisan down --retry=60
gunzip < /root/backups/erp-<STAMP>.sql.gz | mysql -u <DB_USERNAME> -p <DB_DATABASE>
# then the code-only rollback above
```

Rollback downtime: about 5 minutes for code only; about 10-15 minutes with a database restore.
