# WorkDo Dash update 7.5 -> 8.7 (started 2026-12-06)

Source files (local PC): `E:\Doha Workplace\ERP\Update\`
- `ZIP/main-file` = core 8.7 (app, resources, core addons Account, Hrm, LandingPage, Lead, Paypal, Pos, ProductService, Stripe, Taskly)
- `Update/` = 20 addon updates (AIAssistant 5.1 -> 5.2 checked first)
- `Zero addons/` = 5 addons we do not have (install only if the user wants)

## Method (keep both our custom code and WorkDo changes)

1. UI work committed locally on `country-dropdown-2026-12-04` (e192a6d0a), not pushed.
2. Local branch `workdo-update-2026-12` made from it. Not pushed until the user says the update is finished.
3. Vendor branch `vendor/workdo-8.7` (worktree `E:\Doha Workplace\GIT\erp-vendor-wt`) = original base commit 1c846a5a5 (7.5) + clean 8.7 files (commit 3b30c353b). Excluded: vendor/, node_modules/, public/, storage/, .env. `.gitignore` kept.
4. `git merge --no-commit vendor/workdo-8.7` into `workdo-update-2026-12`: git keeps both sides where they do not overlap; only real clashes are left.
5. Every clash resolved by hand: keep our custom behaviour + security fixes, add WorkDo's change.
6. Security pass on every WorkDo change we take (raw orderBy/whereRaw with input, `$request->all()` mass assignment, missing permission/company scope checks, secrets sent to the browser, `dangerouslySetInnerHTML`, phpinfo, old package versions). Fix before it lands; list fixes for Codex.
7. Keep our package versions (jspdf 4, html2pdf 0.14, tiptap 3.31, dompurify, fonts); add only new WorkDo packages (x-data-spreadsheet). Rebuild package-lock.json.
8. Never re-run PermissionRoleSeeder / DefultSetting on live; add only new permissions/settings.
9. tsc + build + smoke tests + browser checks per area; then the 20 addons the same way.

## Status

- Merge result: 360 clashing files, 1,207 clash spots. Auto-resolved 209 safe spots (only our dark-mode classes or whitespace differ). 348 files still open.
- Open by type: about 674 real logic/UI clashes, 214 WorkDo small change + our dark mode, 58 translation clashes, 6 files WorkDo deleted but we changed (Hrm EmployeeTransfers/StatusModal, HrmDocuments/View, Hrm Pages/Index, LandingPage AddonCard, Lead Leads/View, Stripe StripePayment), package-lock.json.
- New migrations from WorkDo: users.layout_direction, sales_proposals.type (both guarded with hasColumn).
- Area order: app/routes/config -> resources (core screens) -> Account -> Pos -> ProductService -> Taskly -> Lead -> Hrm -> LandingPage -> Stripe/Paypal -> translations.

## Area 1 done: app / routes / config / database (2026-12-06)

Kept ours (custom or safer):
- Web login (`LoginRequest`): kept our rate limit, portal party checks, generic error. WorkDo 8.7 login loops users with the same email, drops the rate limit and says "This email doesn't match" (user enumeration). Took only: captcha only when GoogleCaptcha add-on is active.
- Email stays unique across all companies (StoreUser/UpdateUser requests, `UserCreationService::rules`), to match our login.
- Registration: no welcome email with the password in plain text (we removed it before). Took WorkDo's redirect to the chosen plan after sign-up.
- Sales Invoice / Purchase Invoice / Proposal / Warehouse / Users lists: kept our list methods (new list UI, Zoho overdue rules). WorkDo's list dashboards (customer summaries, stock value, kanban board) not taken.
- Purchase invoice product picker keeps services (bills buy services / expense lines). WorkDo hides services.
- Proposal: item quantity stays required (WorkDo made it nullable but multiplies it). Convert-to-invoice keeps our warehouse (WorkDo falls back to warehouse 1, which may be another company's).
- `x-data-spreadsheet` stays removed (removed in our vulnerable-dependency update); package-lock = ours.
- `config/verification.php`: name `wazely.io`, version 8.7.

Taken from WorkDo (merged with ours):
- Proposal type product/service (`type` nullable, default product; warehouse optional; services list endpoint).
- API login: one token per module/device name + our token version check.
- Plan assignment: total_user logic + our job-based plan setup + client/vendor excluded from user limits.
- New settings: fontFamily, login page text (authHeadline etc.), per-user layout_direction; translation cache; user admin hub, toggle status, assign plan; order receipt; messenger unread count; plan package settings; PermissionRoleSeeder `view-admin-hub` (do not re-run the seeder on live; add the permission only).

Security fixes applied to WorkDo code:
1. `routes/web.php`: removed public `/storage-link` route (anyone could run storage:unlink/link).
2. `SettingController::updateAuthPageSettings`: saved any submitted key -> now known keys only (`auth_page` list + Arr::only).
3. `UserController::adminHub`: super admin only + sort whitelist (raw orderBy from request).
4. `UserController::toggleStatus`: cannot disable yourself or the company owner; int company check.
5. `OrderController::receipt`: sent all company settings to the browser -> BrowserSettingsPayloadService::shared(); company check by creatorId().
6. `PasswordResetLinkController`: WorkDo dropped the ValidationException import but still throws it (crash) -> import restored.
7. New browser-safe keys added to BrowserSettingsPayloadService (fontFamily, auth*), new setting keys added to SETTING_KEYS whitelist.

Codex FYI (pre-existing, not changed): API login does not check is_enable_login / is_disable.

## Area 2 done: resources (core screens) (2026-12-06)

Kept ours (custom design or custom logic):
- Login page + auth layout (our design, password eye, social login, flash error). WorkDo's new login design and "Auth Page Settings" (headline/stats text) not used, so that settings menu item is left out. Other WorkDo auth pages can still pass `eyebrow` (ignored).
- Sidebar menu look (nav-main), user menu, header layout (workspace menu, app switcher, AI agent button).
- Our new list pages: Sales/Purchase invoices, Proposals, Invoice/Purchase returns, Transfers, Warehouses, Users (company). Our create pages for Sales/Purchase invoices and warehouses.
- View pages: Sales/Purchase invoices, both returns, proposals (ours have payment dialog, status history, revert, multi-currency, contact email). WorkDo's View redesign not taken.
- Invoice/Bill print pages (our document templates).
- Pusher settings (secret is never sent back, clear option). Helpdesk ticket statuses/requester.
- Page loader removed (we removed it before); profile page without the password card (password lives in Security Settings).
- Date picker keeps our date-only parsing (plus WorkDo's UTC normalise).

Taken from WorkDo:
- Header: messenger unread count, recent pages, calculator, fullscreen button (inside our header).
- "/" key focuses the menu search; Escape clears it.
- UI kit: password show/hide on every password field, dialog open animation, table/card fade-in, RTL fixes (start/end), select search keeps focus, sidebar RTL + remembers open state; our colours kept on top.
- New toast style, progress bar uses the theme colour, chart tooltip dark mode, list toolbar CSS, settings/setup sidebar CSS.
- Proposal product/service type on Create/Edit (warehouse shown only for product; product wise still lists all products as before).
- Brand settings: font family; layout direction moved to the user (users.layout_direction), `<html dir>` set from it.
- Responsive list toolbars on small pages (categories, templates, coupons, bank transfer, login history, roles, modules, media library) with our dark-mode classes re-added.
- SuperAdmin dashboard and Messenger page: WorkDo version (ours only had dark-mode classes).

Security check on WorkDo frontend code: no new unsafe HTML (icon-picker uses fixed SVG strings; ticket and plan HTML already go through sanitizeHtml). `messenger.unread-count` checks `manage-messenger` and only counts the user's own messages.

## Area 3 done: Account (2026-12-06)

Kept ours:
- Bank accounts / transactions, customers, vendors (our portal-access model; WorkDo's user-linked customers via UserCreationService not taken), all our list pages, payments create pages, credit/debit notes, invoice aging, chart of accounts, customer/vendor detail reports, company/staff dashboards.
- Account URL stays `/account` (WorkDo moved it to `/account/dashboard`; workspace `module-rules.json` uses `/account`).
- JournalService: our petty cash, payroll bank check, array_merge fixes.

Taken from WorkDo:
- ~30 extra BankAccountFieldUpdate events, UpdateUser -> UpdateUserListener (contact sync).
- Project payment journal (Dr Bank, Cr 4200 Service Revenue) + bank entry; POS return journal/refund + COGS; POS sale journal total = subtotal - discount + tax.
- Vendor dashboard: total expenses + debit notes. Client/Vendor dashboards: WorkDo design.
- Migrations only got hasTable guards; permission name fixes for categories (already in seeder).

Security fixes on WorkDo code:
1. `UpdateUserListener`: does not copy `@import.local` placeholder emails onto the customer/vendor contact; mobile updated only when filled.

## Area 4 done: POS (2026-12-06)

New from WorkDo: billing counters (each has its bank/cash account), POS discounts (per product or category, % or fixed, min qty, dates), POS returns (draft -> approved (refund + journal) -> completed (stock back)), new POS sale screen (own dark mode), dashboards with counter stats, reports with discount/return tabs.

Kept ours: sale saved in one DB transaction, prices from the product (not the browser), void sale (stock + money + journals back), dashboard counts completed sales by sale date, sales report filters/summary/sales list tab, Raw Material + COGS reports, PosOrder/Show (void button, customer contact) + new item discount column, error toast on failed sale, `@import.local` emails hidden in the customer list.

How it fits together:
- A billing counter is now required on every sale. The sale's bank/cash account is taken from the counter on the server. Accounting on -> the counter must have an account.
- Payment row: discount = sum of item discounts, bank amount = net total (journal uses subtotal - discount + tax).

Security fixes on WorkDo code:
1. Sale: item discount was taken from the browser -> worked out again on the server from the active discount rules.
2. Sale: billing counter must be this company's active counter; bank account comes from the counter (browser value ignored).
3. Billing counters: bank account must be this company's (could point sales at another company's account); counter code unique per company (was global); sort direction + page size limited.
4. Discounts: product/category IDs limited to this company (also in the fixed-price check); sort/page size limited.
5. Returns: sale must be this company's, completed and (for clients) their own; product, price and quantity taken from the original sale (browser sent its own price, no quantity limit); total returned cannot exceed sold; created in one transaction; approve/complete now check company + access (had no company check); approve/complete run in a transaction; tax lookups company-scoped; voided sales not offered for return.
6. Void sale refuses when a non-cancelled return exists (would refund twice).
7. Print sale: added company check (any company's sale could be printed by ID).
8. `pos_returns.return_number`: unique per company (was global while numbers restart per company -> 2nd company's first return would fail).

Live notes: new POS permissions (billing counters, discounts, returns: manage/create/edit/delete/view, approve/complete, manage-any/own-pos-returns) must be added without re-running the seeders. Each company must create a billing counter (with its bank/cash account) before the next POS sale.

## Area 5 done: ProductService (2026-12-06)

Kept ours: Products/Services split pages (Index/Create/Edit/Show), stock page (list-kit, adjust stock, movements), recipes routes, purchase picker keeps services. WorkDo's grid cards, stock sidebar and back buttons not taken.
Taken: SKU unique inside the company (only when filled; services can have none). Items API returns warehouse stocks.
Removed: WorkDo's extra "all products" load on the stock page (our page does not use it).

## Area 6 done: Taskly (2026-12-06)

Kept ours: video production access + Production buttons, project categories/property info, contractors, milestone Ongoing status, "create here" links only when the list is empty.
Taken: new dashboards (WorkDo dark mode, our neumorphic class), project grid cards, task/bug/milestone counts and cost-over-budget badge, Gantt chart + calendar buttons, milestone view, project payments (new), responsive list toolbars, project date-range filter (ours sent `date`, server reads date_from/date_to), Reports pages, bug Kanban.
Fixes: Tasks page Create button was shown twice (kept one); Calendar/Gantt buttons crashed on the all-tasks list (no project) -> only shown inside a project; "Create user" link button no longer submits the form.

Security fixes on WorkDo code:
1. Projects list: sort column whitelisted (raw orderBy from the URL), page size limited.
2. Project payments: delete and post had no company check (post would write journals for another company's payment) -> company + access check; post runs in a transaction.
3. Project payments: project, customer, bank account limited to this company; milestones must belong to the chosen project.
4. Project payments: milestone lookup only for this company's projects (leaked other companies' milestones); sort/page size limited.

Live notes: new permissions for project payments (manage/create/edit/delete/view/post, manage-any/own-project-payments) to add without the seeder.

## Area 7 done: Lead / CRM (2026-12-06)

Taken: WorkDo pages with their own dark mode (our dark classes added where theirs had none), new dashboards (our neumorphic class kept), dashboard stats from WorkDo plus our user/client counts.
Kept ours: LeadController (company-scoped lookups). Removed: Leads/View.tsx (WorkDo deleted it, nothing uses it).

Security fixes on WorkDo code:
1. Deals and Leads lists: sort column whitelisted (raw orderBy from the URL), direction only asc/desc, page size limited.

## Area 8 done: Stripe / PayPal (2026-12-06)

Kept our Stripe button text ("Credit/Debit Card"). PayPal: WorkDo + our dark classes. Removed StripePayment.tsx (unused).

## Area 9 done: LandingPage (2026-12-06)

Taken: WorkDo pages (+ our dark classes), hero left/right image + video fields. Rebrand kept: 'WorkDo Dash' -> 'wazely.io', workdodash.com -> wazely.io; seeder title 'Transform Your Business with *wazely.io*', our hero image. Removed AddonCard.tsx (unused).

Security fixes on WorkDo code:
1. Image upload: SVG no longer allowed (can carry script); file extension taken from the real file type and whitelisted, not the uploaded name; `.svg` removed from 6 settings file pickers.

## Area 10 done: Hrm (2026-12-06)

Kept ours: all 20 list pages, StatusModal + HrmDocuments/View (our lists use them), Employees/Show (attendance history), our staff time clock (AttendanceController, Attendance model intervals/corrections/action logs, attendance permissions), HRM dashboards (time clock card, today's attendance), Events calendar, Promotions view, Award summary cards, HRM documents list.
Taken: new employee form "New user" option (creates the login in the same transaction), HR edit syncs the user's name/email/mobile, employee address block (ours) inside WorkDo's form, company policies (new), leave half-day, leave/holiday/event calendar pages (calendar is now the main URL, list moved to /list-view, route names unchanged), payroll moved into WorkDo's PayrollCalculationService, payslip leave breakdown + signature buttons, document folder browser, resignation/termination pickers hide people who already have one (HR staff still shown).
Fixes: WorkDo renamed the Employee `shift` relation to `shiftData` -> our attendance code and Employees/Show updated (manual attendance now stores the shift id, not the shift object). POS dashboard keeps today/week/month sales. HRM documents list rebuilt from ours (merged version crashed).

Not taken (danger): WorkDo migration `2026_01_15_000000_modify_attendances_table_time_only` drops clock_in/clock_out and re-adds them as TIME -> would wipe every recorded clock time and break night shifts. File kept as a no-op so it is marked as run.

Security fixes on WorkDo code:
1. Company policies: edit/delete had no company check (any company's policy by ID) -> company + any/own check; branch limited to this company; sort whitelisted, direction asc/desc, page size limited.
2. Complaint re-open (`recomplaint`): no company check -> 404 for other companies.
3. Document folder browser: category must be this company's.
4. Employee requests: shift, user, branch, department, designation, document type IDs limited to this company.
5. Removed 2 WorkDo routes that point to methods that do not exist (promotions get-employee-details, hrm-documents category) -> were 500 errors.

Live notes: new permissions (company policies manage/any/own/view/create/edit/delete, reopen-complaints) to add without the seeder. New migrations: leave half-day, company_policies, payroll unpaid-holiday + leave breakdown (all additive).

## Checks after all areas (2026-12-06)

- 0 conflict markers; 282 changed PHP files lint clean; app boots, 1404 routes, every route has a method (only old resource create/show/edit stubs).
- tsc clean (fixed 3 type errors from the core merge); build OK (fixed Taskly Project/View missing `async`).
- Local migrations ran (20, all additive; attendance one is a no-op).
- Smoke: 174 tests. POS tests updated for the required billing counter (counter in test setup; a counter without a bank refuses the sale even if the browser sends a bank). Sale server now always uses the counter's bank (browser bank ignored even when the counter has none).
- 2 smoke failures not from the merge: WorkspaceDefaultTest uses user 1215 as "other company" but it is a client in this DB copy; WorkspacePhase2Test invoice is dated 40 days ago and no longer in the newest-6 list.
- Behaviour change for the user: WorkDo replaced the cashier's manual sale discount with discount rules (POS > Discounts). The new sale screen has no manual discount box.

## Addon 1 done: AIAssistant 5.1 -> 5.2 (2026-12-06)

Method: 5.2 files committed on `vendor/workdo-8.7` (0e1e0a46f), then merged into `workdo-update-2026-12`.
Taken: newer model lists (OpenAI gpt-4o/4.1/o3/o4-mini, Claude 4.5/4.6, Gemini 2.0/2.5), result picker with its own dark mode, max-height scroll, Anthropic/Google now return several different results (one call each), seeder prompt changes (sales invoice/order item prompts removed, support custom page title added), new translations.
Kept ours: settings save keeps our secret audit (`recordSubmittedSecret`) and message.
Fixes on WorkDo code:
1. Two model names were glued into one string ('gpt-3.5-turbo, gpt-4o', 'claude-3-5-haiku-latest, claude-opus-4-8') -> split.
2. Security/cost: result count came from the browser with no limit, and each result is now a separate paid API call -> limited to 1-5 on the server.
Live notes: no migrations, no new permissions. Do not re-run AIPromptSeeder on live.
Checks: tsc + build OK, smoke 172/174 (same 2 old test-data failures).

AIAssistant test pass (2026-12-06, user asked "test everything"):
- More fixes: answer length from the browser had no limit (now 50-500 like the slider; a missing value crashed), creativity limited to low/medium/high, OpenAI o3/o4-mini (new in WorkDo's list) were always rejected (sent max_tokens + temperature) -> now max_completion_tokens.
- New `tests/Smoke/AIAssistantTest.php` (11 tests, AI providers faked, no paid calls): own company key only (never another company's), result count max 5 and length max 500, missing settings, o-series fields, Anthropic max 5 calls, Google one result per call, no key -> clear error and no call, provider error -> message not crash, settings save keeps the stored key, unknown keys rejected, staff without permission cannot change the key, model list has no glued names and no key in the response.
- Real call with company 4's saved key reached OpenAI but OpenAI rejected the key (old key in the local copy). Local PHP also has no SSL certificate bundle (needed -d curl.cainfo for the test). Customer keys (148, 664) not used.
- Full smoke 183/185 (same 2 old test-data failures).

## Addon 2 done: AIBusinessAdvisor 1.1, new addon (2026-12-07)

What it does: once a day sends a company's totals (sales, expenses, stock, staff counts) to the AI provider saved in its AI Agent settings, with the company's own key, and shows a health score, alerts and advice. Off until the superadmin turns on "AI Advisor" in Settings.

Security fixes (for Codex):
- The daily run took every company with a saved AI Agent key, even without the addon. Now only companies with the addon and a valid plan.
- One analysis per company per day: lock, unique index (created_by, analysis_date), and at most 3 failed (possibly paid) attempts a day. The AI call is no longer inside a database transaction.
- AI answer is checked before saving (allowed values, lengths, number of items).
- Google key moved from the URL to a header. Provider error bodies, AI answers and business figures are no longer logged.
- Raw company figures (`raw_metrics`) no longer sent to the browser; date filter validated.
- Platform settings can be saved only by the superadmin. Employee name no longer sent to the AI.
- Removed `DailyHealthScoreTestSeeder` (test data).

Other fixes:
- Income and expenses now follow the Profit & Loss report (accounts 4000-4999 / 5000-5999). WorkDo added invoices and their payments together (double) and missed the Zoho journals.
- Draft invoices no longer count as overdue; "overdue" invoices and bills count in receivable/payable; foreign currency uses the exchange rate; services are not "out of stock"; project budget not multiplied by milestones; month figures also check the year.
- Refresh says the real result (it always said "completed"); it shows when today has no analysis; OpenAI reasoning models work; missing currency no longer stops the run.
- Superadmin settings page shows the saved switch (added to `BrowserSettingsPayloadService`, superadmin only).

Live: enable it in Add-on Manager (runs its 4 migrations and adds only its 3 permissions; also clears the cache), then add it to the wanted plans/companies. The daily run needs the Laravel scheduler cron.

Tests: `tests/Smoke/AIBusinessAdvisorTest.php` (12, AI faked).

## Addon 3 done: Appointment 5.0 -> 5.2 (2026-12-07)

WorkDo rewrote almost every file, so 5.2 was taken whole and our changes were put back: no double booking, wazely.io name, menu position, cleaned HTML on privacy/terms, dark mode on the public pages. New from WorkDo: new dashboard, calendar, appointment cards, question cards, callback cancel reason, language menu on the public pages, separate permissions for each settings page. The old Contact page is gone.

Security fixes (for Codex):
- Public pages: only display settings go to the browser (was: all company settings with AI keys; hotfixed on live the same day).
- A booking form works only under its own company's link, and only while enabled. Another company's question names no longer show.
- Cancelling a callback needs the booking number (an ID alone could be guessed). Callback rules checked on the server. Booking numbers are random (were time-based).
- Public forms limited to 20 posts a minute; text lengths and times checked; language from the visitor checked.
- Assigned user and questions must belong to the same company; list sorting limited to real columns (some columns crashed).
- Broken default logo on the public pages fixed (shows icon + title).

Live: run the 1 new migration (cancel reason) and `php artisan package:seed Appointment` (adds only missing permissions, templates, notifications; clears the cache). Without the new permissions the Appointment settings pages are closed. Custom staff roles need the new ones ticked by hand. The footer text "WorkDo Dash" is saved data: each company changes it in Appointment > System Setup > Brand Settings.

Tests: `tests/Smoke/AppointmentTest.php` (6).

## Addon 4 done: Assets 5.0 -> 5.2 (2026-12-07)

New from WorkDo: summary cards, card view, more filters, depreciation charts and a depreciation details window. Kept ours: search by location and category, newest purchase first, sortable columns, country dropdown, dark mode, menu position, wazely.io name.

Security fixes (for Codex):
- New in 5.2: the location search returned other companies' locations (ungrouped OR). Grouped.
- Asset, user, location and category IDs in the forms must belong to the same company.
- The user and asset pick lists need an assignment permission. Assignment rows send only id, name and email of the user (was the whole user record).
- Sorting only by known columns, date filters only real dates, amount limits (bad values crashed).

Other fixes:
- WorkDo moved five pages from `/assets/...` to `/asset/...`, which put them under Admin > More in the workspace menu. Old addresses kept.
- An assigned asset cannot be assigned again; a returned one cannot be returned twice.
- Depreciation chart showed only assets that started this year. Now real monthly and total depreciation, no hardcoded dollar sign. Status chart was empty for assets without depreciation yet.

Known, not changed (same in 5.0): each record's accumulated depreciation and book value are calculated only when it is saved, so they get old and can differ from the chart.

Live: no migrations. `php artisan package:seed Assets` adds the 1 new permission (view-asset-depreciation); tick it by hand for custom staff roles.

Tests: `tests/Smoke/AssetsTest.php` (6).

## Addon 5 done: BudgetPlanner 5.0 -> 5.2 (2026-12-07)

New from WorkDo: AI button on budget and period names, "create" links in the forms, five cards per row, only active accounts in allocations, places for add-ons we do not have (Google Drive, OneDrive, calendar, custom fields). Kept ours: spending refreshed when a budget is activated, company checks, dark mode, menu position, wazely.io name. Also kept: the budget and date filters WorkDo removed from Allocations and Monitoring.

Security fixes (for Codex). The first two are old bugs, ALSO ON LIVE (no allocation or monitoring records in the local copy of live data, so no hotfix made):
- Allocation search: ungrouped OR returned other companies' allocations.
- Monitoring list had no company filter: staff with only manage-budget-monitoring saw every company. Company owners missed budgets made by their staff.
- Budget, account and period IDs in the forms must belong to the same company. Approver: only id and name sent. Sorting only by known columns.

Other fixes: removed WorkDo's category routes (their controller does not exist); form links no longer submit the form; moving an allocation also corrects the old budget's total; a budget overspent more than about 11 times no longer stops journals from posting.

Live: no migrations, no new permissions.

Tests: `tests/Smoke/BudgetPlannerTest.php` (6).

## Addon 6 done: Contract 5.0 -> 5.3 (2026-12-07)

New from WorkDo: summary cards with "Expiring Soon", progress bar in the list, new contract page, new preview and PDF, date range filter, renewal progress, AI/custom fields, "create" links in the form. WorkDo removed the grid view and the status menu on the contract page (status is changed in the list). Kept ours: Scope of Work, Amount Paid, Remaining Balance (WorkDo's new save code dropped them), short PDF names, cleaned HTML, dark mode, menu position, wazely.io name, and the old `/contract` addresses (WorkDo moved them to `/contracts`).

Security fixes (for Codex). All except the PDF and attachment-name ones are old problems, also on live:
- Staff and clients limited to their own contracts could edit, delete, sign or comment on any contract of the company by its ID, and change other people's comments, notes, renewals and attachments. The server now follows the same rules as the screen (`Contract::visible()`, `ownsEntry()`).
- The new PDF put user-written text in the page as HTML. Cleaned. A signature must be a real PNG/JPEG picture.
- User and contract type must belong to the same company. Attachments only from the company's own media (WorkDo's name lookup read all companies).
- Contract settings saved any setting key sent to them; now only the prefix.
- Users are sent with id, name and avatar only; contract types no longer send whole contracts. Sorting only by known columns; amounts, dates and status checked.

Other fixes:
- Saving the description moved both contract dates back one day (dates went to the page as UTC times). Old bug, also in the live code. Dates are now plain dates.
- An empty Amount Paid crashed the save. A copied contract now keeps its Scope of Work.
- PDF showed dollars instead of the company currency. Contracts without a user crashed the preview. Deleting a missing contract crashed.
- Contracts that already started can still be entered (WorkDo allowed only today or later). Earlier renewals can be edited. Filters stay when changing page. Reactivating the add-on no longer resets the contract prefix.

Live: no migrations, no new permissions.

Tests: `tests/Smoke/ContractTest.php` (6).

## Addon 7 done: ContractTemplate 5.0 -> 5.2 (2026-12-07)

New from WorkDo: card list with a small document picture and status tabs, new template page, new preview and PDF, one window for duplicate and both converts, "create" links in the form. Kept ours: cleaned HTML, dark mode, short PDF names, wazely.io name.

Security fixes (for Codex):
- Anyone with a template permission could edit, change the status of, duplicate or convert any template of the company by its ID, and the template page could also change or copy real contracts. All actions now use `Contract::visibleTemplates()` (and `Contract::visible()` for contract to template).
- Comments and notes: no check who wrote them, and real contract comments could be changed here. Now own entries only (the owner: all), on a template the person can open. Attachments only from the company's own media.
- Copying comments, notes and files took ones the person is not allowed to see. Now only visible ones.
- Contract type and user must belong to the same company. Amount checked. Sorting only by known columns. Users are sent with id and name (avatar for comments).
- Description and subject cleaned in the list picture, page, preview and PDF.

Other fixes:
- The company owner could not open, preview or delete templates made by staff.
- Scope of Work is kept when duplicating and converting.
- PDF shows the company currency and date format. Empty dates show the placeholder. Dates before today are allowed. "Convert to Contract" shows only with the permission.
- `/contract-templates/create` and `/{id}/edit` crashed (no such page); removed.

WorkDo no longer gives template permissions to new staff and client roles by itself; existing roles keep theirs.

Live: no migrations, no new permissions.

Tests: `tests/Smoke/ContractTemplateTest.php` (5).

## Addon 8 done: DoubleEntry 5.0 -> 5.3 (2026-12-07)

New from WorkDo: better mobile, dark and right-to-left layouts on all reports, Back button on comparisons, Google Drive/OneDrive buttons on the balance sheet list, journals list in Ledger Summary with draft journals (create, edit, post, delete). Kept ours: Excel/PDF downloads, account transaction links, balance sheet periods, Trial Balance columns, date filters, dark mode.

Ledger Summary has two tabs: our ledger lines (default) and WorkDo's journals (`?view=journals`).

Security fixes (for Codex):
- Draft journals had no permission checks. Now `create-journal-entries` and `delete-journal-entries`.
- The account list showed accounts of ALL companies and accepted them. Now only the own company's active accounts; contacts too.
- Finalize and Add Note on a balance sheet worked on other companies' balance sheets by ID. THIS HOLE IS ALSO ON LIVE until the update ships.
- Posting is locked, so a double click cannot post twice. Sorting only by known columns. Journal search stays inside the company.

Other fixes: one side per line and exact balance, date no longer moves a day, post asks for confirmation, WorkDo's missing journal page opens the Accounting one.

Not fixed (older problems):
- **Year-End Close is unsafe. Do not use it.** It uses the running `current_balance` (Accounting journals do not update it), then writes `opening_balance` while reports still add all journals, so balances double. It can also run twice.
- Accounting > Journal Entries does not update `current_balance`. A journal posted from Ledger Summary and deleted there leaves the running total wrong. Reports read journal lines and stay right.

Live: no migrations, no new permissions.

Tests: `tests/Smoke/DoubleEntryTest.php` (5).

## Addon 9 done: EInvoice 5.0, nothing new from WorkDo (2026-12-07)

The upload is identical to the version we already have. Kept ours: company check on the download, dark mode, rebrand.

Security fixes (for Codex). ALSO ON LIVE until the update ships:
- The settings form saved ANY setting name sent to it, so a person with `edit-einvoice-settings` could overwrite other company settings. Now only its four fields.
- The download checked only `view-sales-invoices`: a client or staff member could get any invoice of the company by ID. Now it needs `manage-einvoice` and follows the invoice page rule (any or own).
- The download sent the whole customer and all invoice lines with products. Now only the fields used in the file.
- Values are escaped in the XML file.

Other fixes: the file named the customer as the seller (now our company), dates always YYYY-MM-DD, invoice currency used, buyer country filled. Editing or importing a customer emptied its electronic address (listeners and `CustomerForm.tsx`).

Not fixed: the XML is WorkDo's simple version (one line per invoice, tax rates added together, seller country from the first two letters of its name). Not checked against the Peppol rules; do not send it to a tax authority without a check.

Live: no migrations, no new permissions.

Tests: `tests/Smoke/EInvoiceTest.php` (4).

## Addon 10 done: Goal 5.0 -> 5.3 (2026-12-08)

New from WorkDo: cards view for milestones, better mobile and filter layouts, AI button on descriptions and notes, custom fields on goals and milestones, goal search on tracking, shortcuts to create a category or goal. Kept ours: company checks, dark mode (added to the new parts too), menu group, rebrand.

Security fixes (for Codex). ALSO ON LIVE until the update ships:
- People with only "own" permissions could open, edit, activate or delete any goal, milestone, contribution, tracking row or category of the company by ID. Now `ChecksGoalAccess` (same rule as the lists).
- A goal could use another company's category or account. Automatic contributions now also stay inside the journal's company.
- The milestone error told another company's goal target.
- Sorting only by known columns. Account and category are sent with id and name only.

Other fixes:
- Moving a contribution to another goal, or deleting it, left goal amounts, milestones and status wrong. Now one locked transaction (`GoalService::changeGoalContribution`, `removeGoalContribution`).
- Adding to a goal that already reached its target crashed. Statuses the database does not have are refused.
- Saving a goal set its current amount to 0 and crashed with account None; saving a milestone set its achieved amount to 0.
- Deleting a category deleted its goals and contributions; now refused while in use.
- Dates no longer move a day. Automatic contributions work without a signed-in user.

Live: no migrations, no new permissions.

Tests: `tests/Smoke/GoalTest.php` (5).

## Addon 11 done: NoticeBoard 1.1, new addon (2026-12-08)

What it does: company notices for staff (everyone, a department, a role or chosen people), with files, comments, pinning, read statistics, and a pop-up for critical notices that can ask for "I Acknowledge". In our menu: HR > Company.

Security fixes (for Codex):
- A notice for "All" also reached clients and vendors (pop-up and page). Now only people with `manage-notice-board`; clients and vendors cannot be chosen.
- The Pusher channel is public and carried the whole notice. Now only its ID; the browser asks the server.
- People with only "own" permissions could edit, publish, pin or delete any notice of the company. Now `Notice::canBeManagedBy()`.
- Marking read, acknowledging and commenting worked on notices the person may not see. Comments could be answered or deleted through another notice.
- Audience and attachments must belong to the company. Notice HTML is cleaned; sorting only by known columns; the writer's whole user record and the audience list no longer go to readers.

Other fixes: only drafts can be edited or published (also on the server), a Pusher problem no longer shows as a failed publish, dates do not move a day, a notice is not "expired" on its last day, the previous person's alerts are forgotten when somebody else signs in on the same tab.

Known: the older `tests/Feature/WorkspaceModuleRulesTest.php` (not part of Smoke) fails for pages from earlier update steps: `/ai-advisor/dashboard`, `/projects`, `/project-payments`, dashboard `/pos`. Fix before live.

Live: enable it in Add-on Manager (runs its 4 migrations and adds only its 15 permissions; also clears the cache), then add it to the wanted plans/companies. Tick "Manage Notice Board" for the staff roles that should see notices; existing roles do not get it by themselves.

Tests: `tests/Smoke/NoticeBoardTest.php` (6).

## Addon 12 done: PettyCashManagement 5.1 (2026-12-08)

New from WorkDo (screens only, no server code): new cards with a "spent" bar, new details windows, status filter in the search bar, clickable numbers, custom fields, "create category / user" links, better on phones. Petty Cashes, Requests and Reimbursements now open as cards by default (the list button is still there).

Kept ours: supporting documents, request date (not the saved date), search by employee/remarks, any draft fund can be edited, all posting and approval checks. WorkDo's "only the newest fund can be edited" was NOT taken (an imported older draft could not be changed).

Security fixes (for Codex):
- "Manage own" people could edit, delete, approve or reject any request, reimbursement, fund or category of the company by its ID. Now `OpenToPerson::isOpenTo()` (same rule as the lists).
- Staff could delete their own APPROVED request or reimbursement, which removed the journal and put the money back in the fund. Now only people who may approve.
- Editing an approved reimbursement put it back to pending, so it could be paid twice. Now only pending ones.
- Person and category must be of the company; "manage own" people can only ask for themselves; amounts must be above 0 (a fund top-up cannot be negative).
- Receipt files get a random name (they are in public storage; names could be guessed or overwritten). Moving receipts to private storage like the other documents is still open.
- Lists send only names instead of whole user records; sorting only by known columns.

Other fixes: a category in use cannot be deleted, PDF receipts open instead of a broken picture, the fund date does not move a day, the links inside the forms do not submit the form.

Live: no migration, no new permission. Not browser-checked yet.

Tests: `tests/Smoke/PettyCashAccessTest.php` (8).

## Addon 13 done: Quotation 5.3 (2026-12-08)

Taken from WorkDo: the board (open quotations by status, as a "Board" tab in our list, with the "send now" and "convert now" reminders), the new details page, custom fields, calendar and AI button on notes, buttons for Google Drive, OneDrive, Box and signatures (show only when those addons exist), translations.

New version: WorkDo now saves a new version only when the form is submitted; before, "Create Version" left a draft behind on Cancel. WorkDo's way broke on page refresh, so ours opens the edit page with `?revision=1` and saves in `storeRevision()`.

Kept ours: the list (tabs, search, filters, salesperson), product and service forms, currency, salespersons, PDF document templates, convert to invoice (opens the invoice form; also from draft and sent). Not taken: WorkDo's list, its PDF layout (ours uses the document templates), its "create customer" links (our form already has "Add New").

Security fixes (for Codex):
- Any client with the standard client role could accept or reject ANOTHER client's quotation by its ID, and print any quotation of the company, also drafts. Now `canAccessQuotation()` everywhere; clients never open drafts.
- "Manage own" staff could edit, send, delete, duplicate, convert or version anybody's quotation. Now only their own.
- The list sent all customers (names, emails) to clients. Now only to people with `manage-users`, the same rule as the filter on the screen.
- The details and print pages sent whole product (cost price), user and invoice records to the browser, also to clients. Now only what the page shows.
- A new version needs `create-quotations-revision` (WorkDo checked only edit when saving).
- Only drafts can be deleted (before: also accepted and converted ones).

Other fixes: a duplicate belongs to the person who made it, the details page shows "overdue" only for open quotations, dates do not move a day.

Live: no migration, no new permission. Not browser-checked yet.

Tests: `tests/Smoke/QuotationTest.php` (6).

## Addon 14 done: RecurringInvoiceBill 5.0 (2026-12-08)

WorkDo changed one line (a module check). Kept ours: rebrand. Save, delete and daily run now share `RecurringScheduleService`.

Security fixes (for Codex):
- Saving a schedule checked no permission. Now `manage-recurring-invoice-bill`, the add-on and the company switch, the same rule as the box on the form.
- A person without that permission who edited an invoice deleted its schedule. Now it stays.
- Values from the browser are limited (count 1-365, cycles 1-9999, known periods); bad ones crashed.
- The daily run also worked for companies without the add-on or with an expired plan. Platform settings only by the superadmin. The edit form gets only the schedule fields.

Other fixes:
- The recurring box never showed on invoice and bill forms, and the settings switch always looked off: the setting was missing from `BrowserSettingsPayloadService`. Added (not a secret).
- The created draft had the SAME invoice number, the paid amount of the original and no tax rows; an invoice from a quotation failed (unique quotation). Now a new number, unpaid, with taxes, no quotation; a bill also without the vendor's number and debit notes. All in one locked transaction.
- The 31st + 1 month became the 3rd of the month after; now the last day. Editing no longer creates past periods again. "Unlimited" is remembered on the form.

Known, not changed:
- A posted invoice cannot be edited, so its schedule cannot be stopped there: revert it to draft, or switch recurring off for the company.
- Core, for Codex: `update` and `destroy` in SalesInvoiceController and PurchaseInvoiceController do not call `checkInvoiceAccess()` ("own" staff can change others' invoices by ID), and `destroy` refuses only status posted, not partial, paid or overdue.

Live: no migration, no new permission. The daily run needs the Laravel scheduler cron. The box appears at once for companies with the switch on (company 4 in the local copy).

Tests: `tests/Smoke/RecurringInvoiceBillTest.php` (7).

## Addon 15 done: Retainer 5.0 -> 5.3 (2026-12-08)

Taken from WorkDo: number cards on top of the list, new cards (the list now opens as cards), new details page, new PDF with right-to-left, AI button on terms and notes, custom fields, calendar and file-storage buttons (show only when those addons exist), better on phones, the migration that keeps a payment when its bank account is deleted.

Kept ours: search by customer, optional warehouse, hidden import emails, country addresses, line discounts, short PDF names, locked payment clearing, company checks. Not taken: WorkDo no longer saves the bank account on a payment (the journal needs it). The "create customer" link opens our customers page and shows only with permission.

Security fixes (for Codex). ALSO ON LIVE until the update ships:
- A client could accept, reject or print another client's retainer by its ID, also drafts. "Manage own" staff could edit, send, delete, duplicate or convert anybody's retainer, and clear or delete anybody's payment. Now `canAccessRetainer()` / `canAccessPayment()` everywhere.
- Clients received the company's customer list and bank account numbers. The details and PDF pages sent whole product (cost price) and user records.
- Only drafts can be deleted (before: also paid ones, with their payment links). Sorting only by known columns; warehouse must be the company's. Cancelling a payment needs `cancelled-retainer-payments`.

Money fixes:
- Two waiting payments could overpay one retainer; a payment cleared after invoicing left the deposit stuck. Both refused now.
- The payment amount could differ from what was put on the retainers. Now it is the sum.
- Convert to invoice: locked, all or nothing; a services-only retainer makes a service invoice with the service journal (before: a product one); stock is now taken for products; due date not before today.

Other fixes: overdue means sent, accepted or partial and past the date (WorkDo also counted drafts, rejected and converted); dates do not move a day; WorkDo's "Post" button removed (no such page); date filter stays when sorting payments; quantities are whole numbers, as on invoices.

Live: 1 migration (`2026_07_07_041217_update_retainer_bank_account_field`), no new permission.

Tests: `tests/Smoke/RetainerTest.php` (8).

## Addon 16 done: SmartDashboardAnalytics 1.2, new addon (2026-12-08)

What it does: four read-only report pages under Accounting > Reports (Executive Overview, Financial Analytics, Sales & Customer, Operational Analytics), with Excel/PDF/CSV export.

Security fixes (for Codex):
- The POS sale details gave the items of any company's sale by ID. Now 404.
- The unfinished Team Performance page (salaries, and the attendance of ALL companies) is removed with its route. WorkDo had hidden it only from the menu. If a later WorkDo version changes it, the merge will ask: check the company limits first.
- Unused detail functions without a company limit are removed. Lead emails, phones and notes no longer go to the browser (no page showed them).
- List filters are checked; sorting only by known columns (bad input gave a server error).
- CSV export: cells like `=HYPERLINK(...)` stay text.

Wrong figures fixed (`Services/CompanyFigures.php`, shared by all four pages):
- Revenue, expenses and profit follow Profit & Loss (accounts 4000-4999 and 5000-5999). WorkDo looked for a few journal types, so imported Zoho history, petty cash, bills and payroll were missing, tax was counted as revenue, and every year's same month was added together.
- Cash follows the Accounting dashboard. Receivables and payables count only unpaid issued documents, in the company currency. Days overdue were always 0. The "90-day forecast" showed the past; now unpaid invoices and bills by due date.
- Customer payments and returns were counted twice; invoices were repeated per return line; deals used status codes this system does not have; services counted as out of stock; stock is valued at cost; project budgets were counted once per milestone.
- Tables that page in the browser got only the newest 50 rows; now up to 1,000. Journals loaded one query per entry.
- Excel export broke on `<`, `>` and quotes.

Also fixed in addon 2 (AIBusinessAdvisor): deal figures used the same wrong status codes.

Data issue found, FIXED on live and local 2026-12-08 (see docs/log/2026-12.md): company 664 account 4230 "Sales - Development Department" has normal balance "debit", so Profit & Loss shows its income as negative (October 2026: 9,000 too low). The Smart Dashboard shows it correctly, so the two differed until the account was corrected.

Live: no migrations. Enable in Add-on Manager (adds its 4 permissions), then add it to the wanted plans/companies. Staff need the "Smart" permissions ticked; whoever has one sees the whole company's figures for that page.

Tests: `tests/Smoke/SmartDashboardAnalyticsTest.php` (6).

## Addon 17 done: SuggestionBox 1.1, new addon (2026-12-08)

What it does: staff send suggestions (with their name or anonymous), vote on them, and admins answer and set a status. Menu: HR > Company > Suggestion Box.

Security fixes (for Codex):
- Anonymous was not anonymous: the author's full user record went to the browser, and the admin Excel/CSV/PDF export printed the name. Now the author never leaves the server, also not for admins. The author's own view is no longer listed under "Viewed By". The database still keeps the author, so the person can edit their own suggestion.
- Deleting, answering, voting, categories and status histories had no access checks by ID. Voting worked on other companies' suggestions. Now: own company only, and only what the person may see or manage. Without "manage any", people delete only their own suggestion while it is new.
- The admin page opened with the plain staff permission; now it needs `manage-admin-dashboard`.
- New companies' staff role no longer gets "manage any suggestions" (staff could see and delete everybody's).
- Category must be of the own company, colour must be a hex colour, sorting only by known columns, dates and page size checked, no error details shown. CSV export: cells like `=HYPERLINK(...)` stay text.

Also fixed: admins could not save the status "Complete"; My Suggestions showed only the first 10 (pages added); votes are counted safely; dark mode on the pages that lacked it.

Live: 5 migrations. Enable in Add-on Manager (adds its permissions), then add it to the wanted plans/companies. Existing staff roles need the Suggestion Box permissions ticked (not "manage any"). Create categories first: a suggestion needs one.

Tests: `tests/Smoke/SuggestionBoxTest.php` (7).

## Addon 18 done: SmartReports 1.1, new addon (2026-12-09)

What it does: eight ready-made reports with filters, charts and Excel/PDF export: attendance, payroll, leave, sales invoices, purchase invoices, deal pipeline, product stock, project progress. Menu: Accounting > Reports (`/smart-reports`).

Security fixes (for Codex):
- The 16 data links behind the report pages (`/smart-reports/*/filter-options` and `/smart-reports/*/generate`) had NO permission check. Any logged-in person of a company with the addon (staff, clients, vendors) could pull the full payroll, attendance, leave, invoices and deals. Now each needs its report's permission, and HR/CRM/project reports also need that module switched on. Answer 403 otherwise.
- The overview page showed every report card with its figures (payroll totals too) to anyone with "Manage Smart Reports". Now only the reports the person may open.
- Error details are no longer shown (logged instead). Filter input is checked (status, type, stock status, category and branch lists).

Wrong figures fixed:
- Sales and purchase invoice reports added amounts in different currencies together (Brill has USD bills). Amounts are now in the company currency (rate from the invoice); `original_total_amount` keeps the invoice's own total.
- Purchase report: the balance of a vendor with one bill showed empty.
- The report card pictures pointed to a folder the web server does not serve; now bundled with the page.

Live: no migrations. Enable in Add-on Manager (adds its 9 permissions), then add it to the wanted plans/companies. Staff need "Manage Smart Reports" plus the wanted report permissions ticked. Payroll report is salary data: tick it only for HR/management.

Tests: `tests/Smoke/SmartReportsTest.php` (4).

## Addon 19 done: Timesheet 5.0 -> 5.1 (2026-12-09)

What WorkDo changed: the list is now a month grid (people x days) with holidays, leave and non-working days marked. New entries are refused on non-working days, holidays and full-day approved leave (only when HRM is on). Company 4 working days are Monday to Friday.

Kept from us: whole hours allowed (4 h 0 min) but not zero time; dark mode (redone on WorkDo's new page); menu placement; wazely.io text.

Security fixes (for Codex):
- `/timesheet/attendance-hours` had no permission check and took any user ID, so anybody logged in could read the attendance hours of any person in any company. Now only the own hours, or people of the own company for "manage any".
- Managers could book time for users of other companies (`exists:users` without company) and on other companies' projects and tasks. Now own company only, and the task must belong to the chosen project.
- The month grid sent everybody's approved leave (with leave type, e.g. sick leave) to staff who may see only their own timesheet. Now only their own.
- A bad `month` in the URL gave a server error.

Bug fixed: WorkDo left a fixed test date (2026-07-31) as "today" in the month grid.

Live: no migrations, no new permissions.

Tests: `tests/Smoke/TimesheetTest.php` (6).

## Addon 20 done: Workflow 5.1 -> 5.2 (2026-12-09)

What WorkDo changed: screens only. List filters fit on phones, Back button on the edit page, spacing for right-to-left languages. Our dark mode kept (redone on the new list layout); our POS listener and wazely.io text kept.

Security fixes (for Codex):
- `/workflow/staff-list` and `/workflow/field-values` had no permission check. The staff list gave every user of the company with email and mobile number to anybody logged in (also clients and vendors). Now only for people who may create or edit workflows.
- Edit, update and delete checked only the company. Staff limited to their own workflows could change or delete others'. Now own only without "manage any".
- Free `sort` column in the list (server error on bad input); page size limited.
- Input checked: operator only = != > < >= <=, action type only Email/Twilio/Telegram/Slack/WhatsAppAPI, lengths limited.

Found, NOT fixed (needs a decision): nothing listens to the workflow action events (`WorkflowEmailAction`, Slack, Telegram, Twilio, WhatsApp). A workflow can be saved and its conditions are checked, but no email or message is ever sent. Same before this update. Live has the same code.

Live: no migrations, no new permissions.

Tests: `tests/Smoke/WorkflowTest.php` (4).
