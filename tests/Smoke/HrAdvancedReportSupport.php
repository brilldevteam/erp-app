<?php

namespace Tests\Smoke;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrEstablishment;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrExitTask;
use Workdo\HrAdvanced\Models\HrMaster;
use Workdo\HrAdvanced\Models\HrPassportMovement;
use Workdo\HrAdvanced\Models\HrUserEstablishment;

require_once __DIR__ . '/HrAdvancedLoanSupport.php';

/**
 * Small seeded data set shared by the report and work alert tests (company A; company B only has one foreign employee).
 *   estA: e1 (working, qid expiring in 10 days, passport, 5000 + 500 transport, loan 900), e2 (on leave now, back in 5 days), e5 (cancelled, closed exit case)
 *   estB: e3 (working, qid expired, loan 600, overdue leave), e4 (absconded, exit case in clearance with an overdue task)
 */
trait HrAdvancedReportSupport
{
    use HrAdvancedLoanSupport;

    private HrEstablishment $estA;
    private HrEstablishment $estB;
    private Employee $e1;
    private Employee $e2;
    private Employee $e3;
    private Employee $e4;
    private Employee $e5;
    private HrMaster $natQ;
    private HrMaster $natI;
    private int $deptOps;
    private int $deptFin;
    private HrExitTask $overdueTask;
    private HrExitCase $caseB;

    private function props(string $url): array
    {
        $response = $this->inertia($url);
        $response->assertOk();

        return $response->json('props');
    }

