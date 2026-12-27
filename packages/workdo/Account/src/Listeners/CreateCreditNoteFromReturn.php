<?php

namespace Workdo\Account\Listeners;

use App\Services\Audit\AuditTrail;
use App\Events\ApproveSalesReturn;
use Workdo\Account\Models\CreditNote;
use Illuminate\Support\Facades\Auth;

class CreateCreditNoteFromReturn
{
    public function handle(ApproveSalesReturn $event): void
    {
        if (Module_is_active('Account'))
        {
            $salesReturn = $event->salesReturn;
            // Create credit note from sales return in approved status
            $creditNote = new CreditNote();
            $creditNote->customer_id = $salesReturn->customer_id;
            $creditNote->invoice_id = $salesReturn->original_invoice_id;
            $invoice = \App\Models\SalesInvoice::where('created_by', creatorId())->whereKey($salesReturn->original_invoice_id)
                ->first(['id', 'cost_centre_id', 'currency_code', 'base_currency_code', 'exchange_rate']);
            $creditNote->cost_centre_id = $invoice?->cost_centre_id;
            // The return is priced in the invoice's currency, so the note keeps the invoice's currency and rate.
            if ($invoice && $invoice->currency_code) {
                $creditNote->currency_code = $invoice->currency_code;
                $creditNote->base_currency_code = $invoice->base_currency_code;
                $creditNote->exchange_rate = $invoice->exchange_rate ?: 1;
                $creditNote->base_amount = round((float) $salesReturn->total_amount * (float) ($invoice->exchange_rate ?: 1), 2);
            }
            $creditNote->return_id = $salesReturn->id;
            $creditNote->reason = 'Sales return - ' . $salesReturn->reason;
            $creditNote->status = 'draft';
            $creditNote->subtotal = $salesReturn->subtotal;
            $creditNote->tax_amount = $salesReturn->tax_amount;
            $creditNote->discount_amount = $salesReturn->discount_amount;
            $creditNote->total_amount = $salesReturn->total_amount;
            $creditNote->applied_amount = 0;
            $creditNote->balance_amount = $salesReturn->total_amount;
            $creditNote->creator_id = Auth::id();
            $creditNote->created_by = creatorId();
            app(AuditTrail::class)->created(function () use ($creditNote, $salesReturn) {
                $creditNote->save();

                // Copy items from return
                foreach ($salesReturn->items as $returnItem) {
                    $noteItem = $creditNote->items()->create([
                        'product_id' => $returnItem->product_id,
                        // Shakir #51 (C1a 8d): the project comes only from the original invoice line; none without one.
                        'project_id' => $returnItem->originalInvoiceItem?->project_id,
                        'quantity' => $returnItem->return_quantity,
                        'unit_price' => $returnItem->unit_price,
                        'discount_percentage' => $returnItem->discount_percentage ?? 0,
                        'discount_amount' => $returnItem->discount_amount ?? 0,
                        'tax_percentage' => $returnItem->tax_percentage ?? 0,
                        'tax_amount' => $returnItem->tax_amount,
                        'total_amount' => $returnItem->total_amount
                    ]);

                    // Copy taxes
                    foreach ($returnItem->taxes as $tax) {
                        $noteItem->taxes()->create([
                            'tax_name' => $tax->tax_name,
                            'tax_rate' => $tax->tax_rate
                        ]);
                    }
                }

                return $creditNote;
            });
        }
    }
}
