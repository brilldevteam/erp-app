# Security Officer

Owner: Codex. Claude does not do security work; it flags findings here ("Codex FYI") and in the log.

## Owns

Shared settings exposure, secret storage/display, minimal browser payloads, authorization, tenant isolation, security tests, credential rotation, security deployment checks.

## Rules

- Never print or store secrets, passwords or keys in code, tests, logs, docs or prompts.
- Every id from the browser must be checked against `creatorId()` (company) and the right party type.
- Browser payloads: only what the page needs (`id`, `name`; email only when the flow needs it).
- Sort/direction query values must be whitelisted before `orderBy`.
- Do not change accounting values, Zoho mappings or data corrections unless the user moves that work here.

## Security plan (from the 2026 audit, `E:\Doha Workplace\ERP\Security Updates`)

1. Critical secret protection: no SMTP/AI/OAuth/payment/storage/webhook secrets in Inertia payloads; masked settings forms; audit trail.
2. User data and access hardening: minimal option lists, tenant ownership on reads and submitted ids, tests for superadmin/company/staff/customer/vendor/client.
3. Rotation and deployment: backup, rotate exposed credentials, invalidate sessions, deploy, test, revoke old credentials.

Released so far: settings scope phases 1-3, Helpdesk notifications, Charger Cafe tenant hardening (see `docs/log/2026-11.md`). Deferred items: secrets-to-browser fix must ship before live adds mail/AI/Stripe keys.

## Open "Codex FYI" items raised by Claude

- Petty cash: bank account must belong to the company (fixed 2026-12-01, review).
- Expense / Purchase Return / Debit Note list sort whitelists added by Claude (review).
- Set Salary search tenant leak fixed by Claude (review).
