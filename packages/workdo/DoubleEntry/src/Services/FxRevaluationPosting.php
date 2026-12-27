<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\PeriodLock;
use Workdo\DoubleEntry\Models\FxRevaluationRate;

/**
 * Finance phase 2 D3a (PROVISIONAL): posts the month-end FX revaluation of open foreign-currency sales invoices and
 * bills, and its reversal on day 1 of the next month, in one transaction (never through JournalReversal, which dates
 * open-month reversals today). Cancelling posts a compensating pair on the same two dates.
 *
 * Rules (plan section 9.1):
 * - the documents and open amounts come from the S3 preview (FxRevaluation::openDocuments), which counts payments
 *   (and the credit notes applied through them) and bad-debt write-offs dated by the revaluation date
 * - a document whose payments, write-offs and balance do not agree is never posted, even if reviewed; a document
 *   saved at rate 1 or without a rate is posted only while an accountant's review still matches it
 * - one control line (1100 receivables, 2000 payables) per document, with the customer or vendor and the document
 *   number; one unrealised gain line and one unrealised loss line. Each document is rounded once to the cent
 * - an included document's currency without a closing rate stops the run: nothing is posted partly
 * - foreign-currency bank accounts are not revalued: the ERP keeps no reconciled foreign balance for them
 */
class FxRevaluationPosting
{
    public const ENABLED = 'fx_revaluation_posting_enabled';
    public const POST_PERMISSION = 'post-fx-revaluation';
    public const CANCEL_PERMISSION = 'cancel-fx-revaluation';

    public function __construct(private FxRevaluation $revaluation, private PeriodLock $lock)
    {
    }

    /** Posting needs both the S3 revaluation and this switch on, and the server lock open. */
    public static function enabled(?int $company = null): bool
    {
        $company ??= creatorId();

        return FxRevaluation::enabled($company) && ProvisionalFeatures::on(self::ENABLED, $company);
    }

    /** The last day of a month; the revaluation only posts on a month end. */
    public static function monthEnd(string $date): string
    {
        $day = CarbonImmutable::parse($date);
        if ($day->toDateString() !== $day->endOfMonth()->toDateString()) {
            throw ValidationException::withMessages(['revaluation_date' => __('Choose the last day of a month.')]);
        }

        return $day->toDateString();
    }

    /**
     * What a run on $date would post: per-document lines, the gain and loss totals, and what is left out and why.
     *
     * @return array{documents:array, left_out:array, missing_rates:array, gain:float, loss:float, rates:array, lines:array}
     */
    public function snapshot(int $company, string $date): array
    {
        $rates = FxRevaluationRate::where('created_by', $company)->whereDate('rate_date', $date)->pluck('rate', 'currency_code')->map(fn ($r) => (float) $r)->all();
        $reviews = $this->revaluation->reviews($company);
        $control = $this->controlAccounts($company);
        $documents = $leftOut = $missing = [];
        $gain = $loss = 0.0;
        foreach ($this->revaluation->openDocuments($company, $date) as $document) {
            $status = $this->revaluation->eligibility($document, $reviews);
            if ($document['balance_check']) {
                $leftOut[] = $this->brief($document, __('The payments, write-offs and balance do not agree.'));
                continue;
            }
            if (!$status['eligible']) {
                $leftOut[] = $this->brief($document, implode(' ', $status['flags']));
                continue;
            }
            $closing = $rates[$document['currency']] ?? null;
            if ($closing === null || $closing <= 0) {
                $missing[$document['currency']] = true;
                continue;
            }
            $booked = round($document['open'] * $document['rate'], 2);
            $revalued = round($document['open'] * $closing, 2);
            $difference = round($revalued - $booked, 2);
            if (abs($difference) < 0.005) {
                continue;
            }
            $isGain = $document['type'] === 'sales_invoice' ? $difference > 0 : $difference < 0;
            $isGain ? $gain += abs($difference) : $loss += abs($difference);
            $documents[] = $this->brief($document, '') + [
                'closing_rate' => $closing, 'booked' => $booked, 'revalued' => $revalued, 'difference' => $difference, 'gain' => $isGain,
                'control_account_id' => $control[$document['type']],
            ];
        }

        $gain = round($gain, 2);
        $loss = round($loss, 2);

        return ['documents' => $documents, 'left_out' => $leftOut, 'missing_rates' => array_keys($missing), 'gain' => $gain, 'loss' => $loss,
            'rates' => $rates, 'lines' => $this->journalLines($documents, $this->revaluation->accounts($company), $gain, $loss)];
    }

