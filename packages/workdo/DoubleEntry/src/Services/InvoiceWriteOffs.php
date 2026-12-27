<?php

namespace Workdo\DoubleEntry\Services;

use App\Models\InvoiceStatusHistory;
use App\Models\SalesInvoice;
use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\PeriodLock;
use Workdo\DoubleEntry\Models\InvoiceWriteOff;

/**
 * Finance phase 2 D2b (PROVISIONAL): bad-debt write-off as an invoice action, as in Zoho Books.
 *
 * In one transaction a write-off records an invoice_write_offs row, posts Dr Bad debt / Cr Accounts receivable
 * (1100) at the invoice's saved rate, and reduces the invoice balance; sales_invoices.written_off_amount keeps the
 * active total apart from payments and credit notes. A full write-off leaves the invoice "paid" with a written-off
 * amount, so aging, statements and the credit limit exposure all drop it. The amount can never exceed the open
 * balance. Cancelling posts a compensating journal dated the cancel day (the original is never reversed twice) and
 * gives the balance back. While a write-off is active the invoice cannot go back to draft or be cancelled.
 */
class InvoiceWriteOffs
{
    public const ENABLED = 'invoice_write_off_enabled';
    public const ACCOUNT = 'bad_debt_account_id';
    public const PERMISSION = 'write-off-sales-invoices';
    public const CANCEL_PERMISSION = 'cancel-invoice-write-offs';
    private const OPEN = ['posted', 'partial', 'overdue'];

