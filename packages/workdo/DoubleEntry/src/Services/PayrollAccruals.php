<?php

namespace Workdo\DoubleEntry\Services;

use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\CostCentres;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\PeriodLock;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;

/**
 * G3b gratuity accrual and G3c employer pension accrual (PROVISIONAL, Shakir #52; plan section 8).
 *
 * One run per company, kind and month; one journal per run, dated the month end:
 * - gratuity: for each employee, target = the gratuity preview amount at the month end (the S5 formula), line =
 *   target - provision already held (approved opening balance + earlier active run lines). Dr gratuity expense by
 *   department cost centre, Cr gratuity provision (reversed for a negative line). An employee with Unknown data or no
 *   approved opening balance is blocked; the run posts the others only when the user confirms the blocked list.
 *   A leaver's provision is never released by the run.
 * - pension: for each paid payslip of the month (pay date in the month) of an employee whose nationality is in scope,
 *   employer share = min(base, cap) x employer rate, base taken from the stored payslip (basic, basic + the housing
 *   allowance, or gross pay). Dr pension expense by cost centre, Cr pension payable. The employee share is an HRM
 *   deduction type mapped to pension payable in G3a, so both shares meet in the same account.
 * The latest active run of a kind is reversed first; an open month in place, a closed month by a correcting journal on
 * an open date after it.
 */
class PayrollAccruals
{
    public const GRATUITY = 'gratuity_accrual_posting';
    public const PENSION = 'pension_accrual_posting';
    public const KEYS = [
        'gratuity_expense' => 'payroll_gratuity_expense_account',
        'gratuity_provision' => 'payroll_gratuity_provision_account',
        'pension_expense' => 'payroll_pension_expense_account',
        'pension_payable' => 'payroll_pension_payable_account',
    ];
    public const PENSION_BASE = 'pension_salary_base';         // basic | basic_housing | gross
    public const PENSION_CAP = 'pension_salary_cap';           // number, or 'none' when no cap applies
    public const PENSION_HOUSING = 'pension_housing_allowance_type';  // allowance type id for basic_housing

    public static function switchKey(string $kind): string
    {
        return $kind === 'gratuity' ? self::GRATUITY : self::PENSION;
    }

