<?php

namespace Workdo\HrAdvanced\Services\Leave;

use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\LeaveApplication;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrLeaveLedger;
use Workdo\HrAdvanced\Models\HrLeavePolicy;

/**
 * The one leave ledger (hra_leave_ledger). Signed days: credits (+) opening, accrual, positive adjustment; days taken (-);
 * a reversal (+) cancels a taken row. Closing balance of a bucket and year = sum of days. Rows are never edited or deleted.
 *
 * Entitlement rule used by the request checks:
 *  - policy entitlement NULL            -> no balance check ("policy not set")
 *  - accrual none                        -> available = entitlement + ledger sum for the year (opening/adjustments/taken)
 *  - accrual monthly or yearly           -> available = ledger sum for the year (accrual runs credit the ledger)
 */
class LeaveBalanceService
{
    public function __construct(private LeavePolicyResolver $policies = new LeavePolicyResolver())
    {
    }

    public function balance(int $companyId, int $employeeId, string $bucket, int $year): float
    {
        return round((float) HrLeaveLedger::forCompany($companyId)->where('employee_id', $employeeId)->where('bucket', $bucket)->where('year', $year)->sum('days'), 2);
    }

    /** Opening / accrued / taken / adjusted / closing for one bucket and year (reversals count as taken, which they undo). */
    public function summary(int $companyId, int $employeeId, string $bucket, int $year): array
    {
        $rows = HrLeaveLedger::forCompany($companyId)->where('employee_id', $employeeId)->where('bucket', $bucket)->where('year', $year)
            ->selectRaw('entry_type, sum(days) as total')->groupBy('entry_type')->pluck('total', 'entry_type');
        $opening = round((float) ($rows['opening'] ?? 0), 2);
        $accrued = round((float) ($rows['accrual'] ?? 0), 2);
        $taken = round((float) ($rows['taken'] ?? 0) + (float) ($rows['reversal'] ?? 0), 2);
        $adjusted = round((float) ($rows['adjustment'] ?? 0), 2);

        return ['opening' => $opening, 'accrued' => $accrued, 'taken' => $taken, 'adjusted' => $adjusted, 'closing' => round($opening + $accrued + $taken + $adjusted, 2)];
    }

    /** Days that are requested but not yet approved (they are not on the ledger yet). */
    public function pendingDays(int $companyId, int $employeeId, string $bucket, int $year, ?int $exceptApplicationId = null): float
    {
        return round((float) HrLeaveDetail::forCompany($companyId)->where('employee_id', $employeeId)->where('state', 'requested')
            ->when($exceptApplicationId, fn ($q) => $q->where('leave_application_id', '!=', $exceptApplicationId))
            ->whereHas('application', fn ($q) => $q->whereYear('start_date', $year))
            ->get(['kind', 'days', 'excess_annual_days'])
            ->sum(fn ($d) => $bucket === 'annual' ? ($d->kind === 'annual' ? (float) $d->days : (float) $d->excess_annual_days) : ($d->kind === $bucket ? (float) $d->days - (float) $d->excess_annual_days : 0)), 2);
    }

    /** Days available to request now for this bucket, or null when the policy has no entitlement yet (check skipped). */
    public function available(int $companyId, int $employeeId, ?HrLeavePolicy $policy, string $bucket, int $year, ?int $exceptApplicationId = null): ?float
    {
        if (!$policy || $policy->entitlement_days_per_year === null) {
            return null;
        }
        $base = $policy->accrual === 'none' ? (float) $policy->entitlement_days_per_year : 0.0;

        return round($base + $this->balance($companyId, $employeeId, $bucket, $year) - $this->pendingDays($companyId, $employeeId, $bucket, $year, $exceptApplicationId), 2);
    }

    // ------------------------------------------------------------------ writes

    /**
     * Inserts one ledger row. Returns null when the same row already exists (unique keys), so callers are idempotent.
     */
    public function post(int $companyId, array $row, ?int $actorId = null): ?HrLeaveLedger
    {
        $row += ['leave_application_id' => null, 'period_key' => null, 'reason' => null, 'is_imported' => false, 'entered_by' => $actorId];
        $exists = HrLeaveLedger::forCompany($companyId)->where('employee_id', $row['employee_id'])->where('bucket', $row['bucket'])->where('entry_type', $row['entry_type'])
            ->where(function ($q) use ($row) {
                $q->when($row['leave_application_id'], fn ($w) => $w->where('leave_application_id', $row['leave_application_id'])->where('source', $row['source']))
                    ->when(!$row['leave_application_id'] && $row['period_key'], fn ($w) => $w->where('period_key', $row['period_key']))
                    ->when(!$row['leave_application_id'] && !$row['period_key'], fn ($w) => $w->whereRaw('1 = 0'));
            })->exists();
        if ($exists) {
            return null;
        }
        try {
            return DB::transaction(fn () => HrLeaveLedger::createForCompany($companyId, $row, $actorId));
        } catch (QueryException $e) {
            if (in_array($e->getCode(), ['23000', 23000], false)) {
                return null;
            }
            throw $e;
        }
    }

