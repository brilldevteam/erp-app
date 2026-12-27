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
use Workdo\DoubleEntry\Models\FinanceLoan;
use Workdo\DoubleEntry\Models\FinanceLoanPayment;

/**
 * Finance phase 2 D3b (PROVISIONAL): posts loan journals from the S9 loan register, base-currency loans only.
 *
 * - Drawdown: Dr bank / Cr loan liability on the start date. Refused when a drawdown journal is already linked to the
 *   loan (the GL already has it).
 * - Instalment: Dr loan liability (principal), Dr interest expense (interest), Cr bank, with the schedule figures frozen
 *   at posting. Instalments are posted in order. A recorded repayment can be given: its amount must equal the
 *   instalment; if it already has a journal, that journal is checked line by line (company, posted, accounts, amounts)
 *   and linked instead of posting a second one; otherwise the new journal is dated on the repayment date and linked to it.
 * - Current portion (month-end reporting adjustment): Dr loan liability / Cr short-term loan account for the principal
 *   due in the 12 months after the month end, reversed on day 1 of the next month. It is rerun at each close; it does
 *   not keep the short-term account accurate between closes.
 * - Cancel: a compensating journal on the same date(s), periods open. A linked journal is only unlinked. Instalments are
 *   cancelled newest first; a drawdown only when no instalment is posted.
 * One active posting per loan and slot (drawdown, instalment number, month end) is enforced by the database.
 */
class FinanceLoanPosting
{
    public const ENABLED = 'loan_posting_enabled';
    public const POST_PERMISSION = 'post-loan-journals';
    public const CANCEL_PERMISSION = 'cancel-loan-journals';

    public function __construct(private FinanceLoans $loans, private PeriodLock $lock)
    {
    }

    public static function enabled(?int $company = null): bool
    {
        $company ??= creatorId();

        return FinanceLoans::enabled($company) && ProvisionalFeatures::on(self::ENABLED, $company);
    }

    /** Whether the loan has any active posting: its terms and repayments are then frozen. */
    public static function hasPostings(int $loanId): bool
    {
        return DB::table('finance_loan_postings')->where('loan_id', $loanId)->where('status', 'posted')->exists();
    }

    /** Whether a recorded repayment is linked to an active posting. */
    public static function paymentPosted(int $paymentId): bool
    {
        return DB::table('finance_loan_postings')->where('payment_id', $paymentId)->where('status', 'posted')->exists();
    }

    public function postDrawdown(FinanceLoan $loan): object
    {
        $this->guard($loan, self::POST_PERMISSION);
        if ($loan->drawdown_journal_id) {
            throw ValidationException::withMessages(['loan' => __('A drawdown journal is already linked to this loan: it is not posted again.')]);
        }
        [$liability, $bank] = [$this->account($loan, 'liability_account_id'), $this->account($loan, 'bank_account_id')];
        $date = $loan->start_date->toDateString();
        $amount = round((float) $loan->principal, 2);
        $lines = [['account_id' => $bank, 'debit' => $amount, 'credit' => 0.0], ['account_id' => $liability, 'debit' => 0.0, 'credit' => $amount]];

        return $this->record($loan, 'drawdown', 'drawdown', null, $date, null, $lines, ['principal' => $amount, 'interest' => 0, 'amount' => $amount],
            fn ($id) => ['journal_id' => $this->journal($loan, $date, 'loan_drawdown', $id, "Loan {$loan->number} drawdown", $lines)->id]);
    }