    public static function enabled(string $kind, ?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::switchKey($kind), $company ?? creatorId());
    }

    public static function account(string $key, ?int $company = null): ?int
    {
        return ($v = (int) company_setting(self::KEYS[$key], $company ?? creatorId())) > 0 ? $v : null;
    }

    /** @return array{base:?string, cap:float|string|null, housing:?int} */
    public static function pensionSettings(?int $company = null): array
    {
        $company ??= creatorId();
        $base = (string) company_setting(self::PENSION_BASE, $company);
        $cap = (string) company_setting(self::PENSION_CAP, $company);

        return [
            'base' => in_array($base, ['basic', 'basic_housing', 'gross'], true) ? $base : null,
            'cap' => $cap === 'none' ? 'none' : (is_numeric($cap) && (float) $cap > 0 ? (float) $cap : null),
            'housing' => ($h = (int) company_setting(self::PENSION_HOUSING, $company)) > 0 ? $h : null,
        ];
    }

    /** What stops switching on or posting this kind. */
    public function blockers(string $kind, ?int $company = null): array
    {
        $company ??= (int) creatorId();
        $out = [];
        $pairs = $kind === 'gratuity'
            ? ['gratuity_expense' => [__('Gratuity expense account'), 'expenses'], 'gratuity_provision' => [__('Gratuity provision account'), 'liabilities']]
            : ['pension_expense' => [__('Pension expense account'), 'expenses'], 'pension_payable' => [__('Pension payable account'), 'liabilities']];
        $types = collect(app(LedgerHelper::class)->accounts());
        foreach ($pairs as $key => [$label, $category]) {
            $id = self::account($key, $company);
            if (!$id) {
                $out[] = __(':account is not set.', ['account' => $label]);
            } elseif (($types->get($id)['category'] ?? null) !== $category) {
                $out[] = $label.': '.($category === 'expenses' ? __('choose an expense account.') : __('choose a liability account.'));
            }
        }
        if ($kind === 'gratuity') {
            if (in_array(null, GratuityPreview::formula($company), true)) {
                $out[] = __('The gratuity formula is not complete (Gratuity page).');
            }
            if (!GratuityPreview::enabled($company)) {
                $out[] = __('The gratuity preview must be switched on, so the amounts can be checked before posting.');
            }
        } else {
            $s = PensionPreview::settings($company);
            $p = self::pensionSettings($company);
            if ($s['nationalities'] === null || $s['employer_rate'] === null) {
                $out[] = __('Pension nationalities and employer rate are not set (Pension page).');
            }
            if ($p['base'] === null) {
                $out[] = __('Choose the pension salary base.');
            }
            if ($p['cap'] === null) {
                $out[] = __('Enter the pension salary cap, or tick that no cap applies.');
            }
            if ($p['base'] === 'basic_housing' && !$p['housing']) {
                $out[] = __('Choose the housing allowance type used in the pension base.');
            }
        }

        return $out;
    }

    /**
     * Lines of the month: ['ready' => [...], 'blocked' => [[employee, reason]], 'total' => float].
     * Each ready line: employee_id, name, payroll_entry_id, department_id, cost_centre_id, base, target, previous, amount, snapshot.
     */
    public function preview(string $kind, string $month): array
    {
        $company = (int) creatorId();
        if ($this->blockers($kind, $company)) {
            return ['ready' => [], 'blocked' => [], 'total' => 0.0];
        }

        return $kind === 'gratuity' ? $this->gratuityLines($company, $month) : $this->pensionLines($company, $month);
    }

    public function post(string $kind, string $month, bool $confirmBlocked): array
    {
        $this->guard($kind);
        $company = (int) creatorId();
        if ($blockers = $this->blockers($kind, $company)) {
            throw new DomainException($blockers[0]);
        }
        $date = $this->monthEnd($month);
        if ($date > now()->endOfMonth()->toDateString()) {
            throw new DomainException(__('A future month cannot be posted.'));
        }

        return DB::transaction(function () use ($kind, $month, $confirmBlocked, $company, $date) {
            // A second request for the same kind waits here, then finds the month posted (unique active key).
            DB::table('payroll_accrual_runs')->where('created_by', $company)->where('kind', $kind)->lockForUpdate()->get();
            if (DB::table('payroll_accrual_runs')->where('created_by', $company)->where('kind', $kind)->where('month', $month)->whereNull('reversed_at')->exists()) {
                throw new DomainException(__(':month is already posted.', ['month' => $month]));
            }
            $later = DB::table('payroll_accrual_runs')->where('created_by', $company)->where('kind', $kind)->whereNull('reversed_at')->where('month', '>', $month)->max('month');
            if ($later) {
                throw new DomainException(__(':later is already posted. Months are posted in order.', ['later' => $later]));
            }
            app(PeriodLock::class)->assertOpen($company, $date);
            $built = $this->preview($kind, $month);
            if ($built['blocked'] && !$confirmBlocked) {
                throw new DomainException(__(':n employees are blocked. Fix them, or confirm to post the others.', ['n' => count($built['blocked'])]));
            }
            $lines = array_values(array_filter($built['ready'], fn ($l) => round($l['amount'], 2) != 0.0));
            $total = round(array_sum(array_column($lines, 'amount')), 2);

            $journalId = null;
            if ($lines) {
                $journalId = $this->journal($kind, $month, $date, $company, $lines)->id;
            }
            $runId = DB::table('payroll_accrual_runs')->insertGetId([
                'created_by' => $company, 'kind' => $kind, 'month' => $month, 'journal_entry_id' => $journalId, 'amount' => $total,
                'employees' => count($lines), 'blocked' => json_encode($built['blocked']), 'settings' => json_encode($this->settingsSnapshot($kind, $company)),
                'creator_id' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($built['ready'] as $l) {
                DB::table('payroll_accrual_lines')->insert([
                    'run_id' => $runId, 'employee_id' => $l['employee_id'], 'payroll_entry_id' => $l['payroll_entry_id'], 'department_id' => $l['department_id'],
                    'cost_centre_id' => $l['cost_centre_id'], 'base' => $l['base'], 'target' => $l['target'], 'previous' => $l['previous'],
                    'amount' => round($l['amount'], 2), 'snapshot' => json_encode($l['snapshot']), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            app(AuditTrail::class)->summary('payroll_accrual', $company, $runId, $kind.' '.$month, 'posted',
                ['kind' => $kind, 'month' => $month, 'employees' => count($lines), 'amount' => $total, 'blocked' => count($built['blocked'])]);

            return ['run' => $runId, 'employees' => count($lines), 'amount' => $total, 'blocked' => count($built['blocked'])];
        });
    }

    public function reverse(string $kind, string $month, string $reason, ?string $date = null): array
    {
        $this->guard($kind);
        $company = (int) creatorId();
        $monthEnd = $this->monthEnd($month);

        return DB::transaction(function () use ($kind, $month, $reason, $date, $company, $monthEnd) {
            $run = DB::table('payroll_accrual_runs')->where('created_by', $company)->where('kind', $kind)->where('month', $month)->whereNull('reversed_at')->lockForUpdate()->first();
            if (!$run) {
                throw new DomainException(__('Nothing is posted for :month.', ['month' => $month]));
            }
            $later = DB::table('payroll_accrual_runs')->where('created_by', $company)->where('kind', $kind)->whereNull('reversed_at')->where('month', '>', $month)->max('month');
            if ($later) {
                throw new DomainException(__(':later is also posted. Reverse the latest month first.', ['later' => $later]));
            }
            $lock = app(PeriodLock::class);
            if ($lock->isClosed($company, $monthEnd)) {
                if (!$date) {
                    throw new DomainException(__(':month is closed. Choose an open date after it for the correcting journal.', ['month' => $month]));
                }
                $date = Carbon::parse($date)->toDateString();
                if ($date <= $monthEnd) {
                    throw new DomainException(__('The correcting journal must be dated after :date.', ['date' => $monthEnd]));
                }
                $lock->assertOpen($company, $date);
            } else {
                $date = $monthEnd;
            }
            $reversalId = null;
            if ($run->journal_entry_id) {
                $original = JournalEntry::where('created_by', $company)->with('items')->findOrFail($run->journal_entry_id);
                $description = __('Reversal of :kind accrual :month', ['kind' => $kind, 'month' => $month]);
                $journal = JournalEntry::create([
                    'journal_date' => $date, 'entry_type' => 'automatic', 'reference_type' => 'payroll_accrual_reversal', 'reference_id' => $run->id,
                    'reversal_of_id' => $original->id, 'description' => $description, 'total_debit' => $original->total_credit, 'total_credit' => $original->total_debit,
                    'status' => 'posted', 'creator_id' => Auth::id(), 'created_by' => $company,
                ]);
                foreach ($original->items as $item) {
                    JournalEntryItem::create([
                        'journal_entry_id' => $journal->id, 'account_id' => $item->account_id, 'cost_centre_id' => $item->cost_centre_id,
                        'description' => $description, 'debit_amount' => $item->credit_amount, 'credit_amount' => $item->debit_amount,
                        'creator_id' => Auth::id(), 'created_by' => $company,
                    ]);
                }
                app(JournalService::class)->updateAccountBalances($journal);
                $reversalId = $journal->id;
            }
            DB::table('payroll_accrual_runs')->where('id', $run->id)->update([
                'reversed_at' => now(), 'reversal_journal_id' => $reversalId, 'reversed_by' => Auth::id(), 'reversal_reason' => $reason, 'updated_at' => now(),
            ]);
            app(AuditTrail::class)->summary('payroll_accrual', $company, (int) $run->id, $kind.' '.$month, 'reversed',
                ['kind' => $kind, 'month' => $month, 'amount' => (float) $run->amount, 'date' => $date, 'reason' => $reason]);

            return ['amount' => (float) $run->amount, 'date' => $date];
        });
    }

    /** Active runs and their lines, newest first. */
    public function runs(string $kind): array
    {
        return DB::table('payroll_accrual_runs')->where('created_by', creatorId())->where('kind', $kind)
            ->orderByDesc('month')->orderByDesc('id')->limit(36)
            ->get(['id', 'month', 'amount', 'employees', 'blocked', 'journal_entry_id', 'reversed_at', 'reversal_reason'])
            ->map(fn ($r) => ['id' => $r->id, 'month' => $r->month, 'amount' => (float) $r->amount, 'employees' => (int) $r->employees,
                'blocked' => count(json_decode((string) $r->blocked, true) ?: []), 'reversed' => $r->reversed_at !== null, 'reason' => $r->reversal_reason])
            ->all();
    }

    private function gratuityLines(int $company, string $month): array
    {
        if (GratuityPreview::employeeAccess() !== 'any') {
            throw new DomainException(__('Posting gratuity needs the right to see all employees.'));
        }
        $date = $this->monthEnd($month);
        $preview = app(GratuityPreview::class)->preview(['as_of_date' => $date]);
        $centres = PayrollPosting::settings($company)['centres'];
        $openings = DB::table('payroll_provision_openings')->where('created_by', $company)->pluck('amount', 'employee_id');
        $held = DB::table('payroll_accrual_lines as l')->join('payroll_accrual_runs as r', 'r.id', '=', 'l.run_id')
            ->where('r.created_by', $company)->where('r.kind', 'gratuity')->whereNull('r.reversed_at')
            ->groupBy('l.employee_id')->selectRaw('l.employee_id, SUM(l.amount) as total')->pluck('total', 'employee_id');
        $departments = DB::table('employees')->where('created_by', $company)->pluck('department_id', 'user_id');
        $f = GratuityPreview::formula($company);

        $ready = $blocked = [];
        foreach ($preview['rows'] as $row) {
            if (empty($row['_user_id'])) {
                continue;
            }
            $id = (int) $row['_user_id'];
            if (($row['_style'] ?? '') === 'warning') {
                $blocked[] = [$row['employee'], $row['status']];
                continue;
            }
            if (!isset($openings[$id])) {
                $blocked[] = [$row['employee'], __('No approved opening provision. Enter it (0 when none is held).')];
                continue;
            }
            $target = round((float) ($row['amount'] ?? 0), 2);
            $previous = round((float) $openings[$id] + (float) ($held[$id] ?? 0), 2);
            $department = $departments[$id] ?? null;
            $ready[] = [
                'employee_id' => $id, 'name' => $row['employee'], 'payroll_entry_id' => null, 'department_id' => $department ? (int) $department : null,
                'cost_centre_id' => $department ? ($centres[(int) $department] ?? null) : null, 'base' => $row['salary'] ?? null,
                'target' => $target, 'previous' => $previous, 'amount' => round($target - $previous, 2),
                'snapshot' => ['as_of' => $date, 'years' => $row['years'] ?? '', 'workings' => $row['workings'] ?? '', 'status' => $row['status'] ?? '', 'formula' => $f],
            ];
        }

        return ['ready' => $ready, 'blocked' => $blocked, 'total' => round(array_sum(array_column($ready, 'amount')), 2)];
    }

    private function pensionLines(int $company, string $month): array
    {
        if (GratuityPreview::employeeAccess() !== 'any') {
            throw new DomainException(__('Posting pension needs the right to see all employees.'));
        }
        $s = PensionPreview::settings($company);
        $p = self::pensionSettings($company);
        $centres = PayrollPosting::settings($company)['centres'];
        $housingName = $p['housing'] ? (string) DB::table('allowance_types')->where('created_by', $company)->where('id', $p['housing'])->value('name') : '';
        $from = $month.'-01';
        $to = $this->monthEnd($month);
        $done = DB::table('payroll_accrual_lines as l')->join('payroll_accrual_runs as r', 'r.id', '=', 'l.run_id')
            ->where('r.created_by', $company)->where('r.kind', 'pension')->whereNull('r.reversed_at')->whereNotNull('l.payroll_entry_id')->pluck('l.payroll_entry_id')->all();
        $entries = DB::table('payroll_entries as pe')->join('payrolls as p', 'p.id', '=', 'pe.payroll_id')
            ->leftJoin('employees as e', fn ($j) => $j->on('e.user_id', '=', 'pe.employee_id')->where('e.created_by', $company))
            ->leftJoin('users as u', 'u.id', '=', 'pe.employee_id')
            ->where('pe.created_by', $company)->where('pe.status', 'paid')->whereBetween('p.pay_date', [$from, $to])
            ->whereNotIn('pe.id', $done ?: [0])->orderBy('pe.id')
            ->get(['pe.id', 'pe.employee_id', 'pe.basic_salary', 'pe.gross_pay', 'pe.allowances_breakdown', 'pe.posted_department_id', 'pe.posted_cost_centre_id',
                'e.nationality_code', 'e.department_id', 'u.name']);

        $ready = $blocked = [];
        foreach ($entries as $e) {
            $name = (string) ($e->name ?? '#'.$e->employee_id);
            $code = $e->nationality_code ? strtoupper($e->nationality_code) : null;
            if (!$code) {
                $blocked[] = [$name, __('Nationality missing')];
                continue;
            }
            if (!in_array($code, $s['nationalities'], true)) {
                continue;
            }
            $base = match ($p['base']) {
                'basic' => (float) $e->basic_salary,
                'gross' => (float) $e->gross_pay,
                default => null,
            };
            if ($p['base'] === 'basic_housing') {
                $items = json_decode((string) $e->allowances_breakdown, true);
                if (!is_array($items) || $housingName === '') {
                    $blocked[] = [$name, __('Allowance breakdown missing on the payslip')];
                    continue;
                }
                $base = (float) $e->basic_salary + (float) ($items[$housingName] ?? 0);
            }
            $capped = $p['cap'] === 'none' ? $base : min($base, (float) $p['cap']);
            $amount = round($capped * $s['employer_rate'] / 100, 2);
            $department = $e->posted_department_id ?? $e->department_id;
            $centre = $e->posted_cost_centre_id ?? ($department ? ($centres[(int) $department] ?? null) : null);
            $ready[] = [
                'employee_id' => (int) $e->employee_id, 'name' => $name, 'payroll_entry_id' => (int) $e->id, 'department_id' => $department ? (int) $department : null,
                'cost_centre_id' => $centre ? (int) $centre : null, 'base' => round($base, 2), 'target' => null, 'previous' => null, 'amount' => $amount,
                'snapshot' => ['base_rule' => $p['base'], 'cap' => $p['cap'], 'rate' => $s['employer_rate'], 'capped' => round($capped, 2), 'nationality' => $code],
            ];
        }

        return ['ready' => $ready, 'blocked' => $blocked, 'total' => round(array_sum(array_column($ready, 'amount')), 2)];
    }

    /** One journal: expense per cost centre (signed), one balancing liability line. */
    private function journal(string $kind, string $month, string $date, int $company, array $lines): JournalEntry
    {
        $expense = self::account($kind === 'gratuity' ? 'gratuity_expense' : 'pension_expense', $company);
        $liability = self::account($kind === 'gratuity' ? 'gratuity_provision' : 'pension_payable', $company);
        $byCentre = [];
        foreach ($lines as $l) {
            $key = (string) ($l['cost_centre_id'] ?? '');
            $byCentre[$key] = round(($byCentre[$key] ?? 0) + $l['amount'], 2);
        }
        $net = round(array_sum($byCentre), 2);
        $debits = round(array_sum(array_filter($byCentre, fn ($v) => $v > 0)) + ($net < 0 ? -$net : 0), 2);
        $description = $kind === 'gratuity' ? __('Gratuity accrual :month', ['month' => $month]) : __('Employer pension :month', ['month' => $month]);
        $journal = JournalEntry::create([
            'journal_date' => $date, 'entry_type' => 'automatic', 'reference_type' => 'payroll_accrual_'.$kind, 'reference_id' => 0,
            'description' => $description, 'total_debit' => $debits, 'total_credit' => $debits, 'status' => 'posted',
            'creator_id' => Auth::id(), 'created_by' => $company,
        ]);
        foreach ($byCentre as $centre => $amount) {
            if ($amount == 0.0) {
                continue;
            }
            JournalEntryItem::create([
                'journal_entry_id' => $journal->id, 'account_id' => $expense, 'cost_centre_id' => $centre !== '' ? CostCentres::forLine($expense, (int) $centre) : null,
                'description' => $description, 'debit_amount' => $amount > 0 ? $amount : 0, 'credit_amount' => $amount < 0 ? -$amount : 0,
                'creator_id' => Auth::id(), 'created_by' => $company,
            ]);
        }
        if ($net != 0.0) {
            JournalEntryItem::create([
                'journal_entry_id' => $journal->id, 'account_id' => $liability, 'description' => $description,
                'debit_amount' => $net < 0 ? -$net : 0, 'credit_amount' => $net > 0 ? $net : 0, 'creator_id' => Auth::id(), 'created_by' => $company,
            ]);
        }
        app(JournalService::class)->updateAccountBalances($journal);

        return $journal;
    }

    private function settingsSnapshot(string $kind, int $company): array
    {
        $accounts = $kind === 'gratuity'
            ? ['expense' => self::account('gratuity_expense', $company), 'provision' => self::account('gratuity_provision', $company)]
            : ['expense' => self::account('pension_expense', $company), 'payable' => self::account('pension_payable', $company)];

        return $kind === 'gratuity'
            ? ['formula' => GratuityPreview::formula($company), 'accounts' => $accounts]
            : ['pension' => PensionPreview::settings($company), 'base' => self::pensionSettings($company), 'accounts' => $accounts];
    }

    private function guard(string $kind): void
    {
        $key = self::switchKey($kind);
        abort_unless(self::enabled($kind), 403, ProvisionalFeatures::keyAllowed($key)
            ? ($kind === 'gratuity' ? __('Gratuity accrual posting is switched off for this company.') : __('Pension accrual posting is switched off for this company.'))
            : ProvisionalFeatures::lockedMessage());
    }

    private function monthEnd(string $month): string
    {
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            throw new DomainException(__('Choose a month.'));
        }

        return Carbon::createFromFormat('Y-m-d', $month.'-01')->endOfMonth()->toDateString();
    }
}
