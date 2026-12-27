<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Workdo\Account\Services\PeriodLock;
use Workdo\DoubleEntry\Models\FinanceLoan;

/**
 * Shakir Step 5 stage S9 (PROVISIONAL): loan register and repayment schedule preview.
 *
 * Nothing is posted: there is no posting code. The schedule is computed every time from the loan's terms.
 * Provisional policy, for the accounts team to validate:
 * - rate per period = annual rate / 12 (monthly) or / 4 (quarterly), nominal, no compounding inside a period;
 * - every instalment, including the first, charges one full period of interest on the opening balance;
 * - annuity: equal instalments rounded to the cent, interest rounded per instalment, the last instalment takes
 *   the rounding so principal adds up to the loan exactly;
 * - equal principal: principal split into whole cents (the first instalments take the extra cents), plus interest;
 * - recorded repayments are applied to instalments oldest first;
 * - current portion = scheduled principal due in the 12 months after the "as of" date.
 * Journal shapes: drawdown Dr bank, Cr loan liability; instalment Dr loan liability (principal),
 * Dr interest expense (interest), Cr bank (total).
 */
class FinanceLoans
{
    public const ENABLED = 'loan_register_enabled';

    /** Field => [category the account must have, label]. */
    public const ACCOUNTS = [
        'liability_account_id' => ['liabilities', 'Loan liability account'],
        'interest_account_id' => ['expenses', 'Interest expense account'],
        'bank_account_id' => ['assets', 'Bank account'],
    ];

    public function __construct(private PeriodSchedules $schedules)
    {
    }

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    public function accounts(int $company): array
    {
        return $this->schedules->accounts($company);
    }

    public function accountLabel(int $company, ?int $id): string
    {
        return $this->schedules->accountLabel($company, $id);
    }

    /**
     * The instalments of a loan. Interest and payment are null when the rate is not known; principal is then
     * only given for the equal-principal method (it does not depend on the rate).
     *
     * @return array<int,array{no:int,due:string,opening:?float,interest:?float,principal:?float,payment:?float,closing:?float}>
     */
    public function schedule(float $principal, ?float $annualRate, string $firstPayment, int $instalments, string $frequency, string $method): array
    {
        if ($instalments < 1 || $principal <= 0) {
            return [];
        }
        $step = $frequency === 'quarterly' ? 3 : 1;
        $first = CarbonImmutable::parse($firstPayment);
        $due = fn (int $k) => $first->addMonthsNoOverflow($k * $step)->toDateString();
        $cents = (int) round($principal * 100);
        $r = $annualRate === null ? null : $annualRate / 100.0 / (12 / $step);

        // Principal parts in whole cents, used by the equal-principal method (and when the rate is 0).
        $equalParts = array_fill(0, $instalments, intdiv($cents, $instalments));
        for ($i = 0; $i < $cents % $instalments; $i++) {
            $equalParts[$i]++;
        }

        $rows = [];
        if ($r === null) {
            if ($method !== 'equal_principal') {
                return array_map(fn ($k) => ['no' => $k + 1, 'due' => $due($k), 'opening' => null, 'interest' => null, 'principal' => null, 'payment' => null, 'closing' => null], range(0, $instalments - 1));
            }
            $balance = $cents;
            foreach ($equalParts as $k => $part) {
                $rows[] = ['no' => $k + 1, 'due' => $due($k), 'opening' => $balance / 100.0, 'interest' => null, 'principal' => $part / 100.0, 'payment' => null, 'closing' => ($balance - $part) / 100.0];
                $balance -= $part;
            }

            return $rows;
        }

        $payment = null;
        if ($method === 'annuity' && $r > 0) {
            $payment = (int) round($cents * $r / (1 - (1 + $r) ** -$instalments));
        }
        $balance = $cents;
        for ($k = 0; $k < $instalments; $k++) {
            $interest = (int) round($balance * $r);
            if ($k === $instalments - 1) {
                $part = $balance;                       // last instalment takes all rounding
            } elseif ($payment !== null) {
                $part = min($balance, $payment - $interest);
            } else {
                $part = $equalParts[$k];
            }
            $rows[] = ['no' => $k + 1, 'due' => $due($k), 'opening' => $balance / 100.0, 'interest' => $interest / 100.0, 'principal' => $part / 100.0, 'payment' => ($part + $interest) / 100.0, 'closing' => ($balance - $part) / 100.0];
            $balance -= $part;
        }

        return $rows;
    }

