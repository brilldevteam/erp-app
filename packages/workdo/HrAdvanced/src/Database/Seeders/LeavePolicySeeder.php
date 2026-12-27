<?php

namespace Workdo\HrAdvanced\Database\Seeders;

use Illuminate\Database\Seeder;
use Workdo\HrAdvanced\Models\HrLeavePolicy;
use Workdo\Hrm\Models\LeaveType;

class LeavePolicySeeder extends Seeder
{
    /**
     * Neutral defaults taken only from what the leave forms state. Every entitlement, accrual and paid-days number is left
     * NULL/none: HR confirms them per company (the UI warns "policy values not confirmed").
     * kind => [Hrm leave type name, color, Hrm is_paid (payroll deducts when false), policy overrides]
     */
    public const DEFAULTS = [
        'annual' => ['Annual Leave', '#2563EB', true, ['is_paid' => 'yes', 'ticket_mode' => 'employee_choice']],
        'business' => ['Business Leave', '#0EA5E9', true, ['is_paid' => 'yes', 'ticket_mode' => 'employee_choice']],
        'emergency' => ['Emergency Leave', '#F59E0B', true, ['is_paid' => 'per_hr', 'max_days_per_request' => 10, 'max_requests_per_year' => 1, 'excess_from_annual' => true]],
        'unpaid' => ['Unpaid Leave', '#6B7280', false, ['is_paid' => 'no']],
        'local' => ['Local Leave', '#10B981', true, ['is_paid' => 'per_hr', 'half_day_allowed' => true]],
        'sick' => ['Sick Leave', '#EF4444', true, ['is_paid' => 'per_hr', 'requires_attachment' => true]],
        'undertime' => ['Undertime', '#8B5CF6', true, ['is_paid' => 'per_hr']],
        'maternity' => ['Maternity Leave', '#EC4899', true, ['is_paid' => 'per_hr', 'female_only' => true]],
        'hajj' => ['Hajj Leave', '#14B8A6', true, ['is_paid' => 'per_hr', 'once_in_service' => true]],
        'omrah' => ['Omrah Leave', '#84CC16', true, ['is_paid' => 'per_hr', 'requires_reason' => true]],
    ];

    public function run(): void
    {
        foreach (\App\Models\User::where('type', 'company')->pluck('id') as $companyId) {
            self::seedForCompany((int) $companyId);
        }
    }

    /**
     * Idempotent: makes sure the company has a Hrm leave type and a default (no grade, no establishment) policy for each of the 10 kinds.
     * An existing Hrm leave type with the same name is reused untouched. Never overwrites a policy HR has edited.
     */
    public static function seedForCompany(int $companyId): void
    {
        foreach (self::DEFAULTS as $kind => [$name, $color, $isPaid, $policy]) {
            $policyRow = HrLeavePolicy::forCompany($companyId)->where('kind', $kind)->whereNull('grade_id')->whereNull('establishment_id')->first();
            if ($policyRow && $policyRow->leave_type_id && LeaveType::where('id', $policyRow->leave_type_id)->where('created_by', $companyId)->exists()) {
                continue;
            }
            $type = LeaveType::where('created_by', $companyId)->where('name', $name)->first()
                ?? LeaveType::create(['name' => $name, 'description' => null, 'max_days_per_year' => null, 'is_paid' => $isPaid, 'color' => $color, 'creator_id' => $companyId, 'created_by' => $companyId]);

            if ($policyRow) {
                $policyRow->update(['leave_type_id' => $type->id]);
                continue;
            }
            HrLeavePolicy::createForCompany($companyId, $policy + ['kind' => $kind, 'leave_type_id' => $type->id]);
        }
    }
}
