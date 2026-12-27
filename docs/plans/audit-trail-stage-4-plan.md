# Audit trail, stage 4: master records and the report

Status: plan version 2, 2026-12-16, after the review by Codex. Every point of the review was checked against the code. Parts 1 to 3 are built (2026-12-16), parts 4 to 8 on 2026-12-17; the plan is complete. Saving a product takes about 6 ms longer with the audit trail (45 instead of 39 ms). Part 7: the PDF takes at most 1,000 records, because the browser draws it; Excel takes 5,000. Changed in part 4: salary records need `view-any-payrolls` instead of `manage-any-payrolls`, because the default staff role of every company has the second one.
Branch: `shakir-finance-phase1` (local only). Stage 4 of 7 of Shakir step 3.

## 1. Goal

1. Every change to a record that decides how money is booked, paid or seen leaves an audit record: who, when, from where, old values, new values.
2. The owner sees all audit records (stages 3 and 4) on one screen, filters them, and exports them to PDF and Excel, in English and Arabic.

Not in this stage: the period lock (stage 5), corrections in closed months (stage 6).

## 2. Decisions

| Question | Decision |
|---|---|
| Names of customers, accounts, users | Stored next to the id when the change is made (new nullable column `labels` on `audit_logs`). Records from stage 3 have no labels: the name is looked up in the same company, or shown as "#105". |
| Settings | Exact list of allowed keys, checked inside `setSetting()` before a value reaches the audit code. A key that is not listed is ignored. |
| Passwords, mail, payment and AI keys | Not in this trail. `SensitiveSettingAuditService` already records these changes without values and stays as it is. |
| Customer or vendor with a login | One business record (`customer changed`) with the safe login fields. A change of role, login permission or password also gets its own `user` record, from every path. Both have the same batch id. |
| Bank account number and IBAN | Last 4 digits, old and new. If these are equal, the record still says that the number changed. |
| Passport, QID, home address, personal bank details of employees | Only "changed", never the value. |
| Salary, allowances, deductions, loans, overtime | Values stored, restricted: seen only with `view-any-payrolls`. |
| Purchase orders and quotations | Added, as their own small part. |
| Logging the use of the report | Exports, and opening a restricted record, are recorded. Opening the list is not. These entries are written directly and cause no further entry. |
| Export size | At most 5,000 rows, read in blocks. Raised only after the measurement in part 1. No background export (live has no queue worker). |
| How long records are kept | Forever, until the client decides otherwise. See section 8. |

## 3. Write-path map

Checked in the code on 2026-12-16. A new path found later is added here first.

| Record | Paths that write it |
|---|---|
| Customer, vendor | `CustomerController`, `VendorController`, `PartyPortalAccountService` (`create`, `sync`, `disable`), `UpdateUserListener`, `BackfillPartyPortalAccounts`, `CustomerDefinition`, `VendorDefinition`, Zoho contact import |
| User: access and password | `UserController` (store, update, password, enable or disable, destroy), `UserCreationService`, `CompanyRegistrationService`, `ImportedClientUserService`, `PartyPortalAccountService`, `SupportAgentController`, `VideoProduction\ClientAccessController`, `ProfileController`, `NewPasswordController`, `PasswordController`, `Api\AuthApiController`, `SocialAuthController`, `User` model helpers |
| User: not recorded | `UpdateUserActiveStatus` (last seen), `AuthSessionService` (session version) |
| Role and permissions | `RoleController` (no transaction today), `UserController` (role change), `User` and module `*Utility` helpers at setup, `ClientAccessController` |
| Chart of accounts | `ChartOfAccountController`, `DeletionGuard`, `AccountUtility` (setup), `BalanceSheetService` (year-end account), `ChartOfAccountDefinition`, Zoho |
| Account type, category | `AccountTypeController`, `DeletionGuard`, `AccountUtility` (setup), `AccountTypeDefinition` |
| Bank account | `BankAccountController`, `DeletionGuard`, `BankAccountDefinition`, Zoho (3 places) |
| Revenue, expense, petty cash category | Their controllers and Excel definitions, `ImportPettyCashLedger`, Zoho |
| Currency rate, base currency | `CurrencyRateController` (also writes `Setting` directly, not through `setSetting()`) |
| Opening balance, budget | `BalanceSheetService`, BudgetPlanner controllers |
| Product, tax, unit, category | Their controllers, `RecipeController`, `BomImportService`, Excel definitions, `ZohoFreeTextLineProduct`, `SalesLineAmounts`, `IndustryDefaults` (starter categories, part of `company_setup`) |
| Warehouse | `WarehouseController`, `ProductServiceItemController` (creates "Main Warehouse" by itself), `WarehouseDefinition` |
| Stock by hand | `StockAdjustmentService`, `ProductServiceItemController` (opening stock; delete removes all stock), `ProductServiceDefinition`, `BomOpeningStock`, `ZohoManualPrerequisiteService` |
| Employee | `EmployeeController`, `EmployeeTransferController`, `PromotionController`, `SetSalaryController`, `AllowanceController`, `DeductionController`, `LoanController`, `OvertimeController` |
| Asset, depreciation, billing counter | `AssetController`, `AssetDepreciationController` (found in part 3), `PosBillingCounterController` |
| Quotation | `QuotationController`, `SalesInvoiceService` (converted), `SalesInvoiceController` (invoice deleted), `QuotationDefinition`, Zoho |
| Purchase order | `PurchaseOrderController`, `PurchaseOrderService`, `PurchaseOrderWorkflowService`, `PurchaseOrderToInvoiceService`, `RemovePurchaseInvoiceAllocations` |
| Salesperson | `QuotationSalespersonController` |