    /** Recorded repayments applied to instalments oldest first. Adds paid and state to each row. */
    public function applyPayments(array $rows, float $paid, string $asOf): array
    {
        $left = (int) round($paid * 100);
        foreach ($rows as &$row) {
            if ($row['payment'] === null) {
                $row['paid'] = null;
                $row['state'] = 'unknown';
                continue;
            }
            $due = (int) round($row['payment'] * 100);
            $take = max(0, min($due, $left));
            $left -= $take;
            $row['paid'] = $take / 100.0;
            $row['state'] = $take === $due ? 'paid' : ($take > 0 ? 'part_paid' : ($row['due'] <= $asOf ? 'overdue' : 'not_due'));
        }
        unset($row);

        return ['rows' => $rows, 'unapplied' => max(0, $left) / 100.0];
    }

    /** Proposed journal lines, never posted. */
    public function drawdownJournal(FinanceLoan $loan): array
    {
        $amount = round((float) $loan->principal, 2);

        return [
            ['account_id' => $loan->bank_account_id, 'side' => 'debit', 'debit' => $amount, 'credit' => 0.0],
            ['account_id' => $loan->liability_account_id, 'side' => 'credit', 'debit' => 0.0, 'credit' => $amount],
        ];
    }

    public function instalmentJournal(FinanceLoan $loan, array $row): ?array
    {
        if ($row['payment'] === null) {
            return null;
        }

        return array_values(array_filter([
            ['account_id' => $loan->liability_account_id, 'side' => 'debit', 'debit' => $row['principal'], 'credit' => 0.0],
            $row['interest'] > 0 ? ['account_id' => $loan->interest_account_id, 'side' => 'debit', 'debit' => $row['interest'], 'credit' => 0.0] : null,
            ['account_id' => $loan->bank_account_id, 'side' => 'credit', 'debit' => 0.0, 'credit' => $row['payment']],
        ]));
    }

    /** A posted or reversed journal of the company, found by number or id. */
    public function journal(int $company, ?int $id = null, ?string $number = null): ?array
    {
        $query = DB::table('journal_entries')->where('created_by', $company);
        $id ? $query->where('id', $id) : $query->where('journal_number', trim((string) $number));
        $j = $query->first(['id', 'journal_number', 'journal_date', 'status', 'total_debit']);

        return $j ? ['id' => (int) $j->id, 'number' => (string) $j->journal_number, 'date' => substr((string) $j->journal_date, 0, 10), 'status' => (string) $j->status, 'amount' => (float) $j->total_debit, 'url' => $this->journalUrl((int) $j->id)] : null;
    }

    public function journalUrl(int $id): ?string
    {
        return Route::has('account.journal-entries.show') && Auth::user()?->can('view-journal-entries') ? route('account.journal-entries.show', $id) : null;
    }

    /** Everything that needs a look. Each flag is [code, message]. */
    public function flags(FinanceLoan $loan, array $rows, float $paid, float $unapplied, string $asOf): array
    {
        $company = (int) $loan->created_by;
        $flags = [];
        if ($loan->status === 'cancelled') {
            $flags[] = ['cancelled', __('Loan cancelled: :reason', ['reason' => (string) $loan->cancel_reason])];
        }
        if ($loan->annual_rate === null) {
            $flags[] = ['rate_missing', __('Interest rate not set: interest and instalments are Unknown.')];
        }
        foreach (self::ACCOUNTS as $field => [$category, $label]) {
            $account = $loan->{$field} ? ($this->accounts($company)[(int) $loan->{$field}] ?? null) : null;
            if (!$account) {
                $flags[] = ['missing_account', __(':account is missing.', ['account' => __($label)])];
            } elseif (!$account['active']) {
                $flags[] = ['missing_account', __(':account :code is inactive.', ['account' => __($label), 'code' => $account['code']])];
            } elseif ($account['category'] !== $category) {
                $flags[] = ['missing_account', __(':account :code is not the right kind of account.', ['account' => __($label), 'code' => $account['code']])];
            }
        }
        if (!$loan->drawdown_journal_id) {
            $flags[] = ['no_source', __('No drawdown journal is linked: the loan amount is not traced to a source document.')];
        } elseif (!$this->journal($company, (int) $loan->drawdown_journal_id)) {
            $flags[] = ['no_source', __('The linked drawdown journal no longer exists.')];
        }
        $step = $loan->frequency === 'quarterly' ? 3 : 1;
        if ($loan->start_date->addMonthsNoOverflow($step)->toDateString() !== $loan->first_payment_date->toDateString()) {
            $flags[] = ['broken_period', __('The first instalment is not exactly one period after the drawdown; the preview still charges one full period of interest.')];
        }
        if ($unapplied >= 0.005) {
            $flags[] = ['overpaid', __('Recorded repayments are :amount more than the whole schedule.', ['amount' => number_format($unapplied, 2)])];
        }
        $early = $loan->payments->filter(fn ($p) => $p->payment_date->toDateString() < $loan->start_date->toDateString())->count();
        if ($early) {
            $flags[] = ['early_payment', __(':count repayment(s) are dated before the drawdown.', ['count' => $early])];
        }
        $overdue = collect($rows)->whereIn('state', ['overdue', 'part_paid'])->filter(fn ($r) => $r['due'] <= $asOf)->count();
        if ($overdue) {
            $flags[] = ['behind', __(':count instalment(s) due by :date are not fully paid.', ['count' => $overdue, 'date' => $asOf])];
        }
        $lock = app(PeriodLock::class);
        $closed = collect($rows)->filter(fn ($r) => $lock->isClosed($company, $r['due']))->count();
        if ($closed) {
            $flags[] = ['closed_period', __(':count instalment(s) fall in closed periods.', ['count' => $closed])];
        }

        return $flags;
    }

