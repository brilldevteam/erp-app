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
