<?php

namespace Workdo\PurchaseOrder\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\PeriodLock;

/**
 * Finance phase 2 D1c (PROVISIONAL): the month-end GRNI accrual. Goods received by the period end and not yet
 * billed on a bill dated by then are accrued Dr Inventory / Cr GRNI on the period end, and the same amount is
 * reversed on day 1 of the next month. Both journals are written in one transaction, never through
 * JournalReversal (which dates open-month reversals today). Cancelling posts a compensating pair on the same two
 * dates; a journal is never reversed twice.
 *
 * As-of snapshot: a receipt or return counts when its receipt date is on or before the period end and it was not
 * cancelled by then; billed quantity counts bills dated on or before the period end that are posted now (their
 * journals are dated in the period). Billed quantity takes the oldest receipt lines first; what is left is valued at
 * the receipt unit cost (order price x order rate). A line of a foreign order without a rate is Unknown and left out, with a note.
 */
class GrniAccrual
{
    public const POSTED_BILL = ['posted', 'partial', 'paid', 'overdue'];

    public function __construct(private PeriodLock $lock)
    {
    }

    /** The last day of the month of the given date; the accrual only runs on a month end. */
    public static function periodEnd(string $date): string
    {
        $day = CarbonImmutable::parse($date);
        if ($day->toDateString() !== $day->endOfMonth()->toDateString()) {
            throw ValidationException::withMessages(['period_end' => __('Choose the last day of a month.')]);
        }

        return $day->toDateString();
    }

    /** ['lines' => [...], 'total' => float, 'unknown' => [...]] for the company and period end. */
    public function snapshot(int $companyId, string $periodEnd): array
    {
        $end = CarbonImmutable::parse($periodEnd)->endOfDay();
        $notCancelledBy = fn ($q) => $q->where('gr.status', 'received')
            ->orWhere(fn ($c) => $c->where('gr.status', 'cancelled')->where('gr.cancelled_at', '>', $end));

        $receipts = DB::table('goods_receipt_items as gri')->join('goods_receipts as gr', 'gr.id', '=', 'gri.goods_receipt_id')
            ->join('purchase_orders as po', 'po.id', '=', 'gr.purchase_order_id')
            ->where('gr.created_by', $companyId)->where('po.created_by', $companyId)->where('gr.type', 'receipt')->where('gr.stock_moved', true)
            ->whereDate('gr.receipt_date', '<=', $periodEnd)->where($notCancelledBy)->where('gri.valued_quantity', '>', 0)
            ->orderBy('gr.receipt_date')->orderBy('gri.id')
            ->get(['gri.id', 'gri.purchase_order_item_id', 'gri.item_name', 'gri.valued_quantity', 'gri.unit_cost', 'gr.receipt_number', 'gr.receipt_date', 'po.purchase_order_number',
                'po.currency_code', 'po.exchange_rate']);
        $base = strtoupper((string) (company_setting('defaultCurrency', $companyId) ?: 'QAR'));
        if ($receipts->isEmpty()) {
            return ['lines' => [], 'total' => 0.0, 'unknown' => []];
        }
        $orderItemIds = $receipts->pluck('purchase_order_item_id')->unique()->values()->all();

        $returned = DB::table('goods_receipt_items as gri')->join('goods_receipts as gr', 'gr.id', '=', 'gri.goods_receipt_id')
            ->where('gr.created_by', $companyId)->where('gr.type', 'return')->where('gr.stock_moved', true)
            ->whereDate('gr.receipt_date', '<=', $periodEnd)->where($notCancelledBy)->whereIn('gri.purchase_order_item_id', $orderItemIds)
            ->groupBy('gri.return_of_item_id')->selectRaw('gri.return_of_item_id as id, SUM(gri.valued_quantity) as qty')->pluck('qty', 'id');

        $billed = DB::table('purchase_order_invoice_items as l')->join('purchase_invoices as b', 'b.id', '=', 'l.purchase_invoice_id')
            ->where('b.created_by', $companyId)->whereIn('b.status', self::POSTED_BILL)->whereDate('b.invoice_date', '<=', $periodEnd)
            ->whereIn('l.purchase_order_item_id', $orderItemIds)
            ->groupBy('l.purchase_order_item_id')->selectRaw('l.purchase_order_item_id as id, SUM(l.quantity) as qty')
            ->pluck('qty', 'id')->map(fn ($v) => (float) $v)->all();

        $lines = [];
        $unknown = [];
        $total = 0.0;
        foreach ($receipts as $receipt) {
            $net = round((float) $receipt->valued_quantity - (float) ($returned[$receipt->id] ?? 0), 4);
            $take = min($net, $billed[$receipt->purchase_order_item_id] ?? 0);
            $billed[$receipt->purchase_order_item_id] = ($billed[$receipt->purchase_order_item_id] ?? 0) - $take;
            $open = round($net - $take, 4);
            if ($open <= 0.00001) {
                continue;
            }
            // A foreign order without a usable rate has no reliable cost: Unknown, never valued at rate 1.
            $noRate = $receipt->currency_code && strtoupper((string) $receipt->currency_code) !== $base && (float) $receipt->exchange_rate <= 0;
            $row = ['receipt' => $receipt->receipt_number, 'receipt_date' => (string) $receipt->receipt_date, 'order' => $receipt->purchase_order_number,
                'item' => $receipt->item_name, 'quantity' => $open, 'unit_cost' => $noRate ? null : (float) $receipt->unit_cost];
            if ($noRate) {
                $row['amount'] = null;
                $unknown[] = $row;
                continue;
            }
            $row['amount'] = round($open * (float) $receipt->unit_cost, 2);
            $total = round($total + $row['amount'], 2);
            $lines[] = $row;
        }

        return ['lines' => $lines, 'total' => $total, 'unknown' => $unknown];
    }

