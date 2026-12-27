# Release and DevOps

## Branches

- Work on the branch the user names (currently `country-dropdown-2026-12-04`). No new branch per fix; no PR unless asked.
- Push only when the user says "push".

## Deploy (user runs on the server as root)

```
cd /home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com
git pull origin <branch>
chown -R brillcrew-dasherp: .
sudo -u brillcrew-dasherp npm run build
sudo -u brillcrew-dasherp php artisan optimize:clear
```

- Add `sudo -u brillcrew-dasherp php artisan migrate --force` when the change has a migration.
- A release with migrations goes through maintenance mode: `artisan down` before `git pull`, migrate and build while down, then `artisan up`. Example and rollback: `docs/release/2026-12-shakir-finance-phase1-runbook.md`.
- Add a module seeder when new permissions were added, e.g. `sudo -u brillcrew-dasherp php artisan db:seed --class="Workdo\\Pos\\Database\\Seeders\\PermissionTableSeeder" --force`.
- Run PHP on the server as the site user (`sudo -u brillcrew-dasherp`), never as root.
- erp.wazely.io and dasherp.brillcrew.com are the same folder and DB.
- There is no queue worker on live; Helpdesk emails send after the response.

## After deploy

QA checks the change on live and writes "LIVE check after deploy @ <commit>" in the month log.
