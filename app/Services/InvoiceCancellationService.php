<?php

namespace App\Services;

use App\Models\InvoiceStatusHistory;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\CreditNoteApplication;
use Workdo\Account\Models\CustomerPayment;
use Workdo\Account\Models\CustomerPaymentAllocation;
use Workdo\Account\Models\DebitNote;
use Workdo\Account\Models\DebitNoteApplication;
use Workdo\Account\Models\VendorPayment;
use Workdo\Account\Models\VendorPaymentAllocation;
use Workdo\Account\Services\JournalReversal;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\PeriodLock;

/**
 * Cancels an unpaid invoice or bill of a closed month with a credit or debit note for its full amount in an open month.
 * The document and its journals stay as they are; in an open month it goes back to draft instead.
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
            $reversals = $this->reverse($journals, $note->id, "Credit Note {$note->credit_note_number}", $invoice, $reason, $day,
                fn ($journal) => str_ends_with($journal->reference_type, '_cogs') ? 'credit_note_cogs' : 'credit_note');
            $this->settle($invoice, $note, $day);
            $this->history('sales_invoice', $invoice, $reason, $journals, $reversals, ['credit_note_id' => $note->id, 'credit_note_number' => $note->credit_note_number]);

            return $note;
        });
    }

    public function purchase(PurchaseInvoice $bill, string $reason, ?string $date = null): DebitNote
    {
        $day = $date ?: now()->toDateString();

        return $this->audit->record($bill, 'cancelled', function () use ($bill, $reason, $day) {
            // The same order of locks as for invoices.
            $bill = PurchaseInvoice::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ((int) $bill->created_by !== (int) creatorId()) {
                throw new \RuntimeException(__('Permission denied'));
            }
            if ($bill->cancellation()->exists()) {
                throw new \RuntimeException(__('This bill is already cancelled.'));
            }
            if (class_exists(\Workdo\DoubleEntry\Services\PeriodSchedulePosting::class) && \Workdo\DoubleEntry\Services\PeriodSchedulePosting::blocksSource('purchase_invoice', $bill->id)) {
                throw new \RuntimeException(__('Settle the active deferral schedule of this document first.'));
            }
            if ($bill->status !== 'posted' || (float) $bill->paid_amount != 0 || (float) $bill->debit_note_applied != 0 || $bill->paymentAllocations()->exists()
                || $bill->purchaseReturns()->exists() || DebitNote::where('invoice_id', $bill->id)->exists()) {
                throw new \RuntimeException(__('Only a posted bill without a payment, debit note or return can be cancelled. Use a normal debit note instead.'));
            }
            if ((float) $bill->total_amount <= 0) {
                throw new \RuntimeException(__('This bill has no amount to cancel.'));
            }
            $this->assertMonthClosed((int) $bill->created_by, $bill->invoice_date);
            $journals = $this->journals->postedInvoiceJournals('purchase_invoice', $bill->id);
            if ($journals->isEmpty()) {
                throw new \RuntimeException(__('This bill has no journal of its own, for example because it was imported from Zoho. Use a normal debit note instead.'));
            }

            $this->reversion->removePurchaseStock($bill);
            $note = $this->debitNote($bill, $reason, $day);
            $reversals = $this->reverse($journals, $note->id, "Debit Note {$note->debit_note_number}", $bill, $reason, $day, fn () => 'debit_note');
            $this->settleBill($bill, $note, $day);
            $this->history('purchase_invoice', $bill, $reason, $journals, $reversals, ['debit_note_id' => $note->id, 'debit_note_number' => $note->debit_note_number]);
            $this->releasePurchaseOrders($bill, $note, $reason);

            return $note;
        });
    }

    /** The opposite of the journals themselves, so the accounts, the rate and the cost are the original ones. */
    private function reverse($journals, int $noteId, string $noteLabel, $document, string $reason, string $day, \Closure $referenceType): array
    {
        return $journals->map(function ($journal) use ($noteId, $noteLabel, $document, $reason, $day, $referenceType) {
            $reversal = $this->reversal->reverse($journal, [
                'reference_type' => $referenceType($journal),
                'reference_id' => $noteId,
                'description' => "{$noteLabel}, reversal of {$journal->journal_number} for {$document->invoice_number}: {$reason}",
            ], keepClosed: true, date: $day);
            if ($reversal->status !== 'posted') {
                throw new \RuntimeException(__('The month of this document is open. Use Revert to Draft instead.'));
            }
            $this->journals->updateAccountBalances($reversal);

            return $reversal->id;
        })->all();
    }

    private function history(string $type, $document, string $reason, $journals, array $reversals, array $note): void
    {
        InvoiceStatusHistory::create([
            'document_type' => $type,
            'document_id' => $document->id,
            'from_status' => 'posted',
            'to_status' => 'cancelled',
            'action' => 'cancelled',
            'reason' => $reason,
            'metadata' => [
                'invoice_number' => $document->invoice_number,
                'total_amount' => $document->total_amount,
                ...$note,
                'original_journal_ids' => $journals->pluck('id')->all(),
                'reversal_journal_ids' => $reversals,
            ],
            'actor_id' => Auth::id(),
            'created_by' => creatorId(),
        ]);
    }

    private function assertCanCancel(SalesInvoice $invoice): void
    {
        if ((int) $invoice->created_by !== (int) creatorId()) {
            throw new \RuntimeException(__('Permission denied'));
        }
        if ($invoice->cancellation()->exists()) {
            throw new \RuntimeException(__('This invoice is already cancelled.'));
        }
        if (class_exists(\Workdo\DoubleEntry\Services\PeriodSchedulePosting::class) && \Workdo\DoubleEntry\Services\PeriodSchedulePosting::blocksSource('sales_invoice', $invoice->id)) {
            throw new \RuntimeException(__('Settle the active deferral schedule of this document first.'));
        }
        if ((float) ($invoice->written_off_amount ?? 0) > 0) {
            throw new \RuntimeException(__('Cancel the bad-debt write-off of this invoice first.'));
        }
        if ($invoice->status !== 'posted' || (float) $invoice->paid_amount != 0 || $invoice->paymentAllocations()->exists()
            || $invoice->salesReturns()->exists() || CreditNote::where('invoice_id', $invoice->id)->exists()) {
            throw new \RuntimeException(__('Only a posted invoice without a payment, deposit, credit note or return can be cancelled. Use a normal credit note instead.'));
        }
        if ((float) $invoice->total_amount <= 0) {
            throw new \RuntimeException(__('This invoice has no amount to cancel.'));
        }
        $this->assertMonthClosed((int) $invoice->created_by, $invoice->invoice_date);
    }

    /**
     * Cancelling is only for a document of a closed month; in an open month it goes back to draft instead. Checked here,
     * on the server, before anything changes (the screen only hides the button). The reversal checks it again later
     * under the period lock, so a month reopened at the same moment is still caught.
     */
    private function assertMonthClosed(int $company, mixed $date): void
    {
        $closedThrough = app(PeriodLock::class)->closedThrough($company);
        if ($closedThrough === null || \Carbon\CarbonImmutable::parse($date)->toDateString() > $closedThrough) {
            throw new \RuntimeException(__('The month of this document is open. Use Revert to Draft instead.'));
        }
    }

    private function creditNote(SalesInvoice $invoice, string $reason, string $day): CreditNote
    {
        return $this->audit->created(function () use ($invoice, $reason, $day) {
            $note = CreditNote::create($invoice->only(['customer_id', 'cost_centre_id', 'subtotal', 'tax_amount', 'discount_amount', 'total_amount',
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
                $note->items()->create($line->only(['product_id', 'item_name', 'project_id', 'description', 'quantity', 'unit_price', 'discount_amount',
                    'tax_percentage', 'tax_amount', 'total_amount']) + [
                        'discount_percentage' => $line->discount_type === 'fixed' ? 0 : $line->discount_percentage,
                    ])->taxes()->createMany($line->taxes->map->only(['tax_name', 'tax_rate'])->all());
            }

            return $note;
        });
    }

    private function debitNote(PurchaseInvoice $bill, string $reason, string $day): DebitNote
    {
        return $this->audit->created(function () use ($bill, $reason, $day) {
            $note = DebitNote::create($bill->only(['vendor_id', 'cost_centre_id', 'subtotal', 'tax_amount', 'discount_amount', 'total_amount',
                'currency_code', 'base_currency_code', 'exchange_rate', 'base_amount']) + [
                    'debit_note_date' => $day,
                    'invoice_id' => $bill->id,
                    'reason' => $reason,
                    'status' => 'applied',
                    'applied_amount' => $bill->total_amount,
                    'balance_amount' => 0,
                    'notes' => "Cancels bill {$bill->invoice_number}.",
                    'approved_by' => Auth::id(),
                    'creator_id' => Auth::id(),
                    'created_by' => $bill->created_by,
                ]);
            foreach ($bill->items()->with('taxes')->orderBy('id')->get() as $line) {
                $note->items()->create($line->only(['product_id', 'item_name', 'description', 'account_id', 'project_id', 'quantity', 'unit_price', 'discount_amount',
                    'tax_percentage', 'tax_amount', 'total_amount']) + [
                        'discount_percentage' => $line->discount_type === 'fixed' ? 0 : $line->discount_percentage,
                        'creator_id' => Auth::id(),
                        'created_by' => $bill->created_by,
                    ])->taxes()->createMany($line->taxes->map->only(['tax_name', 'tax_rate'])->all());
            }

            return $note;
        });
    }

    /**
     * Like Odoo and Zoho, a cancelled bill no longer counts as billed on its purchase order, so the
     * quantity can be billed again. The link to the bill stays for the history, as on the order page.
     */
    private function releasePurchaseOrders(PurchaseInvoice $bill, DebitNote $note, string $reason): void
    {
        if (! class_exists(\Workdo\PurchaseOrder\Models\PurchaseOrder::class) || ! \Illuminate\Support\Facades\Schema::hasTable('purchase_order_invoice_items')) {
            return;
        }
        $orderIds = DB::table('purchase_order_invoice_links')->where('purchase_invoice_id', $bill->id)->pluck('purchase_order_id');
        $orders = \Workdo\PurchaseOrder\Models\PurchaseOrder::whereIn('id', $orderIds)->where('created_by', $bill->created_by)->orderBy('id')->lockForUpdate()->get();
        if ($orders->isEmpty()) {
            return;
        }
        $this->audit->affecting($orders, function () use ($bill, $note, $reason, $orders) {
            DB::table('purchase_order_invoice_items')->where('purchase_invoice_id', $bill->id)->delete();
            foreach ($orders as $order) {
                app(\Workdo\PurchaseOrder\Services\PurchaseOrderToInvoiceService::class)->refreshBillingStatus($order);
                $order->histories()->create([
                    'from_status' => $order->order_status,
                    'to_status' => $order->order_status,
                    'action' => 'bill_cancelled',
                    'comment' => "{$bill->invoice_number}: {$reason}",
                    'user_id' => Auth::id(),
                    'metadata' => ['purchase_invoice_id' => $bill->id, 'debit_note_id' => $note->id],
                ]);
            }
        });
    }

    /** As a vendor payment of 0 that uses the debit note. */
    private function settleBill(PurchaseInvoice $bill, DebitNote $note, string $day): void
    {
        $bank = $this->bank((int) $bill->created_by, __('Add a bank account first. The debit note is applied through a vendor payment of 0, which needs one.'));
        $this->audit->created(function () use ($bill, $note, $day, $bank) {
            $payment = VendorPayment::create($bill->only(['vendor_id', 'currency_code', 'base_currency_code', 'exchange_rate']) + [
                'payment_date' => $day,
                'bank_account_id' => $bank->id,
                'payment_amount' => 0,
                'base_amount' => 0,
                'status' => 'cleared',
                'notes' => "Debit note {$note->debit_note_number} applied to bill {$bill->invoice_number}. No money moved.",
                'creator_id' => Auth::id(),
                'created_by' => $bill->created_by,
            ]);
            $base = round((float) $bill->total_amount * (float) ($bill->exchange_rate ?: 1), 2);
            VendorPaymentAllocation::create([
                'payment_id' => $payment->id,
                'invoice_id' => $bill->id,
                'allocated_amount' => $bill->total_amount,
                'carrying_base_amount' => $base,
                'settlement_base_amount' => $base,
                'exchange_difference' => 0,
            ]);
            DebitNoteApplication::create([
                'debit_note_id' => $note->id,
                'payment_id' => $payment->id,
                'applied_amount' => $bill->total_amount,
                'application_date' => $day,
                'creator_id' => Auth::id(),
                'created_by' => $bill->created_by,
            ]);

            return $payment;
        });

        $bill->update(['paid_amount' => $bill->total_amount, 'balance_amount' => 0, 'status' => 'paid']);
    }

    /** The payment of 0 still needs a bank account; no line is added to it. */
    private function bank(int $company, string $missing): BankAccount
    {
        return BankAccount::where('created_by', $company)->where('account_type', '!=', 'clearing_account')->orderByDesc('is_active')->orderBy('id')->first()
            ?? throw new \RuntimeException($missing);
    }

    /** As a customer payment of 0 that uses the credit note: no money moves and no journal is needed. */
    private function settle(SalesInvoice $invoice, CreditNote $note, string $day): void
    {
        $bank = $this->bank((int) $invoice->created_by, __('Add a bank account first. The credit note is applied through a customer payment of 0, which needs one.'));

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
