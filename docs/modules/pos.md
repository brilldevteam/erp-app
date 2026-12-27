# POS

Code: `packages/workdo/Pos/src/`.

## Sale

- A POS sale is saved all-or-nothing (sale, stock, journals in one transaction).
- Items with an active recipe deduct their ingredients instead of themselves (`ProductService` `PosCreateListener` -> `RecipeStockService::consumeForPosSale`). The sale is refused with "Not enough <item> in stock for <menu> (needs .., has ..)" when an ingredient is short **in the sale's warehouse**. Ingredients must be stocked in each cafe warehouse, not only a central store.
- COGS journal uses the recipe cost (`createPosCOGSJournal`).
- Void: permission `void-pos-orders`, `PosVoidService`; cancelled sales are left out of POS reports.

## Receipt

- `Pages/Pos/ReceiptModal.tsx`, `PrintReceipt.tsx`, `DownloadReceipt.tsx`. Time passed as 24h `toTimeString().slice(0, 5)` (locale time made PM show as AM).
- Company name/address come from company settings ("COMPANY NAME" when empty).

## Reports (POS > Reports)

- Sales, Product, COGS, Raw Material, Customer. Controller `Http/Controllers/PosReportController.php`, pages `Resources/js/Pages/Reports/`.
- COGS Report (`pos.reports.cogs`): items sold with sales, COGS, profit, margin. Sales after the recipe existed use exact `stock_movements` costs; older sales use today's recipe cost or the purchase price.
- Raw Material Report (`pos.reports.raw-materials`, added 2026-12-06): one row per raw material used by completed POS sales (`stock_movements` type `pos_sale`): used in which menu items, last used date, orders, quantity, average cost, total cost, share of cost. Removed from the COGS page the same day.
- Both: date range (default today), warehouse filter, Today/Yesterday/This week/This month, CSV export. Permission `manage-pos-reports` (menu `view-pos-reports`).
- Discounts (Dec 2026): when several rules apply, the one with the biggest money-off per unit wins, in `Pos/src/Traits/getDiscountFromTrait.php` and `Pos/Create.tsx` alike (they used to disagree: fixed won on the server, percentage on screen). Staff with `apply-pos-manual-discount` can add a manual line discount (`items.*.manual_discount`, money for the whole line) on top of the rule; the line discount never exceeds the line price and is stored in `pos_items.item_discount_amount`.

## Restaurant: tables, dine-in orders, kitchen (added 2026-12-15)

- Tables: `pos_tables` (`/pos/tables`, perm `manage-pos-tables`). Dine-in orders: `pos_kitchen_orders` (+ `pos_kitchen_order_items`), status open/paid/cancelled; a line goes draft -> sent -> preparing -> ready -> served (or cancelled). Models `PosTable`, `PosKitchenOrder`, `PosKitchenOrderItem`.
- Screens: Floor `/pos/floor` and the order page `/pos/dine-in/{id}` (perm `manage-pos-kitchen`), Kitchen `/pos/kitchen` (perm `view-pos-kitchen-screen`, polls every 10 s). Controllers `PosTableController`, `PosKitchenController`; pages `Resources/js/Pages/Restaurant/`.
- Billing is the normal POS sale: "Bill and pay" opens `pos.create?kitchen_order=ID`, the cart is filled from the order, and `PosController::store` (inside its transaction, with `lockForUpdate`) marks the order `paid` and stores `pos_id`. `StorePosRequest` only accepts an OPEN order of the same company (`kitchen_order_id`), so an order is billed once. Dishes without stock in the chosen warehouse are not added and the cashier is warned.
- Every query is scoped with `created_by = creatorId()`; ids from the browser are looked up inside that scope (other company's order/table = 404).
- Permissions are listed in `Support/RestaurantPermissions.php` (seeder + migration `2026_12_15_000002_grant_restaurant_permissions` give them to the company role). Other roles get them in Roles and Permissions.
- `pos.create` gives the cart a `key` (`PosKitchenOrder::linesKey`: ids and quantities of lines not cancelled). `PosController::store` needs it back as `kitchen_order_key` and refuses the sale when the order changed meanwhile; the page then fills the cart again. Line changes lock the order row (`PosKitchenController::changeLines`).
- A draft line has a note field; the note is kept when only the quantity is sent and removed when it is sent empty. A table with an open order cannot be deleted or switched off.
- Not built: kitchen ticket printing, split bill, table merge/transfer, reservations, per-item stock check when ordering (stock is checked at billing).
- Visibility: Floor/Kitchen/Tables/dine-in pages are listed in `config/industries.php` `restaurant_pages` and hidden (menu and typed URL, by `hiddenPages` in `Industry::shared`) for every industry not in `restaurant_industries` (only `restaurant`; `general` too). Arabic strings added to `resources/lang/ar.json`.
- Tests: `tests/Smoke/RestaurantDineInTest.php`.

