# Architect

Big picture of the system. Read before any code change that touches more than one module or adds a new screen.

## Stack

- Laravel 12 (PHP 8.x), Inertia 2 + React + TypeScript, Vite, Tailwind, MySQL.
- `npm run build` = `tsc && vite build`. Built files go to `public/build` (never committed).
- Live site: erp.wazely.io (same code and DB as dasherp.brillcrew.com).

## Layout of the code

- `app/` - core: users, roles, settings, sales invoices, purchases, warehouses, bulk import (`app/Services/BulkImport/`), Zoho migration (`app/Services/ZohoMigration/`), workspace navigation (`app/Services/Workspace/`).
- `resources/js/` - core React pages (`pages/`), shared components (`components/`), layouts (`layouts/authenticated-layout.tsx`).
- `packages/workdo/<Module>/src/` - add-on modules. Each has `Http/Controllers`, `Models`, `Routes/web.php`, `Database/Migrations`, `Resources/js/Pages`, `Resources/js/menus/company-menu.ts`.
  - Modules: Account, DoubleEntry, Pos, ProductService, PurchaseOrder, Quotation, Hrm, Taskly (projects), Lead (CRM), PettyCashManagement, BudgetPlanner, Assets, Retainer, Contract, Timesheet, Goal, Appointment, Workflow, AIAssistant, EInvoice, RecurringInvoiceBill, Stripe, Paypal, LandingPage, VideoProduction.
  - `MedicalProductionEvidence/` is not ours - never touch it.
- Inertia page names map to package pages, e.g. `Inertia::render('Pos/Reports/Cogs')` -> `packages/workdo/Pos/src/Resources/js/Pages/Reports/Cogs.tsx`.

## Multi-company (tenant) rules

- Every company's rows carry `created_by` = the company user id. Use `creatorId()` in queries and saves. Never trust ids from the browser without checking they belong to `creatorId()`.
- Users: type `company`, staff (`emp()` scope), `client`, `vendor`. Clients and vendors are created from their own modules (Customers / Vendors), not from Users.
- Permissions: `Auth::user()->can('<permission>')`, seeded per module (`PermissionTableSeeder`). Menus filter by permission (`company-menu.ts`).

## Menus

- Classic sidebar: each module's `company-menu.ts`.
- Workspace (beta) menu: `resources/js/utils/workspace/module-rules.json` maps each page to an app. A new menu page needs a rule there, or `tests/Feature/WorkspaceModuleRulesTest.php` fails.

## Money, stock and journals

- Accounting journals come from `packages/workdo/Account` (`JournalService`, `BankTransactionsService`) via event listeners. Posting is usually inside one DB transaction with the document.
- Stock: `warehouse_stocks` (qty 4 decimals) + `stock_movements` history. See `docs/modules/inventory-recipes.md`.

## Dates

- Model `date` casts serialise as UTC timestamps; edit forms posting them back move dates a day back. Use `date:Y-m-d` casts. Live server is UTC+3; local PC is +5:30.

## Knowledge graph

- `graphify-out/` has a code graph. `python -m graphify query "<question>"` for orientation; `python -m graphify update .` after code changes.
