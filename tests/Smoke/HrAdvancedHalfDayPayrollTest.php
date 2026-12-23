<?php

namespace Tests\Smoke;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Hrm\Models\LeaveApplication;
use Workdo\Hrm\Services\PayrollCalculationService;

require_once __DIR__ . '/HrAdvancedExitTestHelpers.php';

/** Hrm payroll uses the exact leave days kept by HR Advanced (1.5), not the rounded integer Hrm stores (2). Scratch database only. */
class HrAdvancedHalfDayPayrollTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedExitTestHelpers;

    private function unpaidLeave(int $storedDays, ?float $exactDays): LeaveApplication
    {
        $cid = $this->company->id;
        $e = $this->emp();
        $typeId = DB::table('leave_types')->insertGetId(['name' => 'Unpaid T' . uniqid(), 'max_days_per_year' => 30, 'is_paid' => 0, 'creator_id' => $cid, 'created_by' => $cid, 'created_at' => now(), 'updated_at' => now()]);
        $appId = DB::table('leave_applications')->insertGetId([
            'employee_id' => $e->user_id, 'leave_type_id' => $typeId, 'start_date' => '2031-03-03', 'end_date' => '2031-03-05', 'total_days' => $storedDays,
            'reason' => 't', 'status' => 'approved', 'creator_id' => $cid, 'created_by' => $cid, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($exactDays !== null) {
            DB::table('hra_leave_details')->insert(['leave_application_id' => $appId, 'employee_id' => $e->id, 'kind' => 'unpaid', 'state' => 'approved', 'days' => $exactDays,
                'creator_id' => $cid, 'created_by' => $cid, 'created_at' => now(), 'updated_at' => now()]);
        }

        return LeaveApplication::with('leave_type')->findOrFail($appId);
    }

    private function calc(LeaveApplication $leave): array
    {
        $days = [];
        for ($d = Carbon::parse('2031-03-01'); $d <= Carbon::parse('2031-03-31'); $d->addDay()) {
            $days[] = $d->format('Y-m-d');
        }

        return app(PayrollCalculationService::class)->calculateLeave($leave->employee ?? new \stdClass(), Carbon::parse('2031-03-01'), Carbon::parse('2031-03-31'), $days, collect([$leave]), null, 100.0);
    }

    public function test_payroll_uses_the_exact_days_when_hr_advanced_has_them(): void
    {
        $r = $this->calc($this->unpaidLeave(2, 1.5));
        $this->assertEquals(1.5, $r['unpaid_leave_days']);
    }

    public function test_payroll_keeps_the_hrm_days_when_hr_advanced_has_no_row_for_the_leave(): void
    {
        $r = $this->calc($this->unpaidLeave(2, null));
        $this->assertEquals(2.0, $r['unpaid_leave_days']);
    }
}