    /** One loan with its schedule, repayments, figures as of a date, journal preview and flags. */
    public function detail(FinanceLoan $loan, string $asOf): array
    {
        $company = (int) $loan->created_by;
        $loan->loadMissing('payments');
        $rows = $this->schedule((float) $loan->principal, $loan->annual_rate === null ? null : (float) $loan->annual_rate,
            $loan->first_payment_date->toDateString(), (int) $loan->instalments, $loan->frequency, $loan->method);
        $paid = round((float) $loan->payments->sum('amount'), 2);
        $applied = $this->applyPayments($rows, $paid, $asOf);
        $rows = $applied['rows'];
        $lock = app(PeriodLock::class);
        $label = fn ($lines) => $lines === null ? null : array_map(fn ($l) => $l + ['account' => $this->accountLabel($company, $l['account_id'])], $lines);
        foreach ($rows as &$row) {
            $row['closed'] = $lock->isClosed($company, $row['due']);
            $row['journal'] = $label($this->instalmentJournal($loan, $row));
        }
        unset($row);
        $known = collect($rows)->every(fn ($r) => $r['principal'] !== null);
        $dueBy = collect($rows)->filter(fn ($r) => $r['due'] <= $asOf);
        $inYear = collect($rows)->filter(fn ($r) => $r['due'] > $asOf && $r['due'] <= CarbonImmutable::parse($asOf)->addYear()->toDateString());
        $balance = $known && $loan->start_date->toDateString() <= $asOf ? round((float) $loan->principal - $dueBy->sum('principal'), 2) : ($known ? 0.0 : null);
        $current = $known ? round($inYear->sum('principal'), 2) : null;

        return [
            'rows' => $rows,
            'payments' => $loan->payments->sortBy('payment_date')->values()->map(fn ($p) => [
                'id' => $p->id, 'payment_date' => $p->payment_date->toDateString(), 'amount' => (float) $p->amount, 'reference' => $p->reference,
                'notes' => $p->notes, 'journal' => $p->journal_id ? $this->journal($company, (int) $p->journal_id) : null,
            ])->all(),
            'drawdown' => $loan->drawdown_journal_id ? $this->journal($company, (int) $loan->drawdown_journal_id) : null,
            'drawdown_journal' => $label($this->drawdownJournal($loan)),
            'totals' => [
                'interest' => collect($rows)->every(fn ($r) => $r['interest'] !== null) ? round(collect($rows)->sum('interest'), 2) : null,
                'principal' => $known ? round(collect($rows)->sum('principal'), 2) : null,
                'payments' => collect($rows)->every(fn ($r) => $r['payment'] !== null) ? round(collect($rows)->sum('payment'), 2) : null,
                'paid' => $paid,
                'unapplied' => $applied['unapplied'],
                'scheduled_balance' => $balance,
                'current' => $current,
                'non_current' => $balance === null || $current === null ? null : round(max(0, $balance - $current), 2),
            ],
            'flags' => $this->flags($loan, $rows, $paid, $applied['unapplied'], $asOf),
        ];
    }

