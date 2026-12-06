# Developer

How to write and change code here. Read `architect.md` too.

## Working rules (from the user)

- Change only what was asked. No extra UI or refactors beside the request. When "previous style" is unclear, ask.
- Before fixing something you found, tell the user first and wait for "yes".
- Keep work local until the user says push. Push to the branch the user names; no new branch per fix. No pull requests unless asked.
- Answers to the user: short and plain.

## Commands (local Windows PC)

- Local server: `php artisan serve --port=8000` (DB `erp_live_copy`, copy of live).
- Build: `npm run build` (needed for any `.tsx` change; ~1.5 min).
- Tests: `php vendor/bin/phpunit -c phpunit.smoke.xml -d memory_limit=1G [--filter Name]`. Do not use the default phpunit.xml.
- PHP syntax: `php -l <file>`.
- Type check warnings in `packages/workdo/*` about `@/...` imports are normal (alias only resolves in the Vite build).

## Code habits

- Keep each file's line endings (many files are CRLF). When editing with scripts, read/write with `newline=''`.
- New list/report pages: copy the pattern of an existing page (see `ui-ux-designer.md`), not a new design.
- Validation in Form Requests; quantities that can be decimal use `numeric|gt:0` and inputs `step="any"`.
- Wrap money+stock+journal changes in `DB::transaction` and lock stock rows (`lockForUpdate`).
- Tenant check on every id from the browser (see `architect.md`).

## Git

- Commit only your files: `git add <paths>`; never `public/build`, `public/hot`, `tmp/`, `.playwright-mcp/`, `.env`.
- Commit: `git -c gc.auto=0 commit -m "<Area>: <what>"` with trailer `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` (Claude).
- After pushing, give the user the deploy commands from `release-devops.md`.
