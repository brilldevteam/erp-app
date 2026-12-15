# Projects (Taskly)

Code: `packages/workdo/Taskly/src/`.

- Project create needs team members (`user_ids`, staff via `emp()` scope). Clients come from the Customers module.
- Category `property` shows property info: Qatar address (zone/street/building), plot number, property number, map link and QR.
- Contractors are vendors (main contractor + subcontractors with a parent contract). A deleted vendor shows "Vendor removed".
- Sections on the project page (`Project/View.tsx`): overview, milestones, tasks, bugs, contractors, files, activity.

## Milestones

- Statuses: Incomplete, Ongoing, Complete (`UpdateMilestoneRequest`).
- Incomplete forces progress 0, Complete forces 100 (`ProjectController::updateMilestone`); only Ongoing keeps the typed progress, and it must be 1-99 ("Set the progress of an ongoing milestone (1-99%).").
- Edit modal: slider disabled unless Ongoing.
- Permissions: `manage-/create-/edit-/delete-project-milestone`. The Staff role has none by default; the company admin grants them in Roles. Without `manage-project-milestone` the section is hidden.

## Construction: BOQ, progress claims, retention (added 2026-12-15)

- Only for industries in `config/industries.php` `boq_industries` (`construction`); `Industry::allowsBoq()` is checked in every action (others get 404, or the page guard redirects first). Button "BOQ and claims" on the project page (`Project/View.tsx`) when industry is construction and the user has `manage-project-boq`.
- Tables (migration `2026_12_15_000001_create_project_boq_and_claims_tables`): `project_boq_terms` (retention % per project, default 10), `project_boq_items` (section/item, qty x rate), `project_claims` (+ `project_claim_items`), `project_retention_releases`. Code: `Http/Controllers/ProjectBoqController.php`, `Services/BoqClaimCalculator.php` (pure money rules), pages `Resources/js/Pages/ProjectBoq/Index.tsx` and `Claim.tsx`, routes `project.boq`, `project.claims.*`, `project.retention.release`.
- Claim = CUMULATIVE percent complete per BOQ line. This claim = cumulative amount minus what earlier CERTIFIED claims paid. Retention = claim's retention % (snapshot of the project's % when the claim is opened) of this claim's gross. Net due = gross - retention. Rounded per line to 2 decimals. Amounts are always recalculated on the server; the browser only sends percents.
- Rules: one draft claim at a time; a line cannot go below what earlier claims paid; a claim with nothing new cannot be certified; certified claims never change and cannot be deleted; the BOQ and the retention % are fixed after the first certified claim (changes go through variation orders); retention released can never exceed retention held (serialised with a row lock).
- While a draft claim is open, the BOQ lines, CSV import and retention rate are locked (`noDraftClaim`), because the claim copied them. Paid percent always comes from `BoqClaimCalculator::percentOf` (100 only when fully paid); a line left at that percent claims exactly 0.
- Permissions (`Support/BoqPermissions.php`, seeder + migration `..._000002_grant_boq_permissions` give them to the company role): `manage-project-boq`, `edit-project-boq`, `create-project-claims`, `certify-project-claims`, `release-project-retention`.
- Tracking only: NO journals are posted and claims link to a draft sales invoice (below); `project_claims.project_payment_id` stays reserved and unused (Project Payments are milestone based, not claim based). Next steps: retention receivable journal (needs an accountant), 
- Tests: `tests/Smoke/ConstructionBoqTest.php`.

### Variation orders (added 2026-12-16)

- A variation (`project_variations`, lines in `project_variation_lines`, migration `2026_12_16_000001_create_project_variations_tables`) holds lines that ADD a new BOQ line (quantity > 0, rate) or ADJUST an existing line (signed quantity change; negative = omission, at the line's current rate). Controller `ProjectVariationController`, page `ProjectBoq/Variation.tsx`, routes `project.variations.*`.
- Draft -> approved or rejected. Nothing in the BOQ changes until approval; approval applies all lines in one transaction (new lines get `project_boq_items.variation_id`, shown as "VO n" and not editable directly). Approved variations are final and cannot be deleted.
- Approval is refused when: a draft claim is open (its amounts came from the old BOQ), a line would go below zero, or a line would fall below what certified claims already paid for it. Next claims pick up new/changed lines automatically; earlier certified claims never change.
- BOQ page shows original contract, approved variations and revised contract sum. Permission `approve-project-variations` (new; migration `2026_12_16_000002_grant_variation_permission` gives it to the company role); creating/editing a draft uses `edit-project-boq`.
- Not built: changing a line's rate through a variation, attaching documents, client approval workflow.

### Claim to invoice (added 2026-12-17)

- A certified claim with net due > 0 gets a "Create draft invoice" form on its page (`ProjectBoqController::invoiceClaim`, route `project.claims.invoice`, column `project_claims.sales_invoice_id`, migration `2026_12_17_000001_add_sales_invoice_to_project_claims`). Needs `certify-project-claims` + `create-sales-invoices` and a customer from the company's accounting customers (a project client is preselected when it is one).
- It makes ONE draft service invoice through `SalesInvoiceService::create`: a single line "Progress claim N - project" for the **net due** (gross less retention), base currency, due in 30 days, tax 0, notes carry gross/retention/net. Nothing is posted: the accountant reviews, adds tax if needed and posts it in Sales. The `CreateSalesInvoice` integration event is not dispatched (it needs the form request).
- One invoice per claim. If the draft invoice is later deleted, the claim can be invoiced again (a link to a missing invoice counts as no link).
- Retention is NOT invoiced or journaled here; it stays in the project retention ledger. A retention receivable entry and invoicing the released retention still need an accountant's decision.

### CSV import and printing (added 2026-12-18)

- BOQ page has "Import lines from CSV" (`ProjectBoqController::importCsv`, route `project.boq.import`, throttle 10/min; template at `project.boq.template`). Needs `edit-project-boq`, an unlocked BOQ (no certified claim), file <= 1 MB, `.csv`/`.txt`, UTF-8 (BOM ok), <= 2000 rows. Columns by header name in any order: type (section|item), code, description, unit, quantity, rate (aliases: qty, uom, unit rate, price, item, ...). Comma or semicolon separated (semicolon files use decimal commas). Without a type column a row with no quantity and no rate is a section.
- All or nothing: the whole file is validated first; any bad row (empty description, non-number, negative, over-long text, unknown type) aborts with up to 30 "Row n: ..." messages and nothing is saved. Lines are appended after the existing ones in one transaction.
- Printing: the BOQ page and the claim page have a Print button. `resources/css/app.css` has an `@media print` rule that hides everything except `#boq-print-area` (the page content, with a company/title/date header shown only in print). Reuse the same id on other pages to get the same behaviour.
- Print rules: everything outside `#boq-print-area` is removed and its parent frames stop scrolling, otherwise only page 1 prints. Use `PrintInput` (not `Input`) for values inside that area: it prints as text.