    public function postInstalment(FinanceLoan $loan, int $no, ?int $paymentId = null): object
    {
        $this->guard($loan, self::POST_PERMISSION);
        $row = collect($this->rows($loan))->firstWhere('no', $no);
        if (!$row) {
            abort(404);
        }
        if ($row['payment'] === null) {
            throw ValidationException::withMessages(['instalment' => __('The interest rate is not set: the instalment is Unknown and cannot be posted.')]);
        }
        if ($no > 1 && !DB::table('finance_loan_postings')->where('loan_id', $loan->id)->where('slot', 'i:'.($no - 1))->where('status', 'posted')->exists()) {
            throw ValidationException::withMessages(['instalment' => __('Post instalment :no first: instalments are posted in order.', ['no' => $no - 1])]);
        }
        [$liability, $interest, $bank] = [$this->account($loan, 'liability_account_id'), $this->account($loan, 'interest_account_id'), $this->account($loan, 'bank_account_id')];
        $lines = array_values(array_filter([
            ['account_id' => $liability, 'debit' => $row['principal'], 'credit' => 0.0],
            $row['interest'] > 0 ? ['account_id' => $interest, 'debit' => $row['interest'], 'credit' => 0.0] : null,
            ['account_id' => $bank, 'debit' => 0.0, 'credit' => $row['payment']],
        ]));
        $payment = null;
        if ($paymentId) {
            $payment = FinanceLoanPayment::where('loan_id', $loan->id)->where('created_by', $loan->created_by)->whereKey($paymentId)->first();
            if (!$payment) {
                throw ValidationException::withMessages(['payment_id' => __('This repayment is not recorded on this loan.')]);
            }
            if (self::paymentPosted($payment->id)) {
                throw ValidationException::withMessages(['payment_id' => __('This repayment is already linked to a posted instalment.')]);
            }
            if (abs((float) $payment->amount - $row['payment']) >= 0.005) {
                throw ValidationException::withMessages(['payment_id' => __('The repayment of :paid does not equal instalment :no of :due.', ['paid' => number_format((float) $payment->amount, 2), 'no' => $no, 'due' => number_format($row['payment'], 2)])]);
            }
            if ($payment->journal_id) {
                $this->assertJournalMatches($loan, (int) $payment->journal_id, $lines);
            }
        }
        $date = $payment ? $payment->payment_date->toDateString() : $row['due'];
        $figures = ['principal' => $row['principal'], 'interest' => $row['interest'], 'amount' => $row['payment'], 'payment_id' => $payment?->id];
        if ($payment?->journal_id) {
            return $this->record($loan, 'instalment', 'i:'.$no, $no, $date, null, $lines, $figures + ['linked' => true, 'journal_id' => $payment->journal_id], null, false);
        }

        return $this->record($loan, 'instalment', 'i:'.$no, $no, $date, null, $lines, $figures, function ($id) use ($loan, $date, $no, $lines, $payment) {
            $journal = $this->journal($loan, $date, 'loan_instalment', $id, "Loan {$loan->number} instalment {$no}", $lines);
            if ($payment) {
                $payment->update(['journal_id' => $journal->id]);
            }

            return ['journal_id' => $journal->id];
        });
    }

    public function postCurrentPortion(FinanceLoan $loan, string $monthEnd): object
    {
        $this->guard($loan, self::POST_PERMISSION);
        $day = CarbonImmutable::parse($monthEnd);
        if ($day->toDateString() !== $day->endOfMonth()->toDateString()) {
            throw ValidationException::withMessages(['month_end' => __('Choose the last day of a month.')]);
        }
        $date = $day->toDateString();
        $reversal = $day->addDay()->toDateString();
        $liability = $this->account($loan, 'liability_account_id');
        $short = $this->account($loan, 'short_term_account_id', __('Short-term loan account'));
        if ($short === $liability) {
            throw ValidationException::withMessages(['month_end' => __('The short-term loan account must differ from the loan liability account.')]);
        }
        $rows = $this->rows($loan);
        if (collect($rows)->contains(fn ($r) => $r['principal'] === null)) {
            throw ValidationException::withMessages(['month_end' => __('The schedule is Unknown: the current portion cannot be posted.')]);
        }
        $current = round(collect($rows)->filter(fn ($r) => $r['due'] > $date && $r['due'] <= $day->addYear()->toDateString())->sum('principal'), 2);
        if ($current <= 0) {
            throw ValidationException::withMessages(['month_end' => __('No principal is due in the 12 months after :date.', ['date' => $date])]);
        }
        $lines = [['account_id' => $liability, 'debit' => $current, 'credit' => 0.0], ['account_id' => $short, 'debit' => 0.0, 'credit' => $current]];

        return $this->record($loan, 'reclass', 'r:'.$date, null, $date, $reversal, $lines, ['principal' => $current, 'interest' => 0, 'amount' => $current], function ($id) use ($loan, $date, $reversal, $lines) {
            $journal = $this->journal($loan, $date, 'loan_reclass', $id, "Loan {$loan->number} current portion {$date}", $lines);
            $back = $this->journal($loan, $reversal, 'loan_reclass_reversal', $id, "Reversal of loan {$loan->number} current portion {$date}", $this->mirror($lines), $journal->id);

            return ['journal_id' => $journal->id, 'reversal_journal_id' => $back->id];
        });
    }