    /** Finance report "Loan Register and Repayment Schedule (Provisional)". */
    public function report(array $filters): array
    {
        $company = creatorId();
        $asOf = $filters['as_of_date'] ?? now()->toDateString();
        $columns = [
            ['key' => 'loan', 'label' => __('Loan'), 'type' => 'text'],
            ['key' => 'due', 'label' => __('Due date'), 'type' => 'text'],
            ['key' => 'opening', 'label' => __('Opening balance'), 'type' => 'money'],
            ['key' => 'interest', 'label' => __('Interest'), 'type' => 'money'],
            ['key' => 'principal', 'label' => __('Principal'), 'type' => 'money'],
            ['key' => 'payment', 'label' => __('Instalment'), 'type' => 'money'],
            ['key' => 'paid', 'label' => __('Paid (recorded)'), 'type' => 'money'],
            ['key' => 'state', 'label' => __('State'), 'type' => 'text'],
            ['key' => 'flags', 'label' => __('Needs a look'), 'type' => 'text'],
        ];
        $notes = [
            __('Provisional (Shakir Step 5): the loan schedule method and journal shapes are waiting for approval by the accounts team. This is a preview: nothing is posted, and no balance changes.'),
            __('Rate per period = annual rate / 12 (monthly) or / 4 (quarterly). Each instalment charges one full period of interest on the opening balance. Annuity: equal instalments, the last one takes the rounding. Equal principal: principal split into whole cents plus interest.'),
            __('Recorded repayments are applied to instalments oldest first. Current portion = scheduled principal due in the 12 months after the date. Interest Unknown means the rate is not set; it is not 0.'),
            __('Proposed journals: drawdown Dr bank, Cr loan liability; instalment Dr loan liability (principal), Dr interest expense (interest), Cr bank.'),
        ];
        if (!self::enabled($company)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('The loan register is switched off for this company. A user with the right to manage it can switch it on on the Loans page.')]];
        }
        $states = ['paid' => __('Paid'), 'part_paid' => __('Part paid'), 'overdue' => __('Due, not paid'), 'not_due' => __('Not due'), 'unknown' => __('Unknown')];
        $rows = [];
        $sum = ['balance' => 0.0, 'current' => 0.0, 'paid' => 0.0];
        $unknown = 0;
        $flagged = 0;
        $cancelled = 0;
        foreach (FinanceLoan::where('created_by', $company)->with('payments')->orderBy('number')->get() as $loan) {
            if ($loan->status === 'cancelled') {
                $cancelled++;
                continue;
            }
            $d = $this->detail($loan, $asOf);
            $flagged += $d['flags'] ? 1 : 0;
            $link = Route::has('double-entry.loans.show') ? route('double-entry.loans.show', $loan->id) : null;
            $rows[] = [
                'loan' => trim($loan->number.' - '.$loan->lender.($loan->reference ? ' ('.$loan->reference.')' : '')),
                'opening' => (float) $loan->principal,
                'paid' => $d['totals']['paid'],
                'state' => $d['totals']['scheduled_balance'] === null ? __('Balance Unknown') : __('Scheduled balance :balance, current :current', ['balance' => number_format($d['totals']['scheduled_balance'], 2), 'current' => number_format((float) $d['totals']['current'], 2)]),
                'flags' => collect($d['flags'])->pluck(1)->implode(' '),
                '_style' => $d['flags'] ? 'warning' : 'subtotal',
                '_link' => array_filter(['loan' => $link]),
            ];
            foreach ($d['rows'] as $r) {
                $rows[] = [
                    'loan' => __('Instalment :no', ['no' => $r['no']]).($r['closed'] ? ' ('.__('closed').')' : ''),
                    'due' => $r['due'], 'opening' => $r['opening'], 'interest' => $r['interest'], 'principal' => $r['principal'],
                    'payment' => $r['payment'], 'paid' => $r['paid'], 'state' => $states[$r['state']], 'level' => 1,
                    '_style' => in_array($r['state'], ['overdue', 'unknown'], true) ? 'warning' : null,
                ];
            }
            $sum['paid'] += $d['totals']['paid'];
            if ($d['totals']['scheduled_balance'] === null) {
                $unknown++;
            } else {
                $sum['balance'] += $d['totals']['scheduled_balance'];
                $sum['current'] += (float) $d['totals']['current'];
            }
        }
        $suffix = $unknown ? ' ('.__('known values only').')' : '';

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('Scheduled loan balance').$suffix, 'value' => round($sum['balance'], 2), 'type' => 'money', 'warning' => $unknown > 0],
                ['label' => __('Current portion (next 12 months)').$suffix, 'value' => round($sum['current'], 2), 'type' => 'money', 'warning' => $unknown > 0],
                ['label' => __('Non-current portion').$suffix, 'value' => round($sum['balance'] - $sum['current'], 2), 'type' => 'money', 'warning' => $unknown > 0],
                ['label' => __('Repayments recorded'), 'value' => round($sum['paid'], 2), 'type' => 'money'],
                ['label' => __('Loans with Unknown balance'), 'value' => $unknown, 'type' => 'number', 'warning' => $unknown > 0],
                ['label' => __('Loans that need a look'), 'value' => $flagged, 'type' => 'number', 'warning' => $flagged > 0],
                ['label' => __('Cancelled loans (not shown)'), 'value' => $cancelled, 'type' => 'number'],
            ],
            'notes' => $notes,
        ];
    }
}
