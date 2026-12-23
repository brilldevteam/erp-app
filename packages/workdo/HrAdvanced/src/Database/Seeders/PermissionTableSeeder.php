<?php

namespace Workdo\HrAdvanced\Database\Seeders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionTableSeeder extends Seeder
{
    /** Release 2 (Leave) permissions. Also used by migration 2026_12_23_000008 so existing companies get them on deploy. */
    public static function leavePermissions(): array
    {
        return [
            ['name' => 'view-hra-leave', 'module' => 'hra-leave', 'label' => 'View Leave Requests'],
            ['name' => 'create-hra-leave', 'module' => 'hra-leave', 'label' => 'Create Leave Requests'],
            ['name' => 'edit-hra-leave', 'module' => 'hra-leave', 'label' => 'Edit Leave HR Section'],
            ['name' => 'manage-hra-leave', 'module' => 'hra-leave', 'label' => 'Manage Leave (cancel, confirm checklists)'],
            ['name' => 'approve-hra-leave', 'module' => 'hra-leave', 'label' => 'Approve or Reject Leave'],
            ['name' => 'override-hra-leave-expiry', 'module' => 'hra-leave', 'label' => 'Override Document Expiry Block on Leave'],
            ['name' => 'record-hra-rejoin', 'module' => 'hra-leave', 'label' => 'Record Re-joining'],
            ['name' => 'view-hra-leave-calendar', 'module' => 'hra-leave', 'label' => 'View Leave Calendar'],
            ['name' => 'manage-hra-leave-policies', 'module' => 'hra-leave-policies', 'label' => 'Manage Leave Policies'],
            ['name' => 'view-hra-leave-ledger', 'module' => 'hra-leave-ledger', 'label' => 'View Leave Balances'],
            ['name' => 'adjust-hra-leave-ledger', 'module' => 'hra-leave-ledger', 'label' => 'Adjust Leave Balances'],
        ];
    }

    /** Release 3 (Approvals and forms) permissions. Also used by migration 2026_12_24_000099 so existing companies get them on deploy. */
    public static function approvalFormPermissions(): array
    {
        return [
            ['name' => 'manage-hra-approval-chains', 'module' => 'hra-approvals', 'label' => 'Manage Approval Chains and Settings'],
            ['name' => 'view-hra-approvals-all', 'module' => 'hra-approvals', 'label' => 'View All Approval Requests'],
            ['name' => 'manage-hra-delegations', 'module' => 'hra-approvals', 'label' => 'Manage Delegations of Other Users'],
            ['name' => 'view-hra-forms', 'module' => 'hra-forms', 'label' => 'View HR Forms'],
            ['name' => 'create-hra-forms', 'module' => 'hra-forms', 'label' => 'Create HR Forms for Any Employee'],
            ['name' => 'request-own-hra-forms', 'module' => 'hra-forms', 'label' => 'Raise Own HR Forms'],
            ['name' => 'manage-hra-forms', 'module' => 'hra-forms', 'label' => 'Manage HR Forms (cancel, attach scans)'],
            ['name' => 'download-hra-forms', 'module' => 'hra-forms', 'label' => 'Download HR Forms (PDF, bulk)'],
            ['name' => 'manage-hra-form-templates', 'module' => 'hra-form-templates', 'label' => 'Edit Form Templates and Publish Revisions'],
        ];
    }

    /** Release 4 (Loans) permissions. Also used by migration 2026_12_26_000009 so existing companies get them on deploy. */
    public static function loanPermissions(): array
    {
        return [
            ['name' => 'view-hra-loans', 'module' => 'hra-loans', 'label' => 'View Loans'],
            ['name' => 'manage-hra-loans', 'module' => 'hra-loans', 'label' => 'Manage Loans (skip, reschedule, early settlement)'],
            ['name' => 'approve-hra-loan-adjustments', 'module' => 'hra-loans', 'label' => 'Approve Loan Write-offs and Adjustments'],
            ['name' => 'override-hra-loan-limits', 'module' => 'hra-loans', 'label' => 'Override Loan Limits at Approval'],
            ['name' => 'export-hra-loans', 'module' => 'hra-loans', 'label' => 'Export Loans'],
            ['name' => 'manage-hra-money-settings', 'module' => 'hra-money-settings', 'label' => 'Manage Loan, End-of-Service and Settlement Settings'],
        ];
    }

