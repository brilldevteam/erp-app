<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\CostCentres;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;

/**
 * G3a (PROVISIONAL, Shakir #52; docs/plans/finance-g3-payroll-plan.md section 8): the full payroll journal.
 *
 * With the switch on, paying a payslip whose pay date is in or after the start month posts two journals in the
 * payment transaction (the caller's), like Odoo's payslip entry then payment, and Zoho Payroll's pay run journal then
 * wage payment:
 * - accrual, dated the payroll period end: Dr salary expense (gross pay, department cost centre), Cr each deduction
 *   type's account, Cr employee loans, Cr salaries payable (net pay);
 * - payment, dated the payment day: Dr salaries payable, Cr bank (net pay).
 * Nothing is posted for a payslip whose stored figures do not add up, whose deduction types are not all mapped, or
 * whose accounts are of the wrong kind: the payment is refused with the payslip named. With the switch off, or before
 * the start month, the old one-line journal (Dr 5200 / Cr bank) is used unchanged. Paid payslips are never re-posted.
 */
class PayrollPosting
{
    public const SWITCH = 'payroll_gross_posting';
    public const START = 'payroll_posting_start';
    public const EXPENSE = 'payroll_account_expense';
    public const PAYABLE = 'payroll_account_payable';
    public const LOANS = 'payroll_account_loans';
    public const DEDUCTIONS = 'payroll_deduction_accounts';     // JSON {deduction_type_id: account_id}
    public const CENTRES = 'payroll_department_centres';        // JSON {department_id: cost_centre_id}
    public const ACCRUAL = 'payroll_accrual';

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::SWITCH, $company ?? creatorId());
    }

    public static function startMonth(?int $company = null): ?string
    {
        $value = (string) company_setting(self::START, $company ?? creatorId());

        return preg_match('/^\d{4}-\d{2}$/', $value) ? $value : null;
    }

    /** @return array{expense:?int, payable:?int, loans:?int, deductions:array<int,int>, centres:array<int,int>} */
    public static function settings(?int $company = null): array
    {
        $company ??= creatorId();
        $id = fn (string $key) => ($v = (int) company_setting($key, $company)) > 0 ? $v : null;
        $map = function (string $key) use ($company) {
            $raw = json_decode((string) company_setting($key, $company), true);
            $out = [];
            foreach (is_array($raw) ? $raw : [] as $k => $v) {
                if ((int) $k > 0 && (int) $v > 0) {
                    $out[(int) $k] = (int) $v;
                }
            }

            return $out;
        };

        return ['expense' => $id(self::EXPENSE), 'payable' => $id(self::PAYABLE), 'loans' => $id(self::LOANS),
            'deductions' => $map(self::DEDUCTIONS), 'centres' => $map(self::CENTRES)];
    }

    /** True when this payslip is posted the G3a way (switch on, start month set, pay date in or after it). */
    public function applies(object $entry): bool
    {
        $company = (int) $entry->created_by;
        $start = self::startMonth($company);
        if (!$start || !self::enabled($company)) {
            return false;
        }

        return substr($this->payDate($entry), 0, 7) >= $start;
    }

    /** What stops switching on: missing or wrong accounts. */
    public function blockers(?int $company = null): array
    {
        $company ??= (int) creatorId();
        $s = self::settings($company);
        $out = [];
        if (!self::startMonth($company)) {
            $out[] = __('Set the first month to post payroll this way.');
        }
        foreach (['expense' => __('Salary expense account'), 'payable' => __('Salaries payable account')] as $key => $label) {
            if (!$s[$key]) {
                $out[] = __(':account is not set.', ['account' => $label]);
            } elseif ($msg = $this->wrongKind($s[$key], $key === 'expense' ? 'expenses' : 'liabilities')) {
                $out[] = $label.': '.$msg;
            }
        }
        if ($s['loans'] && $msg = $this->wrongKind($s['loans'], 'assets')) {
            $out[] = __('Employee loans account').': '.$msg;
        }
        foreach ($s['deductions'] as $type => $account) {
            if ($msg = $this->wrongKind($account, 'liabilities')) {
                $out[] = __('Deduction account').' #'.$type.': '.$msg;
            }
        }

        return $out;
    }

    /**
     * The journal lines of a payslip's accrual, or the problems that stop it. Every figure comes from the stored payslip;
     * each breakdown must add up to its stored total to the cent.
     *
     * @return array{lines:array, problems:array, department:?int, centre:?int}
     */
    public function lines(object $entry): array
    {
        $company = (int) $entry->created_by;
        $s = self::settings($company);
        $problems = [];
        $money = fn ($v) => round((float) $v, 2);
        $name = (string) (DB::table('users')->where('id', $entry->employee_id)->value('name') ?? '#'.$entry->employee_id);

        $leave = $money($entry->half_day_deduction) + $money($entry->absent_day_deduction) + $money($entry->unpaid_leave_deduction) + $money($entry->unpaid_holiday_deduction ?? 0);
        $gross = $money($entry->basic_salary) + $money($entry->total_allowances) + $money($entry->total_manual_overtimes ?? 0) - $leave + $money($entry->attendance_overtime_amount ?? 0);
        if (abs($gross - $money($entry->gross_pay)) >= 0.01) {
            $problems[] = __('Gross pay :stored does not equal its parts (:parts).', ['stored' => number_format($money($entry->gross_pay), 2), 'parts' => number_format($gross, 2)]);
        }
        $net = $money($entry->gross_pay) - $money($entry->total_deductions) - $money($entry->total_loans);
        if (abs($net - $money($entry->net_pay)) >= 0.01) {
            $problems[] = __('Net pay :stored does not equal gross pay less deductions and loans (:calc).', ['stored' => number_format($money($entry->net_pay), 2), 'calc' => number_format($net, 2)]);
        }
        if ($money($entry->net_pay) <= 0) {
            $problems[] = __('Net pay is not above zero.');
        }
        foreach ([['allowances_breakdown', 'total_allowances', __('Allowances')], ['deductions_breakdown', 'total_deductions', __('Deductions')], ['loans_breakdown', 'total_loans', __('Loans')]] as [$json, $total, $label]) {
            $items = $this->breakdown($entry->{$json} ?? null);
            if ($items === null && $money($entry->{$total}) != 0.0) {
                $problems[] = __(':what have no breakdown on the payslip.', ['what' => $label]);
            } elseif ($items !== null && abs(round(array_sum($items), 2) - $money($entry->{$total})) >= 0.01) {
                $problems[] = __(':what breakdown does not add up to the payslip total.', ['what' => $label]);
            }
        }
        foreach (['expense' => __('Salary expense account'), 'payable' => __('Salaries payable account')] as $key => $label) {
            if (!$s[$key]) {
                $problems[] = __(':account is not set.', ['account' => $label]);
            }
        }
        if ($money($entry->total_loans) != 0.0 && !$s['loans']) {
            $problems[] = __('Employee loans account is not set.');
        }

        // Deductions: each name on the payslip must match exactly one deduction type of the company, mapped to an account.
        $credits = [];
        $types = DB::table('deduction_types')->where('created_by', $company)->get(['id', 'name'])->groupBy(fn ($t) => mb_strtolower(trim((string) $t->name)));
        foreach ($this->breakdown($entry->deductions_breakdown ?? null) ?? [] as $label => $amount) {
            if (round($amount, 2) == 0.0) {
                continue;
            }
            $match = $types->get(mb_strtolower(trim((string) $label)), collect());
            if ($match->count() !== 1) {
                $problems[] = __('Deduction ":name" does not match exactly one deduction type.', ['name' => $label]);
                continue;
            }
            $account = $s['deductions'][(int) $match->first()->id] ?? null;
            if (!$account) {
                $problems[] = __('Deduction type ":name" has no account.', ['name' => $label]);
                continue;
            }
            $credits[] = [$account, round($amount, 2), __('Deduction :name', ['name' => $label])];
        }

        $department = DB::table('employees')->where('user_id', $entry->employee_id)->where('created_by', $company)->value('department_id');
        $centre = $department ? ($s['centres'][(int) $department] ?? null) : null;
        if ($problems) {
            return ['lines' => [], 'problems' => array_map(fn ($p) => $name.': '.$p, $problems), 'department' => $department ? (int) $department : null, 'centre' => $centre];
        }

        $lines = [[$s['expense'], $money($entry->gross_pay), 0.0, __('Salary :employee', ['employee' => $name]), $centre]];
        foreach ($credits as [$account, $amount, $text]) {
            $lines[] = [$account, 0.0, $amount, $text, null];
        }
        if ($money($entry->total_loans) != 0.0) {
            $lines[] = [$s['loans'], 0.0, $money($entry->total_loans), __('Loan repayment :employee', ['employee' => $name]), null];
        }
        $lines[] = [$s['payable'], 0.0, $money($entry->net_pay), __('Net pay :employee', ['employee' => $name]), null];

        return ['lines' => $lines, 'problems' => [], 'department' => $department ? (int) $department : null, 'centre' => $centre];
    }

    /**
     * Post the accrual and the payment journals; runs inside the caller's payment transaction. Returns the payment
     * journal (the one that touches the bank, like the old single journal).
     */
    public function post(object $entry, object $bankGlAccount): JournalEntry
    {
        $company = (int) $entry->created_by;
        if ($blockers = $this->blockers($company)) {
            throw new DomainException($blockers[0]);
        }
        if (!empty($entry->accrual_journal_id) || !empty($entry->payment_journal_id)) {
            throw new DomainException(__('This payslip already has payroll journals.'));
        }
        $built = $this->lines($entry);
        if ($built['problems']) {
            throw new DomainException($built['problems'][0]);
        }
        $name = (string) (DB::table('users')->where('id', $entry->employee_id)->value('name') ?? '#'.$entry->employee_id);
        $net = round((float) $entry->net_pay, 2);
        $gross = round((float) $entry->gross_pay, 2);

        $accrual = JournalEntry::create([
            'journal_date' => $this->accrualDate($entry), 'entry_type' => 'automatic', 'reference_type' => self::ACCRUAL, 'reference_id' => $entry->id,
            'description' => __('Payroll :employee', ['employee' => $name]), 'total_debit' => $gross, 'total_credit' => $gross,
            'status' => 'posted', 'creator_id' => Auth::id(), 'created_by' => $company,
        ]);
        foreach ($built['lines'] as [$account, $debit, $credit, $text, $centre]) {
            JournalEntryItem::create([
                'journal_entry_id' => $accrual->id, 'account_id' => $account, 'cost_centre_id' => $centre ? CostCentres::forLine((int) $account, (int) $centre) : null,
                'description' => $text, 'debit_amount' => $debit, 'credit_amount' => $credit, 'creator_id' => Auth::id(), 'created_by' => $company,
            ]);
        }
        $payment = JournalEntry::create([
            'journal_date' => now()->toDateString(), 'entry_type' => 'automatic', 'reference_type' => 'payroll', 'reference_id' => $entry->id,
            'description' => 'Salary Payment - '.$name, 'total_debit' => $net, 'total_credit' => $net,
            'status' => 'posted', 'creator_id' => Auth::id(), 'created_by' => $company,
        ]);
        $s = self::settings($company);
        JournalEntryItem::create(['journal_entry_id' => $payment->id, 'account_id' => $s['payable'], 'description' => __('Net pay :employee', ['employee' => $name]),
            'debit_amount' => $net, 'credit_amount' => 0, 'creator_id' => Auth::id(), 'created_by' => $company]);
        JournalEntryItem::create(['journal_entry_id' => $payment->id, 'account_id' => $bankGlAccount->id, 'description' => 'Salary payment',
            'debit_amount' => 0, 'credit_amount' => $net, 'creator_id' => Auth::id(), 'created_by' => $company]);

        DB::table('payroll_entries')->where('id', $entry->id)->update([
            'posted_department_id' => $built['department'], 'posted_cost_centre_id' => $built['centre'],
            'accrual_journal_id' => $accrual->id, 'payment_journal_id' => $payment->id, 'updated_at' => now(),
        ]);

        return $payment->setRelation('accrual', $accrual);
    }

    public function accrualDate(object $entry): string
    {
        $payroll = DB::table('payrolls')->where('id', $entry->payroll_id)->first(['pay_period_end', 'pay_date']);

        return Carbon::parse($payroll->pay_period_end ?? $payroll->pay_date ?? now())->toDateString();
    }

    private function payDate(object $entry): string
    {
        $payroll = DB::table('payrolls')->where('id', $entry->payroll_id)->first(['pay_period_end', 'pay_date']);

        return Carbon::parse($payroll->pay_date ?? $payroll->pay_period_end ?? now())->toDateString();
    }

    /** name => amount, or null when the breakdown is missing or not a list of numbers. */
    private function breakdown(mixed $raw): ?array
    {
        $value = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
        if (!is_array($value)) {
            return null;
        }
        $out = [];
        foreach ($value as $k => $v) {
            if (!is_numeric($v)) {
                return null;
            }
            $out[(string) $k] = (float) $v;
        }

        return $out;
    }

    private function wrongKind(int $accountId, string $category): ?string
    {
        $account = collect(app(LedgerHelper::class)->accounts())->get($accountId);
        if (!$account || (int) DB::table('chart_of_accounts')->where('id', $accountId)->value('created_by') !== (int) creatorId()) {
            return __('the account is not available.');
        }

        return ($account['category'] ?? null) === $category ? null : match ($category) {
            'expenses' => __('choose an expense account.'),
            'liabilities' => __('choose a liability account.'),
            default => __('choose an asset (receivable) account.'),
        };
    }
}