    public function post(int $companyId, string $date): object
    {
        $periodEnd = self::periodEnd($date);
        $reversalDate = CarbonImmutable::parse($periodEnd)->addDay()->toDateString();
        if (!GoodsReceiptPolicy::enabled($companyId)) {
            throw ValidationException::withMessages(['period_end' => __('Goods receipts are switched off for this company.')]);
        }
        $this->lock->assertOpen($companyId, $periodEnd);
        $this->lock->assertOpen($companyId, $reversalDate);
        $accounts = app(GrniPosting::class)->accounts($companyId);
        $inventory = $accounts[GrniPosting::INVENTORY_ACCOUNT];
        $grni = $accounts[GrniPosting::GRNI_ACCOUNT];

        try {
            return DB::transaction(function () use ($companyId, $periodEnd, $reversalDate, $inventory, $grni) {
                $existing = DB::table('grni_accrual_runs')->where('company_id', $companyId)->where('period_end', $periodEnd)->where('active', true)->lockForUpdate()->first();
                if ($existing) {
                    throw ValidationException::withMessages(['period_end' => __('The GRNI accrual for :date is already posted.', ['date' => $periodEnd])]);
                }
                $snapshot = $this->snapshot($companyId, $periodEnd);
                if ($snapshot['total'] <= 0) {
                    throw ValidationException::withMessages(['period_end' => __('Nothing was received and not billed by :date.', ['date' => $periodEnd])]);
                }
                $runId = DB::table('grni_accrual_runs')->insertGetId([
                    'company_id' => $companyId, 'period_end' => $periodEnd, 'reversal_date' => $reversalDate, 'total' => $snapshot['total'],
                    'lines' => json_encode($snapshot), 'status' => 'posted', 'active' => true,
                    'creator_id' => Auth::id(), 'created_by' => $companyId, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $accrual = $this->journal($companyId, $periodEnd, 'grni_accrual', $runId, "GRNI accrual {$periodEnd}", $inventory->id, $grni->id, $snapshot['total']);
                $reversal = $this->journal($companyId, $reversalDate, 'grni_accrual_reversal', $runId, "Reversal of GRNI accrual {$periodEnd}", $grni->id, $inventory->id, $snapshot['total'], $accrual->id);
                DB::table('grni_accrual_runs')->where('id', $runId)->update(['journal_id' => $accrual->id, 'reversal_journal_id' => $reversal->id]);

                return DB::table('grni_accrual_runs')->find($runId);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['period_end' => __('The GRNI accrual for :date is already posted.', ['date' => $periodEnd])]);
        }
    }

    public function cancel(int $companyId, int $runId, string $reason): object
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['cancel_reason' => __('Give a reason for cancelling the accrual.')]);
        }

        return DB::transaction(function () use ($companyId, $runId, $reason) {
            $run = DB::table('grni_accrual_runs')->where('company_id', $companyId)->where('id', $runId)->lockForUpdate()->first();
            if (!$run) {
                abort(404);
            }
            if ($run->status !== 'posted') {
                throw ValidationException::withMessages(['cancel_reason' => __('This accrual is already cancelled.')]);
            }
            $this->lock->assertOpen($companyId, $run->period_end, true);
            $this->lock->assertOpen($companyId, $run->reversal_date, true);
            $accrual = JournalEntry::with('items')->findOrFail($run->journal_id);
            $debit = $accrual->items->firstWhere('debit_amount', '>', 0);
            $credit = $accrual->items->firstWhere('credit_amount', '>', 0);
            $total = (float) $run->total;
            // Compensating pair: the opposite of the accrual on the period end and the opposite of its reversal on day 1.
            $undo = $this->journal($companyId, $run->period_end, 'grni_accrual_cancel', $run->id, "Cancel GRNI accrual {$run->period_end}: {$reason}", $credit->account_id, $debit->account_id, $total);
            $undoReversal = $this->journal($companyId, $run->reversal_date, 'grni_accrual_cancel', $run->id, "Cancel reversal of GRNI accrual {$run->period_end}: {$reason}", $debit->account_id, $credit->account_id, $total);
            DB::table('grni_accrual_runs')->where('id', $run->id)->update([
                'status' => 'cancelled', 'active' => null, 'cancel_reason' => mb_substr($reason, 0, 500), 'cancelled_at' => now(), 'cancelled_by' => Auth::id(),
                'cancel_journal_id' => $undo->id, 'cancel_reversal_journal_id' => $undoReversal->id, 'updated_at' => now(),
            ]);

            return DB::table('grni_accrual_runs')->find($run->id);
        });
    }

