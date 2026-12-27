<?php

namespace Workdo\Account\Listeners;

use App\Services\Audit\AuditTrail;
use App\Events\ApprovePurchaseReturn;
use Workdo\Account\Models\DebitNote;
use Illuminate\Support\Facades\Auth;

class CreateDebitNoteFromReturn
{
    public function handle(ApprovePurchaseReturn $event): void
    {
        if (Module_is_active('Account'))
        {
            $purchaseReturn = $event->return;
            // Create debit note from purchase return in draft status
            $debitNote = new DebitNote();
            $debitNote->vendor_id = $purchaseReturn->vendor_id;
            $debitNote->invoice_id = $purchaseReturn->original_invoice_id;
            $bill = \App\Models\PurchaseInvoice::where('created_by', creatorId())->whereKey($purchaseReturn->original_invoice_id)
                ->first(['id', 'cost_centre_id', 'currency_code', 'base_currency_code', 'exchange_rate']);
            $debitNote->cost_centre_id = $bill?->cost_centre_id;
            // The return is priced in the bill's currency, so the note keeps the bill's currency and rate and posts in
            // the company currency at that rate.
            if ($bill && $bill->currency_code) {
                $debitNote->currency_code = $bill->currency_code;
                $debitNote->base_currency_code = $bill->base_currency_code;
                $debitNote->exchange_rate = $bill->exchange_rate ?: 1;
                $debitNote->base_amount = round((float) $purchaseReturn->total_amount * (float) ($bill->exchange_rate ?: 1), 2);
            }
            $debitNote->return_id = $purchaseReturn->id;
            $debitNote->reason = 'Purchase return - ' . $purchaseReturn->reason;
            $debitNote->status = 'draft';
            $debitNote->subtotal = $purchaseReturn->subtotal;
            $debitNote->tax_amount = $purchaseReturn->tax_amount;
            $debitNote->discount_amount = $purchaseReturn->discount_amount;
            $debitNote->total_amount = $purchaseReturn->total_amount;
            $debitNote->applied_amount = 0;
            $debitNote->balance_amount = $purchaseReturn->total_amount;
            $debitNote->creator_id = Auth::id();
            $debitNote->created_by = creatorId();
            app(AuditTrail::class)->created(function () use ($debitNote, $purchaseReturn) {
                $debitNote->save();

                // Copy items from return
                foreach ($purchaseReturn->items as $returnItem) {
                    $noteItem = $debitNote->items()->create([
                        'product_id' => $returnItem->product_id,
                        'account_id' => $returnItem->originalInvoiceItem?->account_id,
                        // Shakir #51 (C1a 8c): the project comes only from the original bill line; none without one.
                        'project_id' => $returnItem->originalInvoiceItem?->project_id,
                        'quantity' => $returnItem->return_quantity,
                        'unit_price' => $returnItem->unit_price,
                        'discount_percentage' => $returnItem->discount_percentage ?? 0,
                        'discount_amount' => $returnItem->discount_amount ?? 0,
                        'tax_percentage' => $returnItem->tax_percentage ?? 0,
                        'tax_amount' => $returnItem->tax_amount,
                        'total_amount' => $returnItem->total_amount,
                        'creator_id' => Auth::id(),
                        'created_by' => creatorId()
                    ]);

                    // Copy taxes
                    foreach ($returnItem->taxes as $tax) {
                        $noteItem->taxes()->create([
                            'tax_name' => $tax->tax_name,
                            'tax_rate' => $tax->tax_rate
                        ]);
                    }
                }

                return $debitNote;
            });
        }
    }
}
