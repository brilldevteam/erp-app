<?php

namespace Workdo\HrAdvanced\Services\Money;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\Payroll;
use Workdo\Hrm\Models\PayrollEntry;
use Workdo\HrAdvanced\Models\HrPayrollItem;
use Workdo\HrAdvanced\Models\HrSalaryHistory;

/**
 * Salary change or increment with an effective date -> payroll adjustment items (kinds salary_adjustment_pay / salary_adjustment_deduct).
 *
 * THE ASSUMPTION (read this before changing anything): Hrm pays the basic salary stored on the employee (employees.basic_salary) at the time
 * the payroll runs, for the WHOLE month, whatever the effective date. HR Advanced salary history (hra_salary_history, one row per change,
 * basic_salary = the basic AFTER the change from effective_date on) does NOT write employees.basic_salary. The old basic of a change is the
 * basic of the previous history row of the same employee, so the first row of an employee has no "old" and never creates an adjustment.
 *
 * What the month should have paid ("correct"): per calendar day the basic of the latest history row on or before that day, summed and divided by
 * the days of the month (an increase effective on the 16th of a 30 day month: old x 15/30 + new x 15/30).
 * What the month pays or paid ("paid"):
 *   - payroll of that month already run: the basic_salary stored on the employee's payroll entry (what was really paid);
 *   - not run yet: the basic stored on the employee right now (what the run will pay).
 * adjustment = correct - paid. Positive = the employee is owed money (item kind salary_adjustment_pay), negative = overpaid (salary_adjustment_deduct).
 * Both cases of the plan fall out of this one formula:
 *   - the employee record ALREADY holds the new salary when payroll runs: paid = new for the whole month, so for an increase the days before
 *     the effective date were overpaid: adjustment = -(new - old) x days_before / days_in_month (deduction); for a decrease it is paid back.
 *   - the record STILL holds the old salary: adjustment = +(new - old) x days_from_effective_date / days_in_month (payment); a decrease is deducted.
 *   - the month was ALREADY paid (retroactive change): the difference to what was paid becomes arrears or a recovery in the next payroll.
 * Once HR updates the employee record the pending items shrink to the pro-rata part (or vanish) at the next sync, so the salary is never paid twice.
 *
 * Which months: from the month of the first change in the window up to the current month; a past month only when a payroll exists for it
 * (a payroll that will never be run is nothing to correct); history rows older than 12 months are ignored. One live item per employee + month
 * (source_type salary_history, source_id = the history row responsible, period_date = last day of the month, so the payroll of that month or the
 * next run takes it). Posted items are never changed or repeated. Amounts are rounded to 2 decimals and are never negative (the kind carries the sign).
 *
 * Limits: only the basic salary is handled (allowances are Hrm records); monthly payrolls are assumed (a month with more than one payroll entry
 * for the employee is skipped); joining / last month pro-rata is not applied to the adjustment.
 *
 * Triggers: syncCompany() from command hra:salary-sync (daily 06:20), and syncEmployee() lazily from PayrollItemService::pending() whenever payroll reads
 * the pending items of an employee. Re-run safe.
 */
class SalaryChangeService
{
    public const WINDOW_MONTHS = 12;

    /** @return array{employees:int, created:int, updated:int, cancelled:int} */
    public function syncCompany(int $companyId, Carbon|string|null $today = null): array
    {
        $today = $today ? Carbon::parse($today)->startOfDay() : now()->startOfDay();
        $total = ['employees' => 0, 'created' => 0, 'updated' => 0, 'cancelled' => 0];
        $ids = HrSalaryHistory::forCompany($companyId)->groupBy('employee_id')->havingRaw('count(*) >= 2')
            ->havingRaw('max(effective_date) >= ?', [$this->windowStart($today)->toDateString()])->pluck('employee_id');
        foreach ($ids as $employeeId) {
            $result = $this->syncEmployee($companyId, (int) $employeeId, $today);
            $total['employees']++;
            foreach (['created', 'updated', 'cancelled'] as $key) {
                $total[$key] += $result[$key];
            }
        }

        return $total;
    }

