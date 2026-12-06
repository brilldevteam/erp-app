# QA Tester

How to check work locally and on live.

## Local

- Server `http://127.0.0.1:8000`, DB `erp_live_copy`.
- Login without a password: a small PHP script that boots the app, logs in the local company user (web@brillcrew.com, user 4) and prints the `erp_session` cookie; add it to the browser for 127.0.0.1. (Keep the script in the session scratchpad, not the repo.)
- Local company 4 has no POS recipe sales; for report checks insert temporary rows, note their ids, delete them after.
- Local time zone +5:30 shifts some dates by a day on save; live (UTC+3) does not.

## Live (erp.wazely.io)

- Test accounts (passwords: ask the user, never store them):
  - Test Company - test@test.com - projects, inventory, POS demos (project 16 "Villa 12 Fit-out - West Bay").
  - Charger Cafe - chargercafe@test.com - POS, recipes/BoM (14 menu items, 27 raw materials), COGS and Raw Material reports.
  - NABCO GROUP (company 148) - real client; only read-only checks unless the user approves.
- Adding live demo data: login-disabled users, placeholder `@import.local` emails (no real emails sent). Write what you added in the month log.
- Data is added through the app (forms or in-page `fetch` with the `X-XSRF-TOKEN` header); Inertia props can be read from `#app` `data-page`.

## Checklist for a change

1. Reproduce the problem first.
2. After the fix: the exact flow in the browser, plus one edge case (empty, zero, wrong value).
3. Smoke tests for the area (`phpunit.smoke.xml`).
4. After deploy: repeat on live, write "LIVE check after deploy @ <commit>" in the log.

## Known gaps (not bugs to fix unless asked)

- Sales invoice / proposal quantities are whole numbers (int columns); purchases allow decimals.
- POS receipt shows "COMPANY NAME" until the company details are filled.
- AI "Generate description" hides the provider's real error.