    private function journal(int $companyId, string $date, string $type, int $runId, string $description, int $debitAccount, int $creditAccount, float $amount, ?int $reversalOf = null): JournalEntry
    {
        $currency = company_setting('defaultCurrency', $companyId) ?: 'QAR';
        $journal = JournalEntry::create([
            'journal_date' => $date, 'entry_type' => 'automatic', 'reference_type' => $type, 'reference_id' => $runId, 'reversal_of_id' => $reversalOf,
            'description' => mb_substr($description, 0, 500), 'total_debit' => $amount, 'total_credit' => $amount,
            'currency_code' => $currency, 'base_currency_code' => $currency, 'exchange_rate' => 1, 'foreign_amount' => $amount, 'base_amount' => $amount,
            'status' => 'posted', 'creator_id' => Auth::id(), 'created_by' => $companyId,
        ]);
        foreach ([[$debitAccount, $amount, 0], [$creditAccount, 0, $amount]] as [$account, $dr, $cr]) {
            JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $account, 'description' => mb_substr($description, 0, 255),
                'debit_amount' => $dr, 'credit_amount' => $cr, 'creator_id' => Auth::id(), 'created_by' => $companyId]);
        }
        app(JournalService::class)->updateAccountBalances($journal);

        return $journal;
    }
}