    private function dept(string $name): int
    {
        return (int) DB::table('departments')->insertGetId(['department_name' => $name, 'created_by' => $this->company->id, 'creator_id' => $this->company->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function document(Employee $e, string $code, ?string $expiry, array $extra = []): HrDocument
    {
        $type = HrDocumentType::forCompany($e->created_by)->where('code', $code)->firstOrFail();

        return HrDocument::createForCompany((int) $e->created_by, $extra + ['employee_id' => $e->id, 'document_type_id' => $type->id, 'number' => strtoupper($code) . '-' . $e->id, 'expiry_date' => $expiry, 'version' => 1, 'is_current' => true]);
    }

    private function leave(Employee $e, string $kind, string $start, string $end, float $days, string $state = 'approved', array $detail = []): int
    {
        $cid = $this->company->id;
        $appId = DB::table('leave_applications')->insertGetId([
            'employee_id' => $e->user_id, 'start_date' => $start, 'end_date' => $end, 'total_days' => (int) $days, 'reason' => 'test', 'status' => 'approved',
            'creator_id' => $cid, 'created_by' => $cid, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('hra_leave_details')->insert($detail + [
            'leave_application_id' => $appId, 'employee_id' => $e->id, 'kind' => $kind, 'state' => $state, 'days' => $days,
            'creator_id' => $cid, 'created_by' => $cid, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $appId;
    }

    private function exitCase(Employee $e, string $status, array $attrs = []): HrExitCase
    {
        return HrExitCase::createForCompany($this->company->id, $attrs + [
            'employee_id' => $e->id, 'exit_type' => 'resignation', 'request_date' => now()->subDays(20)->toDateString(), 'last_working_day' => now()->subDays(2)->toDateString(), 'status' => $status,
        ]);
    }

    private function seedReportData(): void
    {
        $cid = $this->company->id;
        $this->estA = HrEstablishment::createForCompany($cid, ['name_en' => 'Alpha Trading', 'name_ar' => 'ألفا']);
        $this->estB = HrEstablishment::createForCompany($cid, ['name_en' => 'Beta Services', 'name_ar' => 'بيتا']);
        $this->natQ = HrMaster::createForCompany($cid, ['type' => 'nationality', 'name_en' => 'Nation Q', 'code' => 'NQ']);
        $this->natI = HrMaster::createForCompany($cid, ['type' => 'nationality', 'name_en' => 'Nation I', 'code' => 'NI']);
        $grade = HrMaster::createForCompany($cid, ['type' => 'grade', 'name_en' => 'Grade 1', 'code' => 'G1']);
        $this->deptOps = $this->dept('Operations');
        $this->deptFin = $this->dept('Finance');
        $today = now()->toDateString();

        $this->e1 = $this->emp($this->company, ['department_id' => $this->deptOps, 'date_of_joining' => $today, 'qid_number' => '28000000001', 'basic_salary' => 5000],
            ['establishment_id' => $this->estA->id, 'nationality_id' => $this->natQ->id, 'grade_id' => $grade->id, 'transport_allowance' => 500]);
        $this->e2 = $this->emp($this->company, ['department_id' => $this->deptFin, 'date_of_joining' => '2020-01-01', 'basic_salary' => 4000, 'gender' => 'Female'],
            ['establishment_id' => $this->estA->id, 'nationality_id' => $this->natI->id, 'status' => 'on_leave']);
        $this->e3 = $this->emp($this->company, ['department_id' => $this->deptOps, 'date_of_joining' => '2021-01-01', 'basic_salary' => 3000],
            ['establishment_id' => $this->estB->id, 'nationality_id' => $this->natI->id]);
        $this->e4 = $this->emp($this->company, ['department_id' => $this->deptFin, 'date_of_joining' => '2019-01-01', 'basic_salary' => 2000],
            ['establishment_id' => $this->estB->id, 'status' => 'absconded']);
        $this->e5 = $this->emp($this->company, ['department_id' => $this->deptOps, 'date_of_joining' => '2018-01-01', 'basic_salary' => 1000],
            ['establishment_id' => $this->estA->id, 'status' => 'cancelled']);

        // Documents: e1 qid expires in 10 days and has a renewed passport; e3 qid expired.
        $this->document($this->e1, 'qid', now()->addDays(10)->toDateString());
        $old = $this->document($this->e1, 'passport', now()->subDays(100)->toDateString(), ['is_current' => false]);
        $this->document($this->e1, 'passport', now()->addDays(300)->toDateString(), ['version' => 2, 'supersedes_id' => $old->id]);
        $this->document($this->e3, 'qid', now()->subDays(5)->toDateString());

        // Leave: e2 is away (back in 5 days, abroad); e3 should have been back 3 days ago; e1 had 2 sick days.
        $this->leave($this->e2, 'annual', now()->subDay()->toDateString(), now()->addDays(5)->toDateString(), 7, 'approved', ['destination_country' => 'Elsewhere']);
        $this->leave($this->e3, 'annual', now()->subDays(10)->toDateString(), now()->subDays(3)->toDateString(), 8);
        $this->leave($this->e1, 'sick', now()->subDays(10)->toDateString(), now()->subDays(9)->toDateString(), 2, 'ended', ['delay_days' => 1.5]);

        // Exits: e4 in clearance with an overdue task (estB); e5 closed this month (estA).
        $this->caseB = $this->exitCase($this->e4, 'clearance', ['exit_type' => 'absconded', 'clearance_opens_on' => now()->subDays(8)->toDateString()]);
        $this->overdueTask = HrExitTask::createForCompany($cid, ['exit_case_id' => $this->caseB->id, 'kind' => 'clearance_section', 'task_key' => 'it', 'title' => 'IT clearance',
            'due_date' => now()->subDay()->toDateString(), 'status' => 'open']);
        $this->exitCase($this->e5, 'closed', ['clearance_opens_on' => now()->subDays(12)->toDateString(), 'closed_at' => now()->subDays(2), 'final_status' => 'cancelled']);

        // Passports: e1 with HR, e3 with the employee.
        HrPassportMovement::createForCompany($cid, ['employee_id' => $this->e1->id, 'action' => 'in', 'holder' => 'hr_safe', 'moved_at' => now()->subDays(30)]);
        HrPassportMovement::createForCompany($cid, ['employee_id' => $this->e3->id, 'action' => 'out', 'holder' => 'employee', 'moved_at' => now()->subDays(30)]);
    }

    /** A submitted joining form: one pending approval for this employee. */
    private function pendingApproval(Employee $e): void
    {
        $template = \Workdo\HrAdvanced\Models\HrFormTemplate::forCompany($this->company->id)->where('code', 'joining')->firstOrFail();
        $form = $this->forms()->create($this->company->id, $this->company, $template, $e, ['declaration' => true]);
        $this->submitForm($form);
    }

    /** A staff member limited to one establishment. */
    private function restrictedTo(HrEstablishment $est, array $permissions): \App\Models\User
    {
        $user = $this->staff($this->company, $permissions);
        HrUserEstablishment::createForCompany($this->company->id, ['user_id' => $user->id, 'establishment_id' => $est->id]);

        return $user;
    }

    private function everyDashboardPermission(): array
    {
        return ['manage-hr-advanced', 'view-hra-profiles', 'view-hra-documents', 'view-hra-leave', 'view-hra-approvals-all', 'view-hra-exit', 'view-hra-loans',
            'manage-hra-passport-custody', 'view-hra-reports', 'export-hra-reports'];
    }
}
