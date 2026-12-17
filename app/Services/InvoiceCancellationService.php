<?php

namespace App\Services;

use App\Models\InvoiceStatusHistory;
use App\Models\SalesInvoice;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Auth;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\CreditNoteApplication;
use Workdo\Account\Models\CustomerPayment;
use Workdo\Account\Models\CustomerPaymentAllocation;
use Workdo\Account\Services\JournalReversal;
use Workdo\Account\Services\JournalService;

/**
 * Cancels an unpaid invoice of a closed month with a credit note for its full amount in an open month.
 * The invoice and its journals stay as they are; in an open month the invoice goes back to draft instead.
 */
class InvoiceCancellationService
{
    public function __construct(
        private readonly JournalService $journals,
        private readonly JournalReversal $reversal,
        private readonly InvoiceReversionService $reversion,
        private readonly AuditTrail $audit,
    ) {
    }

    public function sales(SalesInvoice $invoice, string $reason, ?string $date = null): CreditNote
    {
        $day = $date ?: now()->toDateString();

        return $this->audit->record($invoice, 'cancelled', function () use ($invoice, $reason, $day) {
            // Locked in this order everywhere: the invoice, its journals, the stock, and last the closed months.
            $invoice = SalesInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $this->assertCanCancel($invoice);
            $journals = $this->journals->postedInvoiceJournals('sales_invoice', $invoice->id);
            if ($journals->isEmpty()) {
                throw new \RuntimeException(__('This invoice has no journal of its own, for example because it was imported from Zoho. Use a normal credit note instead.'));
            }

            $this->reversion->restoreSalesStock($invoice);
            $note = $this->creditNote($invoice, $reason, $day);
            // The opposite of the journals themselves, so the accounts, the rate and the cost of the sale are the original ones.
            $reversals = $journals->map(function ($journal) use ($invoice, $note, $reason, $day) {
                $reversal = $this->reversal->reverse($journal, [
                    'reference_type' => str_ends_with($journal->reference_type, '_cogs') ? 'credit_note_cogs' : 'credit_note',
                    'reference_id' => $note->id,
                    'description' => "Credit Note {$note->credit_note_number}, reversal of {$journal->journal_number} for {$invoice->invoice_number}: {$reason}",
                ], keepClosed: true, date: $day);
                if ($reversal->status !== 'posted') {
                    throw new \RuntimeException(__('The month of this invoice is open. Use Revert to Draft instead.'));
                }
                $this->journals->updateAccountBalances($reversal);

                return $reversal->id;
            });
            $this->settle($invoice, $note, $day);

            InvoiceStatusHistory::create([
                'document_type' => 'sales_invoice',
                'document_id' => $invoice->id,
                'from_status' => 'posted',
                'to_status' => 'cancelled',
                'action' => 'cancelled',
                'reason' => $reason,
                'metadata' => [
                    'invoice_number' => $invoice->invoice_number,
                    'total_amount' => $invoice->total_amount,
                    'credit_note_id' => $note->id,
                    'credit_note_number' => $note->credit_note_number,
                    'original_journal_ids' => $journals->pluck('id')->all(),
                    'reversal_journal_ids' => $reversals->all(),
                ],
                'actor_id' => Auth::id(),
                'created_by' => creatorId(),
            ]);

            return $note;
        });
    }

    private function assertCanCancel(SalesInvoice $invoice): void
    {
        if ((int) $invoice->created_by !== (int) creatorId()) {
            throw new \RuntimeException(__('Permission denied'));
        }
        if ($invoice->cancellation()->exists()) {
            throw new \RuntimeException(__('This invoice is already cancelled.'));
        }
        if ($invoice->status !== 'posted' || (float) $invoice->paid_amount != 0 || $invoice->paymentAllocations()->exists()
            || $invoice->salesReturns()->exists() || CreditNote::where('invoice_id', $invoice->id)->exists()) {
            throw new \RuntimeException(__('Only a posted invoice without a payment, deposit, credit note or return can be cancelled. Use a normal credit note instead.'));
        }
        if ((float) $invoice->total_amount <= 0) {
            throw new \RuntimeException(__('This invoice has no amount to cancel.'));
        }
    }

    private function creditNote(SalesInvoice $invoice, string $reason, string $day): CreditNote
    {
        return $this->audit->created(function () use ($invoice, $reason, $day) {
            $note = CreditNote::create($invoice->only(['customer_id', 'subtotal', 'tax_amount', 'discount_amount', 'total_amount',
                'currency_code', 'base_currency_code', 'exchange_rate', 'base_amount']) + [
                    'credit_note_date' => $day,
                    'invoice_id' => $invoice->id,
                    'reason' => $reason,
                    'status' => 'applied',
                    'applied_amount' => $invoice->total_amount,
                    'balance_amount' => 0,
                    'notes' => "Cancels invoice {$invoice->invoice_number}.",
                    'approved_by' => Auth::id(),
                    'creator_id' => Auth::id(),
                    'created_by' => $invoice->created_by,
                ]);
            foreach ($invoice->items()->with('taxes')->orderBy('id')->get() as $line) {
                $note->items()->create($line->only(['product_id', 'item_name', 'description', 'quantity', 'unit_price', 'discount_amount',
                    'tax_percentage', 'tax_amount', 'total_amount']) + [
                        'discount_percentage' => $line->discount_type === 'fixed' ? 0 : $line->discount_percentage,
                    ])->taxes()->createMany($line->taxes->map->only(['tax_name', 'tax_rate'])->all());
            }

            return $note;
        });
    }

    /** As a customer payment of 0 that uses the credit note: no money moves and no journal is needed. */
    private function settle(SalesInvoice $invoice, CreditNote $note, string $day): void
    {
        $bank = BankAccount::where('created_by', $invoice->created_by)->where('account_type', '!=', 'clearing_account')
            ->orderByDesc('is_active')->orderBy('id')->first();
        if (!$bank) {
            throw new \RuntimeException(__('Add a bank account first. The credit note is applied through a customer payment of 0, which needs one.'));
        }

        $this->audit->created(function () use ($invoice, $note, $day, $bank) {
            $payment = CustomerPayment::create($invoice->only(['customer_id', 'currency_code', 'base_currency_code', 'exchange_rate']) + [
                'payment_date' => $day,
                'bank_account_id' => $bank->id,
                'payment_amount' => 0,
                'base_amount' => 0,
                'status' => 'cleared',
                'notes' => "Credit note {$note->credit_note_number} applied to invoice {$invoice->invoice_number}. No money moved.",
                'creator_id' => Auth::id(),
                'created_by' => $invoice->created_by,
            ]);
            $base = round((float) $invoice->total_amount * (float) ($invoice->exchange_rate ?: 1), 2);
            CustomerPaymentAllocation::create([
                'payment_id' => $payment->id,
                'invoice_id' => $invoice->id,
                'allocated_amount' => $invoice->total_amount,
                'carrying_base_amount' => $base,
                'settlement_base_amount' => $base,
                'exchange_difference' => 0,
                'creator_id' => Auth::id(),
                'created_by' => $invoice->created_by,
            ]);
            CreditNoteApplication::create([
                'credit_note_id' => $note->id,
                'payment_id' => $payment->id,
                'applied_amount' => $invoice->total_amount,
                'application_date' => $day,
                'creator_id' => Auth::id(),
                'created_by' => $invoice->created_by,
            ]);

            return $payment;
        });

        $invoice->update(['paid_amount' => $invoice->total_amount, 'balance_amount' => 0, 'status' => 'paid']);
    }
}