    /** Net days of "taken" and "reversal" rows of one leave per bucket (negative = still charged). */
    private function netTaken(int $companyId, int $applicationId): array
    {
        return HrLeaveLedger::forCompany($companyId)->where('leave_application_id', $applicationId)->whereIn('entry_type', ['taken', 'reversal'])
            ->selectRaw('bucket, sum(days) as total')->groupBy('bucket')->pluck('total', 'bucket')->map(fn ($v) => round((float) $v, 2))->all();
    }

    public function isPosted(int $companyId, int $applicationId): bool
    {
        return collect($this->netTaken($companyId, $applicationId))->contains(fn ($net) => $net < 0);
    }

    /**
     * Writes the "taken" rows of an approved leave: the kind's bucket, plus the annual bucket for the excess days.
     * Idempotent: does nothing while the leave is already charged. Undertime (hours) and zero-day leaves post nothing.
     * Returns the rows written.
     */
    public function postTaken(HrLeaveDetail $detail, LeaveApplication $application, ?int $actorId = null, bool $imported = false): array
    {
        $companyId = (int) $detail->created_by;
        $days = (float) $detail->days;
        if ($detail->kind === 'undertime' || $days <= 0 || $this->isPosted($companyId, $application->id)) {
            return [];
        }
        $excess = min((float) $detail->excess_annual_days, $days);
        $year = (int) Carbon::parse($application->start_date)->format('Y');
        $date = Carbon::parse($application->start_date)->toDateString();
        $source = $imported ? 'import' : 'approval';
        // A leave can be approved, cancelled and approved again through the old screen: find the first free source name.
        for ($n = 1; $n < 10; $n++) {
            $candidate = $n === 1 ? $source : $source . $n;
            if (!HrLeaveLedger::forCompany($companyId)->where('leave_application_id', $application->id)->where('entry_type', 'taken')->where('source', $candidate)->exists()) {
                $source = $candidate;
                break;
            }
        }
        $written = [];
        $own = round($days - $excess, 2);
        foreach ([[$detail->kind, $own], ['annual', $excess]] as [$bucket, $amount]) {
            if ($amount <= 0) {
                continue;
            }
            $row = $this->post($companyId, [
                'employee_id' => $detail->employee_id, 'bucket' => $bucket, 'year' => $year, 'entry_type' => 'taken', 'source' => $source,
                'days' => -$amount, 'effective_date' => $date, 'leave_application_id' => $application->id, 'is_imported' => $imported,
                'reason' => $bucket !== $detail->kind ? 'Days above the ' . $detail->kind . ' limit' : null,
            ], $actorId);
            if ($row) {
                $written[] = $row;
            }
        }

        return $written;
    }

    /** Cancels every outstanding charge of a leave with reversal rows. Idempotent (nothing left to reverse = no rows). */
    public function reverseTaken(HrLeaveDetail $detail, ?int $actorId = null, ?string $reason = null): array
    {
        $companyId = (int) $detail->created_by;
        $written = [];
        foreach ($this->netTaken($companyId, $detail->leave_application_id) as $bucket => $net) {
            if ($net >= 0) {
                continue;
            }
            $source = 'cancel';
            for ($n = 1; $n < 10; $n++) {
                $candidate = $n === 1 ? 'cancel' : 'cancel' . $n;
                if (!HrLeaveLedger::forCompany($companyId)->where('leave_application_id', $detail->leave_application_id)->where('entry_type', 'reversal')->where('bucket', $bucket)->where('source', $candidate)->exists()) {
                    $source = $candidate;
                    break;
                }
            }
            $application = $detail->application;
            $row = $this->post($companyId, [
                'employee_id' => $detail->employee_id, 'bucket' => $bucket, 'year' => (int) Carbon::parse($application->start_date)->format('Y'),
                'entry_type' => 'reversal', 'source' => $source, 'days' => -$net, 'effective_date' => now()->toDateString(),
                'leave_application_id' => $detail->leave_application_id, 'reason' => $reason,
            ], $actorId);
            if ($row) {
                $written[] = $row;
            }
        }

        return $written;
    }