    public static function enabled(int $company): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company);
    }

    /** The bad debt account of the company: an expense account, or null when not set or not valid. */
    public static function account(int $company): ?ChartOfAccount
    {
        $id = (int) company_setting(self::ACCOUNT, $company);
        if ($id <= 0) {
            return null;
        }
        $account = ChartOfAccount::where('created_by', $company)->find($id);

        return $account && self::isExpense($account) ? $account : null;
    }

    public static function isExpense(ChartOfAccount $account): bool
    {
        $type = DB::table('account_types')->where('id', $account->account_type_id)->first(['category_id']);
        $category = $type ? DB::table('account_categories')->where('id', $type->category_id)->value('type') : null;

        return strtolower((string) $category) === 'expenses';
    }

    public function post(SalesInvoice $invoice, float $amount, string $date, string $reason, ?string $token = null): InvoiceWriteOff
    {
        $company = (int) $invoice->created_by;
        if ($company !== (int) creatorId()) {
            abort(404);
        }
        if (!Auth::user()?->can(self::PERMISSION)) {
            abort(403);
        }
        $this->assertEnabled($company);
        $account = self::account($company) ?? throw ValidationException::withMessages(['amount' => __('Set the bad debt account (an expense account) before writing off an invoice.')]);
        $receivable = ChartOfAccount::where('created_by', $company)->where('account_code', '1100')->first()
            ?? throw ValidationException::withMessages(['amount' => __('The Accounts Receivable account (1100) is missing.')]);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Give a reason for the write-off.')]);
        }
        $date = CarbonImmutable::parse($date)->toDateString();
        $token = $token !== null && $token !== '' ? mb_substr($token, 0, 64) : null;

        try {
            return DB::transaction(function () use ($invoice, $amount, $date, $reason, $token, $company, $account, $receivable) {
                if ($token !== null && ($done = InvoiceWriteOff::where('company_id', $company)->where('request_token', $token)->first())) {
                    return $done;
                }
                $invoice = SalesInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
                if (!in_array($invoice->status, self::OPEN, true) || $invoice->cancellation()->exists()) {
                    throw ValidationException::withMessages(['amount' => __('Only a posted invoice with an open balance can be written off.')]);
                }
                $amount = round($amount, 2);
                $balance = round((float) $invoice->balance_amount, 2);
                if ($amount <= 0 || $amount > $balance + 0.001) {
                    throw ValidationException::withMessages(['amount' => __('The write-off must be more than 0 and at most the open balance of :balance.', ['balance' => number_format($balance, 2)])]);
                }
                if ($date < $invoice->invoice_date->toDateString() || $date > now()->toDateString()) {
                    throw ValidationException::withMessages(['write_off_date' => __('The write-off date must be between the invoice date and today.')]);
                }
                app(PeriodLock::class)->assertOpen($company, $date);

                $base = round($amount * (float) ($invoice->exchange_rate ?: 1), 2);
                $writeOff = InvoiceWriteOff::create([
                    'company_id' => $company, 'sales_invoice_id' => $invoice->id, 'write_off_date' => $date, 'amount' => $amount, 'base_amount' => $base,
                    'reason' => mb_substr($reason, 0, 500), 'status' => 'posted', 'request_token' => $token, 'creator_id' => Auth::id(), 'created_by' => $company,
                ]);
                $journal = $this->journal($invoice, $date, 'invoice_write_off', $writeOff->id, __('Bad debt write-off of :number', ['number' => $invoice->invoice_number]),
                    $account->id, $receivable->id, $amount, $base, null);
                $writeOff->update(['journal_id' => $journal->id]);

                $from = $invoice->status;
                app(AuditTrail::class)->record($invoice, 'written_off', function () use ($invoice, $amount) {
                    $invoice->written_off_amount = round((float) $invoice->written_off_amount + $amount, 2);
                    $invoice->balance_amount = round((float) $invoice->balance_amount - $amount, 2);
                    $invoice->status = $invoice->balance_amount <= 0 ? 'paid' : 'partial';
                    $invoice->save();
                });
                $this->history($invoice, $from, 'written_off', $reason, ['write_off_id' => $writeOff->id, 'amount' => $amount, 'base_amount' => $base, 'journal_id' => $journal->id]);

                return $writeOff;
            });
        } catch (UniqueConstraintViolationException) {
            return InvoiceWriteOff::where('company_id', $company)->where('request_token', $token)->firstOrFail();
        }
    }

    public function cancel(InvoiceWriteOff $writeOff, string $reason): InvoiceWriteOff
    {
        $company = (int) $writeOff->company_id;
        if ($company !== (int) creatorId()) {
            abort(404);
        }
        if (!Auth::user()?->can(self::CANCEL_PERMISSION)) {
            abort(403);
        }
        $this->assertEnabled($company);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Give a reason for cancelling the write-off.')]);
        }

        return DB::transaction(function () use ($writeOff, $reason, $company) {
            $writeOff = InvoiceWriteOff::whereKey($writeOff->id)->lockForUpdate()->firstOrFail();
            if ($writeOff->status !== 'posted') {
                throw ValidationException::withMessages(['reason' => __('This write-off is already cancelled.')]);
            }
            $invoice = SalesInvoice::where('created_by', $company)->whereKey($writeOff->sales_invoice_id)->lockForUpdate()->firstOrFail();
            $today = now()->toDateString();
            app(PeriodLock::class)->assertOpen($company, $today);
            $original = JournalEntry::where('created_by', $company)->findOrFail($writeOff->journal_id);
            $items = JournalEntryItem::where('journal_entry_id', $original->id)->get();
            $debit = (int) $items->firstWhere('debit_amount', '>', 0)->account_id;
            $credit = (int) $items->firstWhere('credit_amount', '>', 0)->account_id;
            // A compensating entry dated today: Dr Accounts receivable / Cr Bad debt.
            $journal = $this->journal($invoice, $today, 'invoice_write_off_cancel', $writeOff->id, __('Cancelled bad debt write-off of :number', ['number' => $invoice->invoice_number]),
                $credit, $debit, (float) $writeOff->amount, (float) $writeOff->base_amount, $original->id);

            $from = $invoice->status;
            app(AuditTrail::class)->record($invoice, 'write_off_cancelled', function () use ($invoice, $writeOff) {
                $invoice->written_off_amount = round(max(0, (float) $invoice->written_off_amount - (float) $writeOff->amount), 2);
                $invoice->balance_amount = round((float) $invoice->total_amount - (float) $invoice->paid_amount - (float) $invoice->written_off_amount, 2);
                $invoice->status = $invoice->balance_amount <= 0 ? 'paid' : ((float) $invoice->paid_amount > 0 || (float) $invoice->written_off_amount > 0 ? 'partial' : 'posted');
                $invoice->save();
            });
            $writeOff->update(['status' => 'cancelled', 'cancel_journal_id' => $journal->id, 'cancel_reason' => mb_substr($reason, 0, 500), 'cancelled_at' => now(), 'cancelled_by' => Auth::id()]);
            $this->history($invoice, $from, 'write_off_cancelled', $reason, ['write_off_id' => $writeOff->id, 'amount' => (float) $writeOff->amount, 'journal_id' => $journal->id]);

            return $writeOff;
        });
    }

    /** Rows for the invoice page. */
    public function forInvoice(SalesInvoice $invoice): array
    {
        return InvoiceWriteOff::where('company_id', $invoice->created_by)->where('sales_invoice_id', $invoice->id)->orderBy('id')->get()
            ->map(fn (InvoiceWriteOff $w) => [
                'id' => $w->id, 'date' => $w->write_off_date->toDateString(), 'amount' => (float) $w->amount, 'base_amount' => (float) $w->base_amount,
                'reason' => $w->reason, 'status' => $w->status, 'cancel_reason' => $w->cancel_reason,
                'journal_number' => $w->journal_id ? JournalEntry::whereKey($w->journal_id)->value('journal_number') : null,
            ])->all();
    }

    private function assertEnabled(int $company): void
    {
        if (!self::enabled($company)) {
            throw ValidationException::withMessages(['amount' => ProvisionalFeatures::allowed()
                ? __('Bad-debt write-off is switched off.') : ProvisionalFeatures::lockedMessage()]);
        }
    }

    private function journal(SalesInvoice $invoice, string $date, string $type, int $id, string $description, int $debitAccount, int $creditAccount, float $amount, float $base, ?int $reversalOf): JournalEntry
    {
        $company = (int) $invoice->created_by;
        $currency = $invoice->currency_code ?: (company_setting('defaultCurrency', $company) ?: 'QAR');
        $journal = JournalEntry::create([
            'journal_date' => $date, 'entry_type' => 'automatic', 'reference_type' => $type, 'reference_id' => $id, 'reversal_of_id' => $reversalOf,
            'description' => mb_substr($description, 0, 500), 'total_debit' => $base, 'total_credit' => $base,
            'currency_code' => $currency, 'base_currency_code' => $invoice->base_currency_code ?: $currency, 'exchange_rate' => $invoice->exchange_rate ?: 1,
            'foreign_amount' => $amount, 'base_amount' => $base, 'status' => 'posted', 'creator_id' => Auth::id(), 'created_by' => $company,
        ]);
        $receivableId = (int) ChartOfAccount::where('created_by', $company)->where('account_code', '1100')->value('id');
        foreach ([[$debitAccount, $base, 0], [$creditAccount, 0, $base]] as [$account, $dr, $cr]) {
            JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $account, 'description' => mb_substr($description, 0, 255),
                'contact_id' => $account === $receivableId ? $invoice->customer_id : null,
                'debit_amount' => $dr, 'credit_amount' => $cr, 'creator_id' => Auth::id(), 'created_by' => $company]);
        }
        app(JournalService::class)->updateAccountBalances($journal);

        return $journal;
    }

    private function history(SalesInvoice $invoice, string $from, string $action, string $reason, array $metadata): void
    {
        InvoiceStatusHistory::create([
            'document_type' => 'sales_invoice', 'document_id' => $invoice->id, 'from_status' => $from, 'to_status' => $invoice->status,
            'action' => $action, 'reason' => mb_substr($reason, 0, 500), 'metadata' => ['invoice_number' => $invoice->invoice_number] + $metadata,
            'actor_id' => Auth::id(), 'created_by' => $invoice->created_by,
        ]);
    }
}
