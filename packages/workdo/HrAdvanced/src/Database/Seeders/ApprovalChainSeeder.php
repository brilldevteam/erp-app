<?php

namespace Workdo\HrAdvanced\Database\Seeders;

use Illuminate\Database\Seeder;
use Workdo\HrAdvanced\Models\HrApprovalChain;
use Workdo\HrAdvanced\Models\HrApprovalStep;
use Workdo\HrAdvanced\Models\HrSetting;

/**
 * Seeds the approval settings and the 10 chains as EDITABLE PLACEHOLDERS. HR has not confirmed the approvers, so every role
 * step has role_id NULL ("approver not set": the engine sends it to the company account until HR picks a role) and every
 * chain is flagged is_placeholder. Idempotent: an existing setting or chain (by code) is never touched, so HR edits survive.
 */
class ApprovalChainSeeder extends Seeder
{
    /** form_section => [name_en, name_ar, approver_type] */
    public const ROLES = [
        'hr_officer' => ['HR officer', 'مسؤول الموارد البشرية', 'role'],
        'superior' => ['Direct superior', 'المدير المباشر', 'direct_superior'],
        'dept_head' => ['Department head', 'رئيس القسم', 'department_head'],
        'accounts' => ['Payroll / Accounts', 'الرواتب / الحسابات', 'role'],
        'hr_supervisor' => ['HR supervisor', 'مشرف الموارد البشرية', 'role'],
        'hr_manager' => ['HR manager', 'مدير الموارد البشرية', 'role'],
        'gm' => ['General manager', 'المدير العام', 'role'],
        'it_vehicle' => ['IT & vehicle', 'تقنية المعلومات والمركبات', 'role'],
    ];

    private const GM_LEAVE = ['field' => 'days', 'operator' => '>', 'setting' => HrSetting::GM_LEAVE_DAYS];
    private const GM_LOAN = ['field' => 'amount', 'operator' => '>', 'setting' => HrSetting::GM_LOAN_AMOUNT];

    /**
     * code => [name_en, name_ar, description, steps]; a step is [section, kind] or [section, kind, condition];
     * steps in the same inner array run in parallel (same position).
     */
    public static function chains(): array
    {
        return [
            'joining' => ['Joining', 'الالتحاق بالعمل', 'HR officer records the joining date first.', [
                [['hr_officer', 'approve']], [['superior', 'approve']], [['dept_head', 'approve']], [['accounts', 'approve']],
                [['hr_supervisor', 'approve']], [['hr_manager', 'approve']], [['gm', 'approve']],
            ]],
            'leave' => ['Annual, emergency and unpaid leave', 'الإجازة السنوية والطارئة وبدون راتب', 'General manager only for leave over the company limit.', [
                [['superior', 'approve']], [['dept_head', 'approve']], [['hr_officer', 'approve']], [['hr_manager', 'approve']],
                [['gm', 'approve', self::GM_LEAVE]],
            ]],
            'handover' => ['Handover before leave', 'تسليم العمل قبل الإجازة', null, [
                [['dept_head', 'checklist'], ['it_vehicle', 'checklist'], ['accounts', 'checklist']], [['hr_supervisor', 'approve']],
            ]],
            'rejoin' => ['Re-joining after leave', 'العودة من الإجازة', 'Used by both re-joining forms.', [
                [['dept_head', 'checklist'], ['it_vehicle', 'checklist'], ['hr_officer', 'checklist']],
                [['hr_supervisor', 'approve']], [['hr_manager', 'approve']], [['gm', 'approve']],
            ]],
            'short_leave' => ['Local, sick and undertime leave', 'الإجازة المحلية والمرضية والاستئذان', null, [
                [['dept_head', 'approve']], [['hr_manager', 'approve']], [['gm', 'approve']],
            ]],
            'special_leave' => ['Maternity, Hajj and Umrah leave', 'إجازة الأمومة والحج والعمرة', null, [
                [['dept_head', 'approve']], [['hr_manager', 'approve']], [['gm', 'approve']],
            ]],
            'loan' => ['Loan request', 'طلب سلفة', 'General manager only for loans over the company limit.', [
                [['hr_officer', 'approve']], [['accounts', 'approve']], [['hr_manager', 'approve']],
                [['gm', 'approve', self::GM_LOAN]],
            ]],
            'contract_cancellation' => ['Contract cancellation', 'إلغاء العقد', null, [
                [['dept_head', 'approve']], [['hr_supervisor', 'approve']], [['hr_manager', 'approve']], [['gm', 'approve']],
            ]],
            'exit_clearance' => ['Exit clearance', 'إخلاء الطرف', 'Handover 2: all departments clear the employee in parallel.', [
                [['dept_head', 'checklist'], ['it_vehicle', 'checklist'], ['hr_officer', 'checklist'], ['accounts', 'checklist']],
            ]],
            // Release 4: the final settlement of an exit (subject type `settlement`). Placeholder approvers, like every role step.
            'final_settlement' => ['Final settlement', 'المخالصة النهائية', 'HR manager, then accounts, then the general manager (placeholders until HR sets the approvers).', [
                [['hr_manager', 'approve']], [['accounts', 'approve']], [['gm', 'approve']],
            ]],
        ];
    }