    /**
     * Opening balance or manual adjustment (reason is mandatory). Opening is allowed once per employee, bucket and year.
     */
    public function credit(int $companyId, Employee $employee, string $bucket, int $year, string $entryType, float $days, string $reason, ?int $actorId): HrLeaveLedger
    {
        if (!in_array($entryType, ['opening', 'adjustment'], true)) {
            throw new \InvalidArgumentException('Only opening and adjustment rows can be entered by hand.');
        }
        if (!in_array($bucket, HrLeavePolicy::KINDS, true)) {
            throw ValidationException::withMessages(['bucket' => __('Unknown leave type.')]);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('A reason is required.')]);
        }
        if ($days == 0.0) {
            throw ValidationException::withMessages(['days' => __('The days cannot be zero.')]);
        }
        $row = $this->post($companyId, [
            'employee_id' => $employee->id, 'bucket' => $bucket, 'year' => $year, 'entry_type' => $entryType,
            'source' => $entryType === 'opening' ? 'opening' : 'manual', 'days' => round($days, 2),
            'effective_date' => now()->toDateString(), 'period_key' => $entryType === 'opening' ? 'open:' . $year : null, 'reason' => trim($reason),
        ], $actorId);
        if (!$row) {
            throw ValidationException::withMessages(['entry_type' => __('An opening balance already exists for this leave type and year. Use an adjustment.')]);
        }

        return $row;
    }

    /**
     * Credits accrued entitlement from policies (accrual monthly or yearly with a confirmed entitlement).
     * monthly: entitlement / 12 for the given month; yearly: the full entitlement once per year (month ignored).
     * Idempotent per employee + kind + period. Employees who joined after the period end, and cancelled, transferred or absconded staff, are skipped.
     *
     * @return array{created:int, skipped:int, employees:int}
     */
    public function runAccrual(int $companyId, int $year, ?int $month, ?int $actorId = null): array
    {
        $policies = $this->policies->all($companyId);
        $result = ['created' => 0, 'skipped' => 0, 'employees' => 0];
        $accruing = $policies->filter(fn ($p) => $p->accrual !== 'none' && $p->entitlement_days_per_year !== null && $p->kind !== 'undertime');
        if ($accruing->isEmpty()) {
            return $result;
        }
        $periodEnd = $month ? Carbon::create($year, $month, 1)->endOfMonth() : Carbon::create($year, 12, 31);
        $profiles = HrEmployeeProfile::forCompany($companyId)->get(['employee_id', 'grade_id', 'establishment_id', 'status'])->keyBy('employee_id');

        Employee::where('created_by', $companyId)->orderBy('id')->chunkById(200, function ($employees) use ($companyId, $year, $month, $actorId, $accruing, $profiles, $periodEnd, &$result) {
            foreach ($employees as $employee) {
                $profile = $profiles->get($employee->id);
                if ($profile && in_array($profile->status, ['cancelled', 'transferred', 'absconded'], true)) {
                    continue;
                }
                if ($employee->date_of_joining && Carbon::parse($employee->date_of_joining)->gt($periodEnd)) {
                    continue;
                }
                $touched = false;
                foreach ($accruing->pluck('kind')->unique() as $kind) {
                    $policy = LeavePolicyResolver::pick($accruing, $kind, $profile?->grade_id, $profile?->establishment_id);
                    if (!$policy || $policy->accrual === 'none') {
                        continue;
                    }
                    if ($policy->accrual === 'monthly') {
                        if (!$month) {
                            continue;
                        }
                        $key = sprintf('accrual:%d-%02d', $year, $month);
                        $amount = round((float) $policy->entitlement_days_per_year / 12, 2);
                    } else {
                        $key = 'accrual:' . $year;
                        $amount = round((float) $policy->entitlement_days_per_year, 2);
                    }
                    $row = $this->post($companyId, [
                        'employee_id' => $employee->id, 'bucket' => $kind, 'year' => $year, 'entry_type' => 'accrual', 'source' => 'accrual',
                        'days' => $amount, 'effective_date' => $periodEnd->toDateString(), 'period_key' => $key,
                    ], $actorId);
                    $row ? $result['created']++ : $result['skipped']++;
                    $touched = $touched || (bool) $row;
                }
                $touched && $result['employees']++;
            }
        });

        return $result;
    }

    /** Year opening: positive closing balance of the previous year becomes the opening of $toYear for the given buckets. */
    public function carryForward(int $companyId, int $toYear, array $buckets = ['annual'], ?int $actorId = null): array
    {
        $buckets = array_values(array_intersect($buckets, HrLeavePolicy::KINDS));
        $result = ['created' => 0, 'skipped' => 0];
        $rows = HrLeaveLedger::forCompany($companyId)->where('year', $toYear - 1)->whereIn('bucket', $buckets)
            ->selectRaw('employee_id, bucket, sum(days) as closing')->groupBy('employee_id', 'bucket')->having('closing', '>', 0)->get();
        foreach ($rows as $row) {
            $made = $this->post($companyId, [
                'employee_id' => $row->employee_id, 'bucket' => $row->bucket, 'year' => $toYear, 'entry_type' => 'opening', 'source' => 'opening',
                'days' => round((float) $row->closing, 2), 'effective_date' => Carbon::create($toYear, 1, 1)->toDateString(),
                'period_key' => 'open:' . $toYear, 'reason' => 'Carried forward from ' . ($toYear - 1),
            ], $actorId);
            $made ? $result['created']++ : $result['skipped']++;
        }

        return $result;
    }
}