    public function post(int $company, string $date): object
    {
        $this->authorize(self::POST_PERMISSION);
        $date = self::monthEnd($date);
        $reversalDate = CarbonImmutable::parse($date)->addDay()->toDateString();
        if (!self::enabled($company)) {
            throw ValidationException::withMessages(['revaluation_date' => __('FX revaluation posting is switched off for this company.')]);
        }
        $accounts = $this->revaluation->accounts($company);
        if (!$accounts['gain'] || !$accounts['loss']) {
            throw ValidationException::withMessages(['revaluation_date' => __('Set the unrealised gain and loss accounts first.')]);
        }
        $control = $this->controlAccounts($company);
        $this->lock->assertOpen($company, $date);
        $this->lock->assertOpen($company, $reversalDate);

        try {
            return DB::transaction(function () use ($company, $date, $reversalDate, $control) {
                // Serialise runs of the same company, then check for an active run on the date.
                DB::table('users')->where('id', $company)->lockForUpdate()->first();
                if (DB::table('fx_revaluation_runs')->where('company_id', $company)->where('revaluation_date', $date)->where('active', true)->exists()) {
                    throw ValidationException::withMessages(['revaluation_date' => __('The FX revaluation for :date is already posted.', ['date' => $date])]);
                }
                $snapshot = $this->snapshot($company, $date);
                if ($snapshot['missing_rates']) {
                    throw ValidationException::withMessages(['revaluation_date' => __('Enter the closing rate on :date for: :currencies.', ['date' => $date, 'currencies' => implode(', ', $snapshot['missing_rates'])])]);
                }
                foreach ($snapshot['documents'] as $document) {
                    if (!$document['control_account_id']) {
                        throw ValidationException::withMessages(['revaluation_date' => __('The receivables (1100) or payables (2000) account is missing.')]);
                    }
                }
                if (!$snapshot['lines']) {
                    throw ValidationException::withMessages(['revaluation_date' => __('There is no revaluation difference to post on :date.', ['date' => $date])]);
                }
                $runId = DB::table('fx_revaluation_runs')->insertGetId([
                    'company_id' => $company, 'revaluation_date' => $date, 'reversal_date' => $reversalDate, 'gain' => $snapshot['gain'], 'loss' => $snapshot['loss'],
                    'rates' => json_encode($snapshot['rates']), 'lines' => json_encode(['documents' => $snapshot['documents'], 'left_out' => $snapshot['left_out'], 'lines' => $snapshot['lines']]),
                    'status' => 'posted', 'active' => true, 'creator_id' => Auth::id(), 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $journal = $this->journal($company, $date, 'fx_revaluation', $runId, "FX revaluation {$date}", $snapshot['lines']);
                $reversal = $this->journal($company, $reversalDate, 'fx_revaluation_reversal', $runId, "Reversal of FX revaluation {$date}", $this->mirror($snapshot['lines']), $journal->id);
                DB::table('fx_revaluation_runs')->where('id', $runId)->update(['journal_id' => $journal->id, 'reversal_journal_id' => $reversal->id]);

                return DB::table('fx_revaluation_runs')->find($runId);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['revaluation_date' => __('The FX revaluation for :date is already posted.', ['date' => $date])]);
        }
    }

    public function cancel(int $company, int $runId, string $reason): object
    {
        $this->authorize(self::CANCEL_PERMISSION);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['cancel_reason' => __('Give a reason for cancelling the revaluation.')]);
        }

        return DB::transaction(function () use ($company, $runId, $reason) {
            $run = DB::table('fx_revaluation_runs')->where('company_id', $company)->where('id', $runId)->lockForUpdate()->first();
            if (!$run) {
                abort(404);
            }
            if ($run->status !== 'posted') {
                throw ValidationException::withMessages(['cancel_reason' => __('This revaluation is already cancelled.')]);
            }
            $this->lock->assertOpen($company, $run->revaluation_date, true);
            $this->lock->assertOpen($company, $run->reversal_date, true);
            $lines = json_decode($run->lines, true)['lines'] ?? [];
            // Compensating pair: the opposite of the revaluation on its date and the opposite of its reversal on day 1.
            $undo = $this->journal($company, $run->revaluation_date, 'fx_revaluation_cancel', $run->id, "Cancel FX revaluation {$run->revaluation_date}: {$reason}", $this->mirror($lines));
            $undoReversal = $this->journal($company, $run->reversal_date, 'fx_revaluation_cancel', $run->id, "Cancel reversal of FX revaluation {$run->revaluation_date}: {$reason}", $lines);
            DB::table('fx_revaluation_runs')->where('id', $run->id)->update([
                'status' => 'cancelled', 'active' => null, 'cancel_reason' => mb_substr($reason, 0, 500), 'cancelled_at' => now(), 'cancelled_by' => Auth::id(),
                'cancel_journal_id' => $undo->id, 'cancel_reversal_journal_id' => $undoReversal->id, 'updated_at' => now(),
            ]);

            return DB::table('fx_revaluation_runs')->find($run->id);
        });
    }

    /** The company's runs, newest first, for the FX revaluation page. */
    public function runs(int $company): array
    {
        $numbers = DB::table('journal_entries')->where('created_by', $company)->where('reference_type', 'like', 'fx_revaluation%')->pluck('journal_number', 'id');

        return DB::table('fx_revaluation_runs')->where('company_id', $company)->orderByDesc('revaluation_date')->orderByDesc('id')->limit(24)->get()
            ->map(fn ($r) => [
                'id' => $r->id, 'revaluation_date' => $r->revaluation_date, 'reversal_date' => $r->reversal_date, 'gain' => (float) $r->gain, 'loss' => (float) $r->loss,
                'status' => $r->status, 'cancel_reason' => $r->cancel_reason, 'documents' => count(json_decode($r->lines, true)['documents'] ?? []),
                'journal_id' => $r->journal_id, 'journal_number' => $numbers[$r->journal_id] ?? null,
                'reversal_journal_id' => $r->reversal_journal_id, 'reversal_journal_number' => $numbers[$r->reversal_journal_id] ?? null,
            ])->all();
    }

    /** @return array{sales_invoice:?int, purchase_invoice:?int} */
    private function controlAccounts(int $company): array
    {
        $ids = DB::table('chart_of_accounts')->where('created_by', $company)->whereIn('account_code', ['1100', '2000'])->pluck('id', 'account_code');

        return ['sales_invoice' => isset($ids['1100']) ? (int) $ids['1100'] : null, 'purchase_invoice' => isset($ids['2000']) ? (int) $ids['2000'] : null];
    }

    private function brief(array $document, string $reason): array
    {
        return ['type' => $document['type'], 'id' => $document['id'], 'number' => $document['number'], 'party_id' => $document['party_id'] ?? null,
            'currency' => $document['currency'], 'rate' => $document['rate'], 'open' => $document['open'], 'reason' => $reason];
    }

    /** One control line per document (with its contact), then one gain and one loss line. */
    private function journalLines(array $documents, array $accounts, float $gain, float $loss): array
    {
        $lines = [];
        foreach ($documents as $document) {
            $amount = round(abs($document['difference']), 2);
            $receivable = $document['type'] === 'sales_invoice';
            // A receivable worth more, or a payable worth less, raises the control account's debit side.
            $debit = $receivable ? $document['difference'] > 0 : $document['difference'] < 0;
            $lines[] = ['account_id' => $document['control_account_id'], 'contact_id' => $document['party_id'], 'description' => ($receivable ? 'Invoice ' : 'Bill ').$document['number'],
                'debit' => $debit ? $amount : 0.0, 'credit' => $debit ? 0.0 : $amount];
        }
        if ($gain > 0) {
            $lines[] = ['account_id' => $accounts['gain'], 'contact_id' => null, 'description' => 'Unrealised FX gain', 'debit' => 0.0, 'credit' => $gain];
        }
        if ($loss > 0) {
            $lines[] = ['account_id' => $accounts['loss'], 'contact_id' => null, 'description' => 'Unrealised FX loss', 'debit' => $loss, 'credit' => 0.0];
        }

        return $lines;
    }

    private function mirror(array $lines): array
    {
        return array_map(fn ($l) => ['debit' => $l['credit'], 'credit' => $l['debit']] + $l, $lines);
    }

    private function journal(int $company, string $date, string $type, int $runId, string $description, array $lines, ?int $reversalOf = null): JournalEntry
    {
        $currency = company_setting('defaultCurrency', $company) ?: 'QAR';
        $debit = round(array_sum(array_column($lines, 'debit')), 2);
        $credit = round(array_sum(array_column($lines, 'credit')), 2);
        if (abs($debit - $credit) >= 0.005) {
            throw new \RuntimeException('The FX revaluation journal does not balance.');
        }
        $journal = JournalEntry::create([
            'journal_date' => $date, 'entry_type' => 'automatic', 'reference_type' => $type, 'reference_id' => $runId, 'reversal_of_id' => $reversalOf,
            'description' => mb_substr($description, 0, 500), 'total_debit' => $debit, 'total_credit' => $credit,
            'currency_code' => $currency, 'base_currency_code' => $currency, 'exchange_rate' => 1, 'foreign_amount' => $debit, 'base_amount' => $debit,
            'status' => 'posted', 'creator_id' => Auth::id(), 'created_by' => $company,
        ]);
        foreach ($lines as $line) {
            JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $line['account_id'], 'contact_id' => $line['contact_id'] ?? null,
                'description' => mb_substr($line['description'] ?? $description, 0, 255), 'debit_amount' => $line['debit'], 'credit_amount' => $line['credit'],
                'creator_id' => Auth::id(), 'created_by' => $company]);
        }
        app(JournalService::class)->updateAccountBalances($journal);

        return $journal;
    }

    private function authorize(string $permission): void
    {
        abort_unless(Auth::user()?->can($permission), 403);
    }
}