Not recorded, because the posting already is: `current_balance` of accounts and bank accounts when a document moves it (a change by hand in the form is recorded), and stock moved by invoices, returns, transfers and POS.

Company setup writes about 60 accounts and several roles at once: one `company_setup` summary record. Work without a signed-in user (registration, commands, queue) takes the company from the record and the actor from the job or command; if there is none, the user is empty and the source is `system`.

## 4. Parts, one local commit each

| Part | Work | Done when |
|---|---|---|
| 1 Base and measurement | `labels` column; masked and "changed only" fields; company rule for owner users; second list file for master records; settings allow-list; permission `view-audit-trail`, given to the company owner by migration; `AuditReportQuery` (section 5); measure list, filters and export with 200,000 rows inside a rolled-back transaction, and add only the indexes that help | Tests pass, numbers written down, no screen changed |
| 2 Money records | Customers, vendors, accounts, types, bank accounts, categories, currency rates, opening balances, budgets | Each path in the map has a test; the broken-audit check is clean |
| 3 Products and stock | Products, tax, unit, category, recipe, warehouse, stock by hand, assets, billing counters. Deleting a product gets a transaction; its image files are deleted after it | Same |
| 4 People and access | Users, passwords, roles and permissions, employees and salary parts | Same; salary hidden without payroll permission |
| 5 Imports, setup, commands | Excel master imports through `AuditedImport`; company setup; commands; Zoho keeps one summary for each run | One record for each imported row |
| 6 Purchase orders and quotations | Created, changed, sent, approved, rejected, converted, deleted | Same as part 2 |
| 7 Report | Section 6 | Browser check in English and Arabic, PDF, Excel |
| 8 Check | Company separation on new routes and all report outputs, speed of saving a product, full smoke | All clean |

Measured in part 1 with 200,000 records of one company and 100,000 of others: list 10 to 44 ms, one user 6 ms, history of one document 2 ms, export of 5,000 records under 0.4 s. A search by number, action or source over all dates takes 1 to 2 s, within a month about 20 ms. One index was added (company, user, date). The export limit stays at 5,000.

The code scan and the broken-audit test support the write-path map. They do not prove that it is complete.

## 5. One way to read the trail

All outputs use one class, `AuditReportQuery`: list, one record, history, batch, names, filter lists, PDF and Excel. It always

- limits to the company of the signed-in user, on the server;
- needs `view-audit-trail`;
- hides restricted rows unless the user also has `view-any-payrolls`;
- sorts by `created_at`, then `id`, and reads one page at a time.

Tests: a guessed record id, a batch id of another company, a user filter with another company's user, history of a deleted record, names of another company, PDF and Excel without permission, salary rows with only `view-audit-trail`.

`AuditTrail::snapshot()` reads without model scopes, but only the one row that the caller has already loaded. For users and employees, tests prove that only listed fields are stored.

## 6. The report

- Place: Accounting reports, section "Controls and Audit", title "Audit Trail". Own controller; it is not part of the finance report engine.
- Filters: dates (default: last 30 days), user, record type, action, document number, source.
- List: date and time, user (and "acting for" when someone logged in as the user), type, number, action, source. 50 rows a page, newest first.
- Open a row: old and new value next to each other, only changed fields, readable field names, stored names, changed lines marked.
- "History" opens all records of one document. "Same import or request" shows the batch.
- Without payroll permission the screen says that salary records are hidden, without a count.
- PDF and Excel use the same filters and say so when the limit is reached. Excel cells that start with `=`, `+`, `-` or `@` are written as text.
- Read only: no edit, no delete, no clean-up button.
- Arabic: labels, actions, types, field names, right-to-left layout.

## 7. Rules for the work

- Existing screens keep their behaviour and texts. Change only what the record needs.
- Change and record in one transaction. Emails, files and redirects outside. Listeners that write our tables inside.
- No silent `catch` around the audit record. Nothing changed means no record.
- `DeletionGuard` stays the only way to delete accounts, account types, bank accounts, and since part 3 warehouses and items; the record is written inside its transaction.
- A test fails when a listed field name looks like a password, key, secret or token.

## 8. To be confirmed by the client before live

1. Customer and vendor contact details (email, phone, address) stay in the trail after the customer is deleted. Default: yes, kept forever, seen only with `view-audit-trail`.
2. Who gets `view-audit-trail`. Default: only the company owner, who can give it to others.

Both can change later without rebuilding: stored values can be removed by a one-time command.

## 9. Known limits

- A person with direct database access can change audit records. The application cannot prevent this.
- Deleting a whole company does not delete its audit records.
