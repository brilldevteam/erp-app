# Old AGENTS.md rule sections (before 2026-12-06 split)

Kept for reference. The current rules are in AGENTS.md and docs/agents/.

# ERP Parallel Agent Coordination

This file is the shared source of truth for every AI agent and developer working in this repository. Read it before inspecting or changing code. Update it before ending any session that changes code, data scripts, migrations, configuration, tests, branches, or deployment state.

## Primary Rule

Do not assume another agent's work is absent just because it is not on the current branch. Review this file, `git status`, the current branch, and recent commits before starting. Never overwrite, revert, reformat, or delete another track's changes without explicit approval.

## Active Workstreams

| Track | Owner | Status | Target branch | Scope |
| --- | --- | --- | --- | --- |
| Data correction | Claude | Active | No code branch. SQL scripts live outside the repo in `E:\Doha Workplace\ERP Data Fixes\` (repo stays on `bill-line-expense-accounts` @ `10a5f68f`, already deployed) | Review ERP records against Zoho, correct approved discrepancies, preserve backups, and document every changed record. |
| Zoho import redesign | Codex (app foundation), Claude (mapping/reconciliation) | Active - Phase 2 foundation | `zoho-import-redesign` | Import Zoho-exported Excel files directly into Wazely ERP with mapping, validation, duplicate detection, error reporting, and reconciliation. |
| Security hardening | Codex | Active - Phase 3 pre-deployment passed; production window pending | `security/settings-and-payload-hardening` | Complete Phase 1 secret protection, Phase 2 payload/access hardening, and Phase 3 rotation, testing, and deployment. Total estimate: 6 working days. |

## Security Plan

### Phase 1: Critical Secret Protection - Days 1-3

- Inventory secrets and capture baseline exposure without printing secret values.
- Remove SMTP passwords, AI keys, OAuth secrets, payment secrets, storage credentials, webhook secrets, and similar values from browser/Inertia payloads.
- Replace broad shared settings with explicit context-specific allowlists.
- Keep full secrets server-side only.
- Mask settings forms; blank input keeps the existing secret, while replace and clear are explicit actions.
- Restrict sensitive settings and record changes in an audit trail.

### Phase 2: User Data and Access Hardening - Days 4-5

- Audit quotations, invoices, payments, retainers, deals, projects, and all party selectors.
- Replace full user/customer/vendor records with minimal option resources, normally `id` and `name` only.
- Include email or company name only when the workflow requires it.
- Enforce tenant ownership and correct party type on reads and submitted IDs.
- Test superadmin, company admin, staff, customer, vendor, and production-client access.

### Phase 3: Rotation and Deployment - Day 6

- Back up the production database and configuration.
- Rotate exposed SMTP, AI, OAuth, and shared login credentials.
- Invalidate sessions when required.
- Deploy, clear caches, test integrations and critical ERP workflows, monitor logs, then revoke old credentials.

The security scope covers both editions of the audit in `E:\Doha Workplace\ERP\Security Updates`. Product and UX recommendations are outside this six-day security estimate.

## Workstream Boundaries

### Claude: Data and Import

- Own data-audit worksheets, correction scripts, Zoho column mapping, import parsing, validation, duplicate handling, dry runs, reconciliation, and import reports.
- Never modify production data without an approved correction list, a backup, and a verified dry run.
- Prefer repeatable, idempotent correction/import scripts over manual database edits.
- Never include real credentials or sensitive customer data in this file, commits, logs, screenshots, or prompts.

### Codex: Security

- Own shared settings exposure, secret storage/display behavior, minimal browser payloads, authorization, tenant isolation, security tests, credential-rotation checklist, and security deployment verification.
- Do not change accounting values, Zoho mappings, or correction decisions unless the user explicitly moves that work into the security track.

### Shared Files

Potential overlap includes controllers that build customer/vendor options, import controllers, `HandleInertiaRequests.php`, settings services, user models/resources, tests, and `CHANGELOG.md`. Before editing a shared file, claim it in the Current Claims table. If another active claim exists, coordinate first or work in a different file.


## Required Session Workflow

1. Read this file completely.
2. Run `git status --short`, `git branch --show-current`, and `git log -5 --oneline`.
3. Fetch remote state when network access is available. Do not pull, merge, or rebase automatically.
4. Add or update your claim with branch and exact files/areas before editing.
5. Inspect related changes from the other workstream before modifying shared code.
6. Make narrowly scoped changes. Do not include generated `public/build` assets or `public/hot` unless explicitly requested.
7. Run relevant tests and record exact results below.
8. Update `CHANGELOG.md` when the change affects users, security, data behavior, imports, or deployment.
9. Commit only your work. Do not create a pull request unless explicitly requested.
10. Update the Handoff Log before finishing, even if work is incomplete or blocked.

## Data Safety Rules

- Production corrections require: approved source evidence, pre-change backup, dry-run output, affected-record count, transaction or rollback plan, post-change reconciliation, and reviewer sign-off.
- Imports must support validation before commit and must report accepted, rejected, skipped, and duplicate rows.
- Never silently coerce invalid financial values, dates, currencies, account references, customer/vendor links, invoice numbers, payment allocations, or credit-note applications.
- Security work must never print or store plaintext credentials in tests or logs.
- Database migrations must be backward-safe for deployment and reviewed for rollback behavior.

## Definition of Done

A work item is not complete until its code is committed, tests are recorded, affected workflows are manually checked when applicable, migrations and deployment steps are documented, the changelog is updated when required, and this coordination file contains a handoff entry.