    public function run(): void
    {
        foreach (\App\Models\User::where('type', 'company')->pluck('id') as $companyId) {
            self::seedForCompany((int) $companyId);
        }
    }

    public static function seedForCompany(int $companyId): void
    {
        foreach (HrSetting::DEFAULTS as $key => $default) {
            if (!HrSetting::forCompany($companyId)->where('key', $key)->exists()) {
                HrSetting::put($companyId, $key, $default, false);
            }
        }

        foreach (self::chains() as $code => [$nameEn, $nameAr, $description, $positions]) {
            if (HrApprovalChain::forCompany($companyId)->where('code', $code)->exists()) {
                continue;
            }
            // One transaction per chain: a half-built chain is never left behind (the next run would skip it).
            try {
                \Illuminate\Support\Facades\DB::transaction(fn () => self::createChain($companyId, $code, $nameEn, $nameAr, $description, $positions));
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                continue; // seeded at the same moment by another run (migration vs. module enable)
            }
        }
    }

    /** Adds ONE default chain to a company when it is missing (deploy migrations: never brings back other chains a company removed). */
    public static function seedChainForCompany(int $companyId, string $code): void
    {
        $chains = self::chains();
        if (!isset($chains[$code]) || HrApprovalChain::forCompany($companyId)->where('code', $code)->exists()) {
            return;
        }
        [$nameEn, $nameAr, $description, $positions] = $chains[$code];
        try {
            \Illuminate\Support\Facades\DB::transaction(fn () => self::createChain($companyId, $code, $nameEn, $nameAr, $description, $positions));
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // created at the same moment by another run
        }
    }

    private static function createChain(int $companyId, string $code, string $nameEn, string $nameAr, ?string $description, array $positions): void
    {
        $chain = HrApprovalChain::createForCompany($companyId, [
            'code' => $code, 'name_en' => $nameEn, 'name_ar' => $nameAr, 'description' => $description, 'is_active' => true, 'is_placeholder' => true,
        ]);
        foreach ($positions as $index => $group) {
            foreach ($group as $def) {
                [$section, $kind] = $def;
                [$stepEn, $stepAr, $type] = self::ROLES[$section];
                HrApprovalStep::createForCompany($companyId, [
                    'chain_id' => $chain->id, 'position' => $index + 1, 'name_en' => $stepEn, 'name_ar' => $stepAr, 'kind' => $kind,
                    'form_section' => $section, 'approver_type' => $type, 'role_id' => null, 'user_id' => null,
                    'condition' => $def[2] ?? null, 'escalation_user_id' => null, 'is_placeholder' => $type === 'role',
                ]);
            }
        }
    }
}
