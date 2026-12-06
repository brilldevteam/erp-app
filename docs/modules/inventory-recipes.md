# Products, stock and recipes (BoM)

Code: `packages/workdo/ProductService/src/`.

## Products

- `product_service_items`: type `product` or `service`, `sale_price`, `purchase_price` (the cost), `unit` (id in `product_service_units`), `is_active`, `created_by`.
- Purchase price is hidden on product forms; it is set from the recipe page ("Cost per <unit>") or imports.
- Stock typed on the product form writes a stock movement (create: "Stock received"; edit: only the difference, "Stock count correction"). Quantity accepts decimals.

## Stock

- `warehouse_stocks` (product, warehouse, quantity with 4 decimals) and `stock_movements` (quantity +/-, unit_cost, total_cost, movement_type `adjustment`/`pos_sale`/..., reference, `source_product_id` for recipe consumption).
- Stock page: Add Stock (`ProductServiceItemController::stockStore`, label "Quantity (<unit>)"), Adjust (add/decrease/set; over-take-out and 0 blocked). Stock Movements page lists history.

## Recipes (BoM)

- Tables `recipes`, `recipe_items` (ingredient, quantity, unit, waste %). Controller `RecipeController`, pages `Resources/js/Pages/Recipes/`.
- The Recipes list shows **menu items only**: active, not a service, `sale_price > 0`, and not used as an ingredient elsewhere (unless it has its own recipe). Raw materials (sale price 0) never show there; they appear in the "Add ingredient" list, Stock and the product list.
- Cost per portion = sum(qty x (1 + waste%) x unit factor x ingredient purchase price). Units: g/kg, ml/L, Units (pcs/box count as 1). `UnitConverter`; mismatched kinds are refused.
- Saving a recipe can update ingredient purchase prices (costs typed on the page).
- Import: "Import products & BoM (Excel)" (`BomImportService`): sheets "Product Master" (name, default_code, list_price, standard_price, pos_categ_ids, categ_id, uom_id), "Menu Items", "Bill of Materials (Recipe)". Items match by SKU or name and are **overwritten**; a workbook with only "Product Master" creates/updates products without recipes.
- Margin display: amount in `<bdi>`, percent in `dir="ltr"`.