    public function cancel(FinanceLoan $loan, int $postingId, string $reason): object
    {
        $this->authorize(self::CANCEL_PERMISSION);
        abort_unless((int) $loan->created_by === (int) creatorId(), 404);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['cancel_reason' => __('Give a reason for cancelling the posting.')]);
        }

        return DB::transaction(function () use ($loan, $postingId, $reason) {
            DB::table('finance_loans')->where('id', $loan->id)->lockForUpdate()->first();
            $posting = DB::table('finance_loan_postings')->where('company_id', $loan->created_by)->where('loan_id', $loan->id)->where('id', $postingId)->first();
            if (!$posting) {
                abort(404);
            }
            if ($posting->status !== 'posted') {
                throw ValidationException::withMessages(['cancel_reason' => __('This posting is already cancelled.')]);
            }
            $active = DB::table('finance_loan_postings')->where('loan_id', $loan->id)->where('status', 'posted');
            if ($posting->kind === 'instalment' && (clone $active)->where('kind', 'instalment')->where('instalment_no', '>', $posting->instalment_no)->exists()) {
                throw ValidationException::withMessages(['cancel_reason' => __('Cancel the later instalments first.')]);
            }
            if ($posting->kind === 'drawdown' && (clone $active)->where('kind', 'instalment')->exists()) {
                throw ValidationException::withMessages(['cancel_reason' => __('Cancel the posted instalments first.')]);
            }
            $update = ['status' => 'cancelled', 'active' => null, 'cancel_reason' => mb_substr($reason, 0, 500), 'cancelled_at' => now(), 'cancelled_by' => Auth::id(), 'updated_at' => now()];
            if (!$posting->linked) {
                $this->lock->assertOpen((int) $loan->created_by, $posting->posting_date, true);
                if ($posting->reversal_date) {
                    $this->lock->assertOpen((int) $loan->created_by, $posting->reversal_date, true);
                }
                $lines = json_decode($posting->lines, true);
                $update['cancel_journal_id'] = $this->journal($loan, $posting->posting_date, 'loan_posting_cancel', $posting->id, "Cancel loan {$loan->number} {$posting->kind}: {$reason}", $this->mirror($lines))->id;
                if ($posting->reversal_date) {
                    $update['cancel_reversal_journal_id'] = $this->journal($loan, $posting->reversal_date, 'loan_posting_cancel', $posting->id, "Cancel reversal of loan {$loan->number} {$posting->kind}: {$reason}", $lines)->id;
                }
                // A journal this posting linked to the repayment is unlinked again; the repayment stays recorded.
                if ($posting->payment_id) {
                    FinanceLoanPayment::whereKey($posting->payment_id)->where('journal_id', $posting->journal_id)->update(['journal_id' => null]);
                }
            }
            DB::table('finance_loan_postings')->where('id', $posting->id)->update($update);

            return DB::table('finance_loan_postings')->find($posting->id);
        });
    }

    /** The loan's postings, newest first, for the loan page. */
    public function postings(FinanceLoan $loan): array
    {
        $rows = DB::table('finance_loan_postings')->where('company_id', $loan->created_by)->where('loan_id', $loan->id)->orderByDesc('id')->get();
        $numbers = DB::table('journal_entries')->where('created_by', $loan->created_by)
            ->whereIn('id', $rows->flatMap(fn ($r) => [$r->journal_id, $r->reversal_journal_id, $r->cancel_journal_id, $r->cancel_reversal_journal_id])->filter()->all())
            ->pluck('journal_number', 'id');

        return $rows->map(fn ($r) => [
            'id' => $r->id, 'kind' => $r->kind, 'instalment_no' => $r->instalment_no, 'posting_date' => $r->posting_date, 'reversal_date' => $r->reversal_date,
            'principal' => (float) $r->principal, 'interest' => (float) $r->interest, 'amount' => (float) $r->amount, 'linked' => (bool) $r->linked, 'payment_id' => $r->payment_id,
            'status' => $r->status, 'cancel_reason' => $r->cancel_reason,
            'journals' => collect([$r->journal_id, $r->reversal_journal_id, $r->cancel_journal_id, $r->cancel_reversal_journal_id])->filter()
                ->map(fn ($id) => ['id' => $id, 'number' => $numbers[$id] ?? '#'.$id, 'url' => $this->loans->journalUrl((int) $id)])->values()->all(),
        ])->all();
    }

    private function rows(FinanceLoan $loan): array
    {
        return $this->loans->schedule((float) $loan->principal, $loan->annual_rate === null ? null : (float) $loan->annual_rate,
            $loan->first_payment_date->toDateString(), (int) $loan->instalments, $loan->frequency, $loan->method);
    }

    private function guard(FinanceLoan $loan, string $permission): void
    {
        $this->authorize($permission);
        abort_unless((int) $loan->created_by === (int) creatorId(), 404);
        if (!self::enabled((int) $loan->created_by)) {
            throw ValidationException::withMessages(['loan' => __('Loan posting is switched off for this company.')]);
        }
        if ($loan->status !== 'active') {
            throw ValidationException::withMessages(['loan' => __('A cancelled loan cannot be posted.')]);
        }
    }

    /** The loan's account for $field, checked to be the company's, active and of the right kind. */
    private function account(FinanceLoan $loan, string $field, ?string $label = null): int
    {
        $category = $field === 'short_term_account_id' ? 'liabilities' : FinanceLoans::ACCOUNTS[$field][0];
        $label ??= __(FinanceLoans::ACCOUNTS[$field][1] ?? $field);
        $account = $loan->{$field} ? ($this->loans->accounts((int) $loan->created_by)[(int) $loan->{$field}] ?? null) : null;
        if (!$account || !$account['active'] || $account['category'] !== $category) {
            throw ValidationException::withMessages(['loan' => __(':account is missing or not the right kind of account.', ['account' => $label])]);
        }

        return (int) $loan->{$field};
    }

    /** A repayment's existing journal must be the company's, posted, and have exactly the instalment's lines. */
    private function assertJournalMatches(FinanceLoan $loan, int $journalId, array $lines): void
    {
        $journal = DB::table('journal_entries')->where('created_by', $loan->created_by)->where('id', $journalId)->first();
        $actual = DB::table('journal_entry_items')->where('journal_entry_id', $journalId)->groupBy('account_id')
            ->selectRaw('account_id, ROUND(SUM(debit_amount), 2) as debit, ROUND(SUM(credit_amount), 2) as credit')->get()
            ->mapWithKeys(fn ($l) => [(int) $l->account_id => [round((float) $l->debit, 2), round((float) $l->credit, 2)]])->sortKeys()->all();
        $expected = collect($lines)->mapWithKeys(fn ($l) => [(int) $l['account_id'] => [round((float) $l['debit'], 2), round((float) $l['credit'], 2)]])->sortKeys()->all();
        if (!$journal || $journal->status !== 'posted' || $actual !== $expected) {
            throw ValidationException::withMessages(['payment_id' => __('The journal linked to this repayment does not match the instalment (company, status, accounts or amounts). Correct the link first.')]);
        }
    }

    /** Insert the posting and its journal(s) in one transaction; a duplicate slot is refused. */
    private function record(FinanceLoan $loan, string $kind, string $slot, ?int $no, string $date, ?string $reversal, array $lines, array $figures, ?\Closure $journals, bool $checkPeriods = true): object
    {
        $company = (int) $loan->created_by;
        if ($checkPeriods) {
            $this->lock->assertOpen($company, $date);
            if ($reversal) {
                $this->lock->assertOpen($company, $reversal);
            }
        }
        $duplicate = fn () => ValidationException::withMessages(['loan' => __('This loan journal is already posted.')]);
        try {
            return DB::transaction(function () use ($loan, $company, $kind, $slot, $no, $date, $reversal, $lines, $figures, $journals, $duplicate) {
                DB::table('finance_loans')->where('id', $loan->id)->lockForUpdate()->first();
                if (DB::table('finance_loan_postings')->where('loan_id', $loan->id)->where('slot', $slot)->where('active', true)->exists()) {
                    throw $duplicate();
                }
                $id = DB::table('finance_loan_postings')->insertGetId([
                    'company_id' => $company, 'loan_id' => $loan->id, 'kind' => $kind, 'slot' => $slot, 'instalment_no' => $no, 'posting_date' => $date, 'reversal_date' => $reversal,
                    'principal' => $figures['principal'], 'interest' => $figures['interest'], 'amount' => $figures['amount'], 'payment_id' => $figures['payment_id'] ?? null,
                    'linked' => $figures['linked'] ?? false, 'journal_id' => $figures['journal_id'] ?? null, 'lines' => json_encode($lines),
                    'status' => 'posted', 'active' => true, 'creator_id' => Auth::id(), 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($journals) {
                    DB::table('finance_loan_postings')->where('id', $id)->update($journals($id));
                }

                return DB::table('finance_loan_postings')->find($id);
            });
        } catch (UniqueConstraintViolationException) {
            throw $duplicate();
        }
    }

    private function mirror(array $lines): array
    {
        return array_map(fn ($l) => ['debit' => $l['credit'], 'credit' => $l['debit']] + $l, $lines);
    }

    private function journal(FinanceLoan $loan, string $date, string $type, int $postingId, string $description, array $lines, ?int $reversalOf = null): JournalEntry
    {
        $company = (int) $loan->created_by;
        $currency = company_setting('defaultCurrency', $company) ?: 'QAR';
        $debit = round(array_sum(array_column($lines, 'debit')), 2);
        $credit = round(array_sum(array_column($lines, 'credit')), 2);
        if (abs($debit - $credit) >= 0.005) {
            throw new \RuntimeException('The loan journal does not balance.');
        }
        $journal = JournalEntry::create([
            'journal_date' => $date, 'entry_type' => 'automatic', 'reference_type' => $type, 'reference_id' => $postingId, 'reversal_of_id' => $reversalOf,
            'description' => mb_substr($description, 0, 500), 'total_debit' => $debit, 'total_credit' => $credit,
            'currency_code' => $currency, 'base_currency_code' => $currency, 'exchange_rate' => 1, 'foreign_amount' => $debit, 'base_amount' => $debit,
            'status' => 'posted', 'creator_id' => Auth::id(), 'created_by' => $company,
        ]);
        foreach ($lines as $line) {
            JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $line['account_id'], 'description' => mb_substr($description, 0, 255),
                'debit_amount' => $line['debit'], 'credit_amount' => $line['credit'], 'creator_id' => Auth::id(), 'created_by' => $company]);
        }
        app(JournalService::class)->updateAccountBalances($journal);

        return $journal;
    }

    private function authorize(string $permission): void
    {
        abort_unless(Auth::user()?->can($permission), 403);
    }
}
