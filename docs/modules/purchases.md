# Purchases

## Purchase invoices (bills)

- Core: `app/Http/Requests/*PurchaseInvoiceRequest.php`, `resources/js/pages/Purchase/`.
- Line quantity allows decimals (`numeric|gt:0`, input step any, min 0.0001); DB columns decimal(18,4).
- Dates cast `date:Y-m-d` (an edit used to move dates a day back).
- Lines can only pick saved Product & Service items (no free-text description yet).

## Purchase orders

- `packages/workdo/PurchaseOrder/src/`. Flow: draft -> submit -> approve -> issue -> convert to bill -> close. LPO PDF.
- Quantity decimals allowed (`StorePurchaseOrderRequest` used for update too); form keeps decimals on blur.
- Every change goes through `AuditTrail` in the order services; pass uploaded files as `$attach`, so they belong to the same change. A deleted order is only soft-deleted.
- Close early: an issued order that is not fully billed can be closed from the More actions menu with `close-purchase-orders` and `close-early-purchase-orders`.

## Returns and vendor credits

- Purchase return approve creates a debit note (vendor credit). `purchase_return_items.quantity` is still an integer.
- Debit note approve needs account 2000 in the company chart.

## Not changed

- Sales invoices and proposals keep whole-number quantities (int columns; a migration would be needed).