    /** Release 4 (exit and final settlement) permissions. Also used by migration 2026_12_27_000099 so existing companies get them on deploy. */
    public static function exitSettlementPermissions(): array
    {
        return [
            ['name' => 'view-hra-exit', 'module' => 'hra-exit', 'label' => 'View Exit Cases'],
            ['name' => 'manage-hra-exit', 'module' => 'hra-exit', 'label' => 'Manage Exit Cases (open, clearance, absconded, close)'],
            ['name' => 'view-hra-settlements', 'module' => 'hra-settlements', 'label' => 'View Final Settlements'],
            ['name' => 'manage-hra-settlements', 'module' => 'hra-settlements', 'label' => 'Manage Final Settlements (calculate, lines, submit)'],
            ['name' => 'approve-hra-settlements', 'module' => 'hra-settlements', 'label' => 'Approve or Reject Final Settlements'],
            ['name' => 'override-hra-settlement-eos', 'module' => 'hra-settlements', 'label' => 'Override the End-of-Service Amount'],
            ['name' => 'override-hra-exit-close', 'module' => 'hra-exit', 'label' => 'Override Exit Prerequisites (early close or submit)'],
            ['name' => 'download-hra-original-scans', 'module' => 'hra-documents', 'label' => 'Download Original Scans (not watermarked)'],
        ];
    }

    /** Release 4 (HR control center reports) permissions. Also used by migration 2026_12_28_000099 so existing companies get them on deploy. */
    public static function reportPermissions(): array
    {
        return [
            ['name' => 'view-hra-reports', 'module' => 'hra-reports', 'label' => 'View HR Reports'],
            ['name' => 'export-hra-reports', 'module' => 'hra-reports', 'label' => 'Export HR Reports (Excel, CSV, PDF)'],
        ];
    }

    public function run()
    {
        Model::unguard();
        Artisan::call('cache:clear');

        $permission = [
            ['name' => 'manage-hr-advanced', 'module' => 'hr-advanced', 'label' => 'Manage HR Advanced'],
        ];

        $crud = [
            'hra-establishments' => 'Establishments',
            'hra-masters' => 'HR Masters',
            'hra-profiles' => 'Employee Profiles',
            'hra-documents' => 'Employee Documents',
        ];
        foreach ($crud as $module => $label) {
            $permission[] = ['name' => "manage-{$module}", 'module' => $module, 'label' => "Manage {$label}"];
            $permission[] = ['name' => "view-{$module}", 'module' => $module, 'label' => "View {$label}"];
            $permission[] = ['name' => "create-{$module}", 'module' => $module, 'label' => "Create {$label}"];
            $permission[] = ['name' => "edit-{$module}", 'module' => $module, 'label' => "Edit {$label}"];
            $permission[] = ['name' => "delete-{$module}", 'module' => $module, 'label' => "Delete {$label}"];
        }

        $permission = array_merge($permission, [
            ['name' => 'manage-hra-passport-custody', 'module' => 'hra-passport-custody', 'label' => 'Manage Passport Custody'],
            ['name' => 'view-hra-sensitive-data', 'module' => 'hra-security', 'label' => 'View Sensitive HR Data'],
            ['name' => 'export-hra-employees', 'module' => 'hra-security', 'label' => 'Export HR Employees'],
            ['name' => 'import-hra-data', 'module' => 'hra-security', 'label' => 'Import HR Data'],
            ['name' => 'view-hra-audit-log', 'module' => 'hra-security', 'label' => 'View HR Audit Log'],
            ['name' => 'manage-hra-document-types', 'module' => 'hra-document-types', 'label' => 'Manage Document Types'],
        ]);
        $permission = array_merge($permission, self::leavePermissions());
        $permission = array_merge($permission, self::approvalFormPermissions());
        $permission = array_merge($permission, self::exitSettlementPermissions());
        $permission = array_merge($permission, self::loanPermissions());
        $permission = array_merge($permission, self::reportPermissions());

        $company_role = Role::where('name', 'company')->first();

        foreach ($permission as $perm) {
            $permission_obj = Permission::firstOrCreate(
                ['name' => $perm['name'], 'guard_name' => 'web'],
                [
                    'module' => $perm['module'],
                    'label' => $perm['label'],
                    'add_on' => 'HrAdvanced',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            if ($company_role && !$company_role->hasPermissionTo($permission_obj)) {
                $company_role->givePermissionTo($permission_obj);
            }
        }
    }
}
