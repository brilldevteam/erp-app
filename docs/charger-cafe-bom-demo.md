# Charger Cafe: Recipes (BoM), automatic stock deduction and COGS: demo guide

Target demo date: on or before 2 December 2026 (meeting of 25 November 2026).

The client asked for:

1. Every POS menu item linked to its recipe (raw materials), with the raw materials taken out of stock automatically when it is sold.
2. A report of finished products sold, item-wise sales, raw material consumption and cost of goods sold (COGS), for a period.
3. COGS reflected in the financial reports (details to be agreed later).

## 1. Set up (once, on the demo environment)

Back up the database first. The stock quantity column now keeps 4 decimals.

```powershell
php artisan migrate
php artisan db:seed --class="Workdo\Pos\Database\Seeders\PermissionTableSeeder"
php artisan bom:import "<path>\Charger Cafe Product List & BoM.xlsx" --company=<company user id> --dry-run
php artisan bom:import "<path>\Charger Cafe Product List & BoM.xlsx" --company=<company user id>
php artisan bom:opening-stock --company=<company user id> --warehouse=<warehouse id>
```

- `--dry-run` only checks the workbook and lists problems; nothing is saved.
- The import updates items that already exist (matched by code, then by name) and creates the rest.
- `bom:opening-stock` gives every raw material used in a recipe a starting quantity (20 kg, 40 L, 1000 units by default; change with `--kg`, `--litre`, `--units`).
- The permission seeder adds `void-pos-orders` to the company role. Give it to other roles (for example the restaurant manager) in Roles & Permissions.

The sidebar then shows **Product & Service → Stock, Stock Movements, Recipes (BoM)** and **POS → Reports → COGS Report**.

## 2. Demo script (about 10 minutes)

Use the same order as the meeting minutes.

| # | Show | Where | What to point out |
|---|------|-------|-------------------|
| 1 | Recipe configuration | Product & Service → Recipes (BoM) → pencil on *Cortado* | 9 ingredients (beans 44 g, milk 100 ml, cup, bag, carrier...). Cost per portion and margin update as you change a quantity. Change nothing, click Cancel. |
| 2 | Opening stock | Product & Service → Stock → search *Coffee Beans* | Note the quantity. The units differ on purpose: stock is in kg and litres, recipes are in g and ml; the system converts. |
| 3 | POS sale | POS → Add POS, warehouse *Charger Cafe* | The badge on each drink is how many portions the ingredients allow. Sell 2 × Cortado and 1 × Cappuccino, choose a bank/cash account, Complete Sale. |
| 4 | Automatic deduction | Stock page again | Beans down by 0.110 kg (2 × 44 g + 22 g), milk down by 0.42 L, cups, bags and labels down. |
| 5 | How stock changed | Stock → Stock Movements | One line per ingredient per sale, with the sale number and "2 × Cortado". Click the sale number to open the sale. |
| 6 | Raw material consumption and COGS | POS → Reports → COGS Report (opens on *Today*) | Finished products sold, item-wise sales, raw material consumption, COGS, profit and margin. Use *Yesterday / This week / This month* and **Export**. |
| 7 | Finance | Reports → Profit & Loss; Ledger Summary → *5100 Cost of Goods Sold* and *1200 Inventory* | COGS posts automatically with each sale: debit 5100, credit 1200. |
| 8 | Safety nets | POS → open the sale → **Void sale** | Stock, bank balance and accounting entries all go back; the sale stays on record as CANCELLED and drops out of every report. Also: a drink disappears from the till when an ingredient runs out. |
| 9 | Corrections | Stock → **Adjust** icon | Take out spillage or wastage, or set a counted quantity. Each change is logged with its reason. |

Expected numbers for step 3 (Charger Cafe workbook costs): Cortado costs 5.485 per cup, Cappuccino 4.935, so the sale costs 15.90 against 45.00 of sales.

## 3. Rules the system follows (explain if asked)

- **Menu items with a recipe**: selling one takes its raw materials out of stock. The menu item itself holds no stock.
- **Items without a recipe** keep working as before: the item's own stock goes down, and COGS uses its purchase price.
- **Cost**: each ingredient is costed at its purchase price per stock unit (the workbook's `standard_price`). Waste % can be added per ingredient.
- **Short stock**: a menu item is hidden from the till when any ingredient would run out, and the sale is refused if it still gets through.
- **Older sales** (made before a recipe existed) have no ingredient records; the COGS report costs them with the current recipe.
- Voided sales are excluded from the POS dashboard, sales, product and customer reports and from the COGS report.

## 4. Not covered yet (say so if asked)

- Recipes for items outside the 15 Hot Drinks, and for add-ons (oat milk, extra shot): waiting for the client's recipe details.
- Stock adjustments (wastage, spillage) do not post a write-off to the accounts yet.
- Stock Movements shows sales, voids and manual adjustments. Purchases and transfers are not listed there yet.
- Decisions to confirm with the client: block or only warn on short stock; fixed (Excel) cost or weighted average from purchases; whether add-ons deduct their own ingredients.

## 5. Putting the demo back to a clean state

- Use the date filters or the *Today* button; older demo sales stay in the data and only appear in the monthly view.
- To reset ingredient quantities: run `php artisan bom:opening-stock ...` again (it sets the quantities, it does not add).
- Test sales can be voided from the sale page; they then drop out of the reports.

## 6. Automated tests

```powershell
php vendor/bin/phpunit tests/Feature/RecipeStockTest.php tests/Smoke/PosVoidTest.php
```

These roll back everything they write. Do not run test classes that use `RefreshDatabase` against the demo database; they empty it.