    /** @return array{created:int, updated:int, cancelled:int} */
    public function syncEmployee(int $companyId, int $employeeId, Carbon|string|null $today = null): array
    {
        $out = ['created' => 0, 'updated' => 0, 'cancelled' => 0];
        $today = $today ? Carbon::parse($today)->startOfDay() : now()->startOfDay();
        $windowStart = $this->windowStart($today);

        $rows = HrSalaryHistory::forCompany($companyId)->where('employee_id', $employeeId)->orderBy('effective_date')->orderBy('id')->get();
        if ($rows->count() < 2 || $rows->last()->effective_date->lt($windowStart)) {
            return $out;
        }
        $employee = Employee::where('created_by', $companyId)->find($employeeId);
        if (!$employee) {
            return $out;
        }

        return DB::transaction(function () use ($companyId, $employee, $rows, $today, $windowStart, $out) {
            // One run at a time per employee: two payroll reads must not both create the same item.
            $employee = Employee::where('created_by', $companyId)->where('id', $employee->id)->lockForUpdate()->first();
            $recordBasic = (float) $employee->basic_salary;
            $timeline = $rows->map(fn (HrSalaryHistory $r) => ['id' => $r->id, 'date' => $r->effective_date->toDateString(), 'basic' => (float) $r->basic_salary])->values()->all();
            $firstChange = Carbon::parse($timeline[1]['date'])->startOfMonth();
            $month = $firstChange->greaterThan($windowStart) ? $firstChange : $windowStart->copy();
            $current = $today->copy()->startOfMonth();

            for (; $month->lte($current); $month->addMonthNoOverflow()) {
                $monthEnd = $month->copy()->endOfMonth()->toDateString();
                $source = $this->responsibleRow($timeline, $monthEnd, $windowStart);
                $existing = HrPayrollItem::forCompany($companyId)->where('employee_id', $employee->id)->where('source_type', 'salary_history')
                    ->whereDate('period_date', $monthEnd)->where('status', '!=', 'cancelled')->first();
                if ($existing && $existing->status === 'posted') {
                    continue;
                }
                $adjustment = $source ? $this->adjustment($companyId, $employee, $timeline, $month, $current, $recordBasic) : null;
                $this->apply($companyId, $employee, $existing, $source, $adjustment, $month, $monthEnd, $out);
            }

            return $out;
        });
    }

    private function windowStart(Carbon $today): Carbon
    {
        return $today->copy()->subMonthsNoOverflow(self::WINDOW_MONTHS)->startOfMonth();
    }

    /** The change (row index >= 1) that explains this month: the latest one effective by the end of the month and inside the window. */
    private function responsibleRow(array $timeline, string $monthEnd, Carbon $windowStart): ?array
    {
        $found = null;
        foreach ($timeline as $i => $row) {
            if ($i >= 1 && $row['date'] <= $monthEnd) {
                $found = $row;
            }
        }

        return $found && $found['date'] >= $windowStart->toDateString() ? $found : null;
    }

    /** correct - paid for one month, rounded to 2 decimals; null when the month cannot be judged (no payroll for a past month, several entries). */
    private function adjustment(int $companyId, Employee $employee, array $timeline, Carbon $month, Carbon $current, float $recordBasic): ?float
    {
        $monthStart = $month->copy()->startOfMonth();
        $monthEnd = $month->copy()->endOfMonth();
        $days = $monthStart->daysInMonth;

        $correct = 0.0;
        for ($d = $monthStart->copy(); $d->lte($monthEnd); $d->addDay()) {
            $day = $d->toDateString();
            $basic = $timeline[0]['basic'];
            foreach ($timeline as $row) {
                if ($row['date'] <= $day) {
                    $basic = $row['basic'];
                }
            }
            $correct += $basic;
        }
        $correct /= $days;

        $entries = PayrollEntry::query()->join('payrolls', 'payrolls.id', '=', 'payroll_entries.payroll_id')
            ->where('payrolls.created_by', $companyId)->where('payroll_entries.employee_id', $employee->user_id)
            ->whereDate('payrolls.pay_period_start', '>=', $monthStart->toDateString())->whereDate('payrolls.pay_period_start', '<=', $monthEnd->toDateString())
            ->get(['payroll_entries.basic_salary']);
        if ($entries->count() > 1) {
            return null;
        }
        if ($entries->count() === 1) {
            $paid = (float) $entries->first()->basic_salary;
        } else {
            if ($month->lt($current) && !$this->payrollExists($companyId, $monthStart, $monthEnd)) {
                return null;
            }
            $paid = $recordBasic;
        }

        return round($correct - $paid, 2);
    }

    private function payrollExists(int $companyId, Carbon $monthStart, Carbon $monthEnd): bool
    {
        return Payroll::where('created_by', $companyId)->whereDate('pay_period_start', '<=', $monthEnd->toDateString())
            ->whereDate('pay_period_end', '>=', $monthStart->toDateString())->exists();
    }

    /** Creates, updates or cancels the pending item of one month so it matches the adjustment. */
    private function apply(int $companyId, Employee $employee, ?HrPayrollItem $existing, ?array $source, ?float $adjustment, Carbon $month, string $monthEnd, array &$out): void
    {
        $amount = $adjustment === null ? 0.0 : abs($adjustment);
        if ($amount < 0.01 || $source === null) {
            if ($existing) {
                $existing->update(['status' => 'cancelled']);
                $out['cancelled']++;
            }

            return;
        }
        $kind = $adjustment > 0 ? 'salary_adjustment_pay' : 'salary_adjustment_deduct';
        $label = __('Salary adjustment') . ' ' . $month->format('Y-m');
        if ($existing) {
            if ($existing->kind !== $kind || (float) $existing->amount !== $amount || (int) $existing->source_id !== (int) $source['id']) {
                $existing->update(['kind' => $kind, 'amount' => $amount, 'label' => $label, 'source_id' => $source['id']]);
                $out['updated']++;
            }

            return;
        }
        HrPayrollItem::createForCompany($companyId, [
            'employee_id' => $employee->id, 'kind' => $kind, 'quantity' => 1, 'amount' => $amount, 'label' => $label,
            'source_type' => 'salary_history', 'source_id' => $source['id'], 'period_date' => $monthEnd, 'status' => 'pending',
        ]);
        $out['created']++;
    }
}
