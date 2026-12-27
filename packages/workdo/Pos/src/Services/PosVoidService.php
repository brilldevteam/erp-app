<?php

namespace Workdo\Pos\Services;

use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Auth;
use Workdo\Account\Services\BankTransactionsService;
use Workdo\Account\Services\JournalService;
use Workdo\Pos\Models\Pos;
use Workdo\ProductService\Models\WarehouseStock;
use Workdo\ProductService\Services\RecipeStockService;

/**
 * Cancels a POS sale: the stock goes back, the money goes back out of the bank or cash account
 * and the sale's accounting entries are reversed. The sale stays on record as "cancelled".
 * A sale of a closed month keeps its journals there; the reversals are posted today.
 */
class PosVoidService
{
    public function __construct(
        private readonly RecipeStockService $recipes,
        private readonly JournalService $journals,
        private readonly BankTransactionsService $bank,
    ) {
    }

    public function void(Pos $sale, string $reason): Pos
    {
        return app(AuditTrail::class)->record($sale, 'voided', function () use ($sale, $reason) {
            $sale = Pos::whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ((int) $sale->created_by !== (int) creatorId()) {
                throw new \RuntimeException(__('Permission denied'));
            }
            if ($sale->status !== 'completed') {
                throw new \RuntimeException(__('Only a completed sale can be voided.'));
            }
            // A sale with a POS return would be refunded twice. Cancel the draft return first.
            if ($sale->posReturns()->where('status', '!=', 'cancelled')->exists()) {
                throw new \RuntimeException(__('This sale has a POS return. Cancel the return before voiding the sale.'));
            }

            // 1. Stock. Recipe items return their raw materials; every other item returns itself.
            $restoredByRecipe = $this->recipes->restoreForPosSale($sale, $reason);

            foreach ($sale->items()->get() as $item) {
                if (in_array((int) $item->product_id, $restoredByRecipe, true)) {
                    continue;
                }

                $stock = WarehouseStock::where('warehouse_id', $sale->warehouse_id)
                    ->where('product_id', $item->product_id)
                    ->lockForUpdate()
                    ->first();
                if ($stock) {
                    $stock->increment('quantity', $item->quantity);
                }
            }

            // Finance phase 2 E1b (PROVISIONAL, shadow): the sale's own cost layers come back at their stored cost.
            app(\Workdo\ProductService\Services\StockCosting::class)->reverseSource((int) $sale->created_by, 'pos', (int) $sale->id, now()->toDateString(), 'POS sale voided');

            // 2. Money and accounting.
            if (Module_is_active('Account')) {
                if ($sale->bank_account_id) {
                    $this->bank->reversePosPayment($sale, $sale->bank_account_id, $reason);
                }
                // In a closed month the sale keeps its figures there; the opposite journals are posted today, like the bank line and the stock.
                $this->journals->reverseInvoiceJournals('pos_sale', $sale->id, $sale->sale_number, $reason, keepClosed: true);
            }

            $sale->update([
                'status' => 'cancelled',
                'void_reason' => $reason,
                'voided_at' => now(),
                'voided_by' => Auth::id(),
            ]);

            return $sale;
        });
    }
}
