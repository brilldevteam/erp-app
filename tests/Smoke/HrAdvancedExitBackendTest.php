<?php

namespace Tests\Smoke;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\Resignation;
use Workdo\Hrm\Models\Termination;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrExitEvent;
use Workdo\HrAdvanced\Models\HrExitTask;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrPassportMovement;
use Workdo\HrAdvanced\Models\HrSettlement;
use Workdo\HrAdvanced\Services\EmployeeDeletionGuard;
use Workdo\HrAdvanced\Services\Exit\AbscondedService;
use Workdo\HrAdvanced\Services\Exit\EmploymentWindow;
use Workdo\HrAdvanced\Services\Import\ExitImportService;

require_once __DIR__ . '/HrAdvancedExitTestHelpers.php';

/**
 * HR Advanced Release 4: exit cases (create, forms, clearance command and tasks, absconded, employment window, close, import, screens).
 * Scratch database only; every change is rolled back.
 */
class HrAdvancedExitBackendTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedExitTestHelpers;

    // ----------------------------------------------------------- create / prefill

    public function test_a_case_is_created_with_its_cancellation_form_and_only_one_may_be_open(): void
    {
        $e = $this->emp();
        $case = $this->newCase($e);

        $this->assertSame('draft', $case->status);
        $this->assertSame('resignation', $case->exit_type);
        $form = HrFormRequest::forCompany($this->company->id)->findOrFail($case->cancellation_form_request_id);
        $this->assertSame('draft', $form->status);
        $this->assertSame('resignation', $form->data['request']['cancellation_type']);
        $this->assertSame($case->last_working_day->toDateString(), $form->data['request']['last_working_day']);
        $this->assertTrue(HrExitTask::forCompany($this->company->id)->where('exit_case_id', $case->id)->where('kind', 'handover_note')->where('status', 'open')->exists());
        $this->assertTrue(HrExitEvent::forCompany($this->company->id)->where('exit_case_id', $case->id)->where('action', 'created')->exists());

        $this->assertField('employee_id', fn () => $this->newCase($e));
        $this->assertField('exit_type', fn () => $this->exits()->create($this->company->id, $this->company, $this->emp(), ['exit_type' => 'nonsense', 'last_working_day' => '2031-01-01']));
        // The database guard holds even if the code check were skipped.
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        HrExitCase::createForCompany($this->company->id, ['employee_id' => $e->id, 'exit_type' => 'death', 'request_date' => '2031-01-01', 'last_working_day' => '2031-01-01', 'status' => 'draft']);
    }

    public function test_an_employee_of_another_company_is_refused(): void
    {
        $foreign = $this->emp($this->other);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->newCase($foreign);
    }

    public function test_a_case_can_be_prefilled_from_an_hrm_resignation_or_termination(): void
    {
        $e = $this->emp();
        $res = Resignation::create(['employee_id' => $e->user_id, 'last_working_date' => '2031-03-01', 'reason' => 'Family reasons', 'status' => 'accepted', 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        $case = $this->exits()->createFromHrm($this->company->id, $this->company, 'resignation', $res->id);
        $this->assertSame('resignation', $case->exit_type);
        $this->assertSame('2031-03-01', $case->last_working_day->toDateString());
        $this->assertSame('Family reasons', $case->reason);
        $this->assertSame($res->id, (int) $case->resignation_id);

        // The same record cannot start a second case (after cancelling the first the record is free again).
        $this->exits()->cancel($this->company->id, $this->company, $case, 'Changed mind');
        $again = $this->exits()->createFromHrm($this->company->id, $this->company, 'resignation', $res->id);
        $this->assertSame('draft', $again->status);
        $this->assertField('resignation_id', fn () => $this->exits()->create($this->company->id, $this->company, $this->emp(), ['resignation_id' => $res->id]));

        $e2 = $this->emp();
        $term = Termination::create(['employee_id' => $e2->user_id, 'notice_date' => '2031-04-01', 'termination_date' => '2031-04-30', 'reason' => 'Misconduct', 'termination_type_id' => null, 'status' => 'approved', 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        $case2 = $this->exits()->createFromHrm($this->company->id, $this->company, 'termination', $term->id, ['residence_outcome' => 'cancel_and_leave']);
        $this->assertSame('termination', $case2->exit_type);
        $this->assertSame('2031-04-30', $case2->last_working_day->toDateString());
        $this->assertSame('2031-04-01', $case2->request_date->toDateString());

        // Another company's record is a 404, not a case.
        $foreignEmp = $this->emp($this->other);
        $foreign = Resignation::create(['employee_id' => $foreignEmp->user_id, 'last_working_date' => '2031-05-01', 'reason' => 'x', 'status' => 'pending', 'creator_id' => $this->other->id, 'created_by' => $this->other->id]);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->exits()->createFromHrm($this->company->id, $this->company, 'resignation', $foreign->id);
    }

    // ----------------------------------------------------------- cancellation form chain

    public function test_cancellation_form_approval_moves_the_case_to_clearance(): void
    {
        $e = $this->emp();
        $case = $this->newCase($e, 30);
        $case = $this->exits()->submitCancellation($this->company->id, $this->company, $case, $this->sig());
        $this->assertSame('in_approval', $case->status);
        $form = HrFormRequest::forCompany($this->company->id)->findOrFail($case->cancellation_form_request_id);
        $this->assertContains($form->status, ['submitted', 'in_approval']);

        $signed = $this->approveForm($form);
        $this->assertSame(['dept_head', 'hr_supervisor', 'hr_manager', 'gm'], $signed);
        $case = $case->fresh();
        $this->assertSame('clearance', $case->status);
        $this->assertSame('under_cancellation', HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $e->id)->value('status'));
        $this->assertSame(now()->addDays(30 - 7)->toDateString(), $case->clearance_opens_on->toDateString());
        $this->assertField('status', fn () => $this->exits()->submitCancellation($this->company->id, $this->company, $case, $this->sig()));
    }

    public function test_a_rejected_cancellation_form_sends_the_case_back_to_draft(): void
    {
        $case = $this->newCase($this->emp());
        $case = $this->exits()->submitCancellation($this->company->id, $this->company, $case, $this->sig());
        $form = HrFormRequest::forCompany($this->company->id)->findOrFail($case->cancellation_form_request_id);
        $approval = \Workdo\HrAdvanced\Models\HrApprovalRequest::forCompany($this->company->id)->findOrFail($form->approval_request_id);
        $step = app(\Workdo\HrAdvanced\Services\Approval\ApprovalEngine::class)->actionableStepsFor($this->company, $approval)->first();
        $this->forms()->act($this->company->id, $this->company, $form, $step->id, 'reject', ['comment' => 'Not accepted']);
        $this->assertSame('draft', $case->fresh()->status);
    }

    // ----------------------------------------------------------- clearance command and tasks

    public function test_the_command_opens_the_clearance_seven_days_before_the_last_working_day(): void
    {
        $e = $this->emp();
        $soon = $this->approvedCase($e, 7);
        $far = $this->approvedCase($this->emp(), 30);

        $this->artisan('hra:exit-clearance', ['--company' => $this->company->id])->assertExitCode(0);
        $soon = $soon->fresh();
        $this->assertNotNull($soon->clearance_form_request_id);
        $this->assertNull($far->fresh()->clearance_form_request_id);
        $form = HrFormRequest::forCompany($this->company->id)->findOrFail($soon->clearance_form_request_id);
        $this->assertSame('draft', $form->status);
        $this->assertSame('resignation', $form->data['request']['employment_status']);

        $tasks = HrExitTask::forCompany($this->company->id)->where('exit_case_id', $soon->id)->where('kind', 'clearance_section')->orderBy('id')->get();
        $this->assertSame(['dept_head', 'it_vehicle', 'hr_officer', 'accounts'], $tasks->pluck('section')->all());
        foreach ($tasks as $task) {
            $this->assertSame('open', $task->status);
            $this->assertSame(now()->addDays(3)->toDateString(), $task->due_date->toDateString());
        }

        // A second run changes nothing; the far case opens when HR opens it by hand.
        $this->artisan('hra:exit-clearance', ['--company' => $this->company->id])->assertExitCode(0);
        $this->assertSame(1, HrFormRequest::forCompany($this->company->id)->where('template_id', $this->template('exit_clearance')->id)->where('employee_id', $e->id)->count());
        $this->assertField('form', fn () => $this->exits()->openClearance($this->company->id, $this->company, $soon, $this->sig()) && $this->exits()->openClearance($this->company->id, $this->company, $soon, $this->sig()));
        $far = $this->exits()->openClearance($this->company->id, $this->company, $far);
        $this->assertNotNull($far->clearance_form_request_id);
    }

    public function test_the_sla_days_and_open_days_are_company_settings(): void
    {
        \Workdo\HrAdvanced\Services\Money\MoneySettings::save($this->company->id, ['clearance_open_days_before' => 14, 'clearance_sla_days' => 5]);
        $case = $this->approvedCase($this->emp(), 12);
        $this->artisan('hra:exit-clearance', ['--company' => $this->company->id])->assertExitCode(0);
        $case = $case->fresh();
        $this->assertNotNull($case->clearance_form_request_id);
        $task = HrExitTask::forCompany($this->company->id)->where('exit_case_id', $case->id)->where('section', 'dept_head')->first();
        $this->assertSame(now()->addDays(5)->toDateString(), $task->due_date->toDateString());
    }

    public function test_each_signed_section_completes_its_task_and_the_last_one_moves_the_case_to_settlement(): void
    {
        $e = $this->emp();
        $case = $this->approvedCase($e, 5);
        $case = $this->exits()->openClearance($this->company->id, $this->company, $case, $this->sig());
        $form = HrFormRequest::forCompany($this->company->id)->findOrFail($case->clearance_form_request_id);
        $this->assertContains($form->status, ['submitted', 'in_approval']);

        $done = [];
        $this->approveForm($form, [], function (string $section) use ($case, &$done) {
            $done[] = $section;
            $task = HrExitTask::forCompany($this->company->id)->where('exit_case_id', $case->id)->where('section', $section)->first();
            $this->assertSame('done', $task->status, 'task of ' . $section . ' must be done once its section is signed');
            $this->assertSame(count($done), HrExitTask::forCompany($this->company->id)->where('exit_case_id', $case->id)->where('kind', 'clearance_section')->where('status', 'done')->count());
        });
        $this->assertCount(4, $done);
        $case = $case->fresh();
        $this->assertSame('settlement', $case->status);
        // The settlement draft is calculated on its own.
        $settlement = HrSettlement::forCompany($this->company->id)->where('exit_case_id', $case->id)->first();
        $this->assertNotNull($settlement);
        $this->assertSame('calculated', $settlement->status);
        $this->assertSame([], app(\Workdo\HrAdvanced\Services\Exit\ExitCaseService::class)->overdueTasks($this->company->id)->where('exit_case_id', $case->id)->all());
    }

    public function test_overdue_tasks_are_listed_for_alerts(): void
    {
        $case = $this->approvedCase($this->emp(), 5);
        $this->exits()->openClearance($this->company->id, $this->company, $case);
        $this->assertCount(0, $this->exits()->overdueTasks($this->company->id));
        HrExitTask::forCompany($this->company->id)->where('exit_case_id', $case->id)->where('section', 'accounts')->update(['due_date' => now()->subDay()->toDateString()]);
        HrExitTask::forCompany($this->company->id)->where('exit_case_id', $case->id)->where('section', 'dept_head')->update(['due_date' => now()->subDays(2)->toDateString(), 'status' => 'done']);
        $overdue = $this->exits()->overdueTasks($this->company->id);
        $this->assertSame(['accounts'], $overdue->pluck('section')->all());
        $this->assertSame($case->id, (int) $overdue->first()->exitCase->id);
        $this->assertCount(0, $this->exits()->overdueTasks($this->other->id));
    }

    public function test_the_handover_note_is_confirmed_with_a_note_and_an_optional_scan(): void
    {
        $case = $this->newCase($this->emp());
        $this->assertField('note', fn () => $this->exits()->confirmHandoverNote($this->company->id, $this->company, $case, '  '));
        $this->assertField('file', fn () => $this->exits()->confirmHandoverNote($this->company->id, $this->company, $case, 'Signed', UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')));
        $this->assertField('file', fn () => $this->exits()->confirmHandoverNote($this->company->id, $this->company, $case, 'Signed', UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')));

        $case = $this->exits()->confirmHandoverNote($this->company->id, $this->company, $case, 'Signed by the manager, paper in the file', UploadedFile::fake()->create('note.pdf', 100, 'application/pdf'));
        $this->assertNotNull($case->handover_note_signed_at);
        $this->assertTrue(Storage::disk('local')->exists($case->handover_note_path));
        $this->assertStringStartsWith('hr-advanced/' . $this->company->id . '/exits/', $case->handover_note_path);
        $this->assertSame('done', HrExitTask::forCompany($this->company->id)->where('exit_case_id', $case->id)->where('kind', 'handover_note')->value('status'));
    }

    // ----------------------------------------------------------- absconded and employment window

    public function test_the_absconded_flow_freezes_pay_and_can_be_reverted_with_a_reason(): void
    {
        $e = $this->emp();
        $svc = app(AbscondedService::class);
        $this->assertField('reason', fn () => $svc->mark($this->company->id, $this->company, $e, now()->toDateString(), ' '));
        $this->assertField('date', fn () => $svc->mark($this->company->id, $this->company, $e, now()->addDay()->toDateString(), 'x'));

        $case = $svc->mark($this->company->id, $this->company, $e, now()->subDays(3)->toDateString(), 'Did not return from leave');
        $this->assertSame('absconded', $case->exit_type);
        $this->assertSame('clearance', $case->status);
        $this->assertSame('absconded', HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $e->id)->value('status'));
        $task = HrExitTask::forCompany($this->company->id)->where('exit_case_id', $case->id)->where('kind', 'authority_report')->first();
        $this->assertSame('open', $task->status);
        $this->assertTrue($svc->isFrozen($this->company->id, $e->id));
        $this->assertSame([$e->id], $svc->frozenEmployeeIds($this->company->id));
        $this->assertSame([], $svc->frozenEmployeeIds($this->other->id));
        $this->assertField('employee_id', fn () => $svc->mark($this->company->id, $this->company, $e, now()->toDateString(), 'again'));

        // The authority report needs a note; the case stays open.
        $this->assertField('note', fn () => $this->exits()->completeTask($this->company->id, $this->company, $case, $task, null));
        $this->exits()->completeTask($this->company->id, $this->company, $case, $task, 'Reported, reference 123');
        $this->assertSame('clearance', $case->fresh()->status);

        $this->assertField('reason', fn () => $svc->unmark($this->company->id, $this->company, $e, ' '));
        $svc->unmark($this->company->id, $this->company, $e, 'He came back and explained');
        $this->assertSame('working', HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $e->id)->value('status'));
        $this->assertFalse($svc->isFrozen($this->company->id, $e->id));
        $this->assertSame('cancelled', $case->fresh()->status);
        $actions = HrExitEvent::forCompany($this->company->id)->where('exit_case_id', $case->id)->pluck('action')->all();
        $this->assertContains('absconded', $actions);
        $this->assertContains('found', $actions);
        $this->assertTrue(DB::table('hra_audit_logs')->where('created_by', $this->company->id)->where('employee_id', $e->id)->where('field', 'status')->where('new_value', 'absconded')->exists());
        $this->assertField('employee_id', fn () => $svc->unmark($this->company->id, $this->company, $e, 'not absconded'));
    }

    public function test_the_employment_window_cuts_the_joiner_and_the_leaver_month(): void
    {
        $e = $this->emp(null, ['date_of_joining' => '2031-03-10']);
        $win = app(EmploymentWindow::class);
        $span = fn (string $from, string $to) => $win->forPeriod($this->company->id, $e->id, Carbon::parse($from), Carbon::parse($to));

        $march = $span('2031-03-01', '2031-03-31');
        $this->assertSame(['2031-03-10', '2031-03-31'], [$march['start']->toDateString(), $march['end']->toDateString()]);
        $april = $span('2031-04-01', '2031-04-30');
        $this->assertSame(['2031-04-01', '2031-04-30'], [$april['start']->toDateString(), $april['end']->toDateString()]);

        // A draft case does not cut pay; an approved one (clearance) and a closed one do.
        $case = $this->newCase($e, '2031-05-20', ['exit_type' => 'termination']);
        $this->assertSame('2031-05-31', $span('2031-05-01', '2031-05-31')['end']->toDateString());
        $case->forceFill(['status' => 'clearance'])->save();
        $may = $span('2031-05-01', '2031-05-31');
        $this->assertSame(['2031-05-01', '2031-05-20'], [$may['start']->toDateString(), $may['end']->toDateString()]);
        $june = $span('2031-06-01', '2031-06-30');
        $this->assertTrue($june['start']->gt($june['end']), 'left before the period: start is after end');
        $case->forceFill(['status' => 'closed'])->save();
        $this->assertSame('2031-05-20', $span('2031-05-01', '2031-05-31')['end']->toDateString());

        // Unaffected, unknown and foreign employees get the whole period and nothing throws.
        $plain = $this->emp();
        $full = $win->forPeriod($this->company->id, $plain->id, Carbon::parse('2031-05-01'), Carbon::parse('2031-05-31'));
        $this->assertSame(['2031-05-01', '2031-05-31'], [$full['start']->toDateString(), $full['end']->toDateString()]);
        $none = $win->forPeriod($this->company->id, 99999999, Carbon::parse('2031-05-01'), Carbon::parse('2031-05-31'));
        $this->assertSame('2031-05-31', $none['end']->toDateString());
        $foreign = $win->forPeriod($this->other->id, $e->id, Carbon::parse('2031-05-01'), Carbon::parse('2031-05-31'));
        $this->assertSame(['2031-05-01', '2031-05-31'], [$foreign['start']->toDateString(), $foreign['end']->toDateString()]);
    }

    // ----------------------------------------------------------- close

    public function test_closing_the_case_sets_the_status_returns_the_passport_and_disables_the_login(): void
    {
        $e = $this->emp();
        $case = $this->approvedCase($e, 5);
        $passportType = HrDocumentType::forCompany($this->company->id)->where('code', 'passport')->firstOrFail();
        $doc = HrDocument::createForCompany($this->company->id, ['employee_id' => $e->id, 'document_type_id' => $passportType->id, 'number' => 'P1234567', 'version' => 1, 'is_current' => true]);
        HrPassportMovement::createForCompany($this->company->id, ['employee_id' => $e->id, 'document_id' => $doc->id, 'action' => 'in', 'holder' => 'hr_safe', 'moved_at' => now()->subDay()]);

        $this->assertField('settlement_waived_reason', fn () => $this->exits()->close($this->company->id, $this->company, $case, []));
        // The handover note task is still open: closing needs an override reason, unless it is confirmed.
        $this->assertField('clearance_override_reason', fn () => $this->exits()->close($this->company->id, $this->company, $case, ['settlement_waived_reason' => 'Employee left the country']));
        $this->assertField('final_status', fn () => $this->exits()->close($this->company->id, $this->company, $case, ['final_status' => 'dead']));
        $this->exits()->confirmHandoverNote($this->company->id, $this->company, $case, 'Signed on paper');

        $closed = $this->exits()->close($this->company->id, $this->company, $case, ['settlement_waived_reason' => 'Employee left the country', 'note' => 'Visa cancelled']);
        $this->assertSame('closed', $closed->status);
        $this->assertSame('cancelled', $closed->final_status);
        $this->assertNotNull($closed->closed_at);
        $this->assertSame('cancelled', HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $e->id)->value('status'));
        $movement = HrPassportMovement::currentFor($e->id, $this->company->id);
        $this->assertSame(['out', 'employee', 'Exit closed'], [$movement->action, $movement->holder, $movement->reason]);
        $this->assertSame(0, (int) User::find($e->user_id)->is_enable_login);
        $this->assertNotNull(Employee::find($e->id), 'the employee is never deleted');
        $this->assertNotNull(EmployeeDeletionGuard::reason(Employee::find($e->id)));
        // A closed case cannot be changed or closed again.
        $this->assertField('status', fn () => $this->exits()->close($this->company->id, $this->company, $closed, ['settlement_waived_reason' => 'x']));
        $this->assertField('status', fn () => $this->exits()->cancel($this->company->id, $this->company, $closed, 'x'));
        // and the employee can have a new case only while not left.
        $this->assertField('employee_id', fn () => $this->newCase($e));
    }

    public function test_a_change_of_employer_closes_as_transferred_and_override_reasons_are_kept(): void
    {
        $e = $this->emp();
        $case = $this->approvedCase($e, 5, ['residence_outcome' => 'change_employer']);
        $closed = $this->exits()->close($this->company->id, $this->company, $case, ['settlement_waived_reason' => 'Paid by the new employer', 'clearance_override_reason' => 'Handover done verbally']);
        $this->assertSame('transferred', $closed->final_status);
        $this->assertSame('transferred', HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $e->id)->value('status'));
        $this->assertSame('Handover done verbally', $closed->clearance_override_reason);
        $this->assertSame('cancelled', HrExitTask::forCompany($this->company->id)->where('exit_case_id', $case->id)->where('kind', 'handover_note')->value('status'));
    }

    public function test_cancelling_a_case_restores_the_employee_and_cancels_the_forms(): void
    {
        $e = $this->emp();
        $case = $this->approvedCase($e, 5);
        $case = $this->exits()->openClearance($this->company->id, $this->company, $case, $this->sig());
        $this->assertField('reason', fn () => $this->exits()->cancel($this->company->id, $this->company, $case, ' '));
        $this->exits()->cancel($this->company->id, $this->company, $case, 'Employee stays');
        $case = $case->fresh();
        $this->assertSame('cancelled', $case->status);
        $this->assertSame('working', HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $e->id)->value('status'));
        $this->assertSame('cancelled', HrFormRequest::forCompany($this->company->id)->find($case->clearance_form_request_id)->status);
        $this->assertSame(0, HrExitTask::forCompany($this->company->id)->where('exit_case_id', $case->id)->where('status', 'open')->count());
        // A new case is possible again.
        $this->assertSame('draft', $this->newCase($e)->status);
    }

    // ----------------------------------------------------------- import

    private function workbook(array $rows): string
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Cancelled');
        $sheet->fromArray([['Employee Data'], ['بيانات'], ['SUPERIOR', null, null, 'Salary No.', 'File No.', 'Name', 'x', 'x', 'x', 'x', 'x', 'x', 'x', 'x', 'x', 'x', 'x', 'Status', 'Exit Permission', 'Notes']], null, 'A2', true);
        $sheet->fromArray([['المدير', null, null, 'الرقم الوظيفي', 'رقم الملف', 'الإسم', null, null, null, null, null, null, null, null, null, null, null, 'الحالة', 'إذن الخروج', 'ملاحظات']], null, 'A5', true);
        $line = 6;
        foreach ($rows as [$code, $status, $notes]) {
            $sheet->setCellValue('D' . $line, $code);
            $sheet->setCellValue('R' . $line, $status);
            $sheet->setCellValue('T' . $line, $notes);
            $line++;
        }
        $path = tempnam(sys_get_temp_dir(), 'hrx') . '.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    public function test_the_ex_staff_import_dry_run_saves_nothing_and_the_real_run_closes_cases(): void
    {
        $codes = [];
        $employees = [];
        foreach (['XN1', 'XN2', 'XN3', 'XN4', 'XN5'] as $code) {
            $employees[$code] = $this->emp(null, ['employee_id' => $code]);
        }
        $path = $this->workbook([
            ['XN1', 'Cancelled', 'Last working day 16/08/2023'],
            ['XN2', 'change sponser', 'Last working day 19/04/2026'],
            ['XN3', 'Runaway', 'Last working day 24/06/2026 - resigned'],
            ['XN4', 'Canceld', 'Last working day 06/03/2023 - resigned'],
            ['XN5', 'Change to our sponser', 'Last working day 01/02/2025'],
        ]);
        $svc = app(ExitImportService::class);
        $dry = $svc->run($path, $this->company->id, $this->company, false);
        $this->assertTrue($dry['ok'], json_encode($dry['issues']));
        $this->assertFalse($dry['committed']);
        $this->assertSame(5, $dry['summary']['cases_new']);
        $this->assertSame(['cancelled' => 3, 'transferred' => 2], $dry['summary']['by_final_status']);
        $this->assertSame(0, HrExitCase::forCompany($this->company->id)->count());

        $real = $svc->run($path, $this->company->id, $this->company, true);
        $this->assertTrue($real['committed']);
        $cases = HrExitCase::forCompany($this->company->id)->get()->keyBy('employee_id');
        $this->assertCount(5, $cases);
        $this->assertSame(['closed', 'cancelled', 'termination'], [$cases[$employees['XN1']->id]->status, $cases[$employees['XN1']->id]->final_status, $cases[$employees['XN1']->id]->exit_type]);
        $this->assertSame('2023-08-16', $cases[$employees['XN1']->id]->last_working_day->toDateString());
        $this->assertSame(['transferred', 'change_employer'], [$cases[$employees['XN2']->id]->final_status, $cases[$employees['XN2']->id]->residence_outcome]);
        $this->assertSame('absconded', $cases[$employees['XN3']->id]->exit_type);
        $this->assertSame('resignation', $cases[$employees['XN4']->id]->exit_type);
        $this->assertSame('transferred', HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $employees['XN5']->id)->value('status'));
        $this->assertSame(0, (int) User::find($employees['XN1']->user_id)->is_enable_login);
        $this->assertSame(0, HrSettlement::forCompany($this->company->id)->count());
        $this->assertSame(0, DB::table('hra_payroll_items')->where('created_by', $this->company->id)->count());

        $again = $svc->run($path, $this->company->id, $this->company, true);
        $this->assertSame(5, $again['summary']['duplicates_skipped']);
        $this->assertCount(5, HrExitCase::forCompany($this->company->id)->get());
    }

    public function test_the_import_reports_unknown_status_employee_and_missing_date(): void
    {
        $this->emp(null, ['employee_id' => 'XM1']);
        $this->emp(null, ['employee_id' => 'XM2']);
        $path = $this->workbook([['XM1', 'on holiday', 'Last working day 01/01/2024'], ['NOBODY', 'Cancelled', 'Last working day 01/01/2024'], ['XM2', 'Cancelled', 'no date here']]);
        $report = app(ExitImportService::class)->run($path, $this->company->id, $this->company, true);
        $this->assertFalse($report['ok']);
        $this->assertFalse($report['committed']);
        $this->assertSame(['unknown_status' => 1, 'unknown_employee' => 1, 'bad_date' => 1], $report['error_types']);
        $this->assertSame(0, HrExitCase::forCompany($this->company->id)->count());
        $bad = app(ExitImportService::class)->run(__FILE__, $this->company->id, $this->company, false);
        $this->assertSame(['unreadable_file' => 1], $bad['error_types']);
    }

    public function test_the_demo_workbook_cancelled_sheet_maps_every_spelling(): void
    {
        $found = glob(base_path('*/STAFF_LIST_Demo.xlsx'));
        $file = $found[0] ?? '';
        if ($file === '' || !is_file($file)) {
            $this->markTestSkipped('Demo workbook not present.');
        }
        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly(['Cancelled']);
        $grid = $reader->load($file)->getSheetByName('Cancelled')->toArray(null, false, false, false);
        $n = 0;
        foreach (array_slice($grid, 5) as $row) {
            if (!empty($row[3]) && !preg_match('/\p{Arabic}/u', (string) $row[3])) {
                $this->emp(null, ['employee_id' => (string) $row[3]]);
                $n++;
            }
        }
        $this->assertGreaterThan(40, $n);
        $report = app(ExitImportService::class)->run($file, $this->company->id, $this->company, false);
        $this->assertTrue($report['ok'], json_encode(array_slice($report['issues'], 0, 5)));
        $this->assertSame($n, $report['summary']['cases_new']);
        $this->assertSame(['cancelled', 'transferred'], collect(array_keys($report['summary']['by_final_status']))->sort()->values()->all());
        $this->assertArrayHasKey('absconded', $report['summary']['by_exit_type']);
    }

    // ----------------------------------------------------------- screens, permissions, tenant isolation

    public function test_the_screens_need_their_permissions_and_stay_inside_the_company(): void
    {
        $case = $this->newCase($this->emp());
        $foreign = $this->exits()->create($this->other->id, $this->other, $this->emp($this->other), ['exit_type' => 'death', 'last_working_day' => '2031-01-01']);

        $plain = $this->staff($this->company, []);
        $this->signIn($plain);
        $this->get('/hr-advanced/exits')->assertRedirect();
        $this->get('/hr-advanced/exits/' . $case->id)->assertRedirect();
        $this->post('/hr-advanced/exits', ['employee_id' => $case->employee_id, 'exit_type' => 'death', 'last_working_day' => '2031-01-01'])->assertRedirect();
        $this->get('/hr-advanced/settlements/1')->assertForbidden();

        $viewer = $this->staff($this->company, ['view-hra-exit']);
        $this->signIn($viewer);
        $props = $this->props('/hr-advanced/exits');
        $this->assertCount(1, $props['rows']['data']);
        $this->assertFalse($props['permissions']['manage']);
        $this->assertSame([], $props['options']['employees']);
        $this->get('/hr-advanced/exits/create')->assertRedirect();
        $this->post('/hr-advanced/exits/' . $case->id . '/cancel', ['reason' => 'x'])->assertForbidden();
        $this->post('/hr-advanced/exits/' . $case->id . '/close', ['settlement_waived_reason' => 'x'])->assertForbidden();
        $this->assertSame('draft', $case->fresh()->status);
        $shown = $this->props('/hr-advanced/exits/' . $case->id);
        $this->assertFalse($shown['actions']['can_close']);
        $this->assertNull($shown['settlement']);

        $this->signIn($this->company);
        $this->get('/hr-advanced/exits/' . $foreign->id)->assertNotFound();
        $this->post('/hr-advanced/exits/' . $foreign->id . '/cancel', ['reason' => 'x'])->assertNotFound();
        $this->post('/hr-advanced/exits/absconded', ['employee_id' => $foreign->employee_id, 'date' => now()->toDateString(), 'reason' => 'x'])->assertNotFound();
        $this->assertSame('draft', $foreign->fresh()->status);

        $shown = $this->props('/hr-advanced/exits/' . $case->id);
        $this->assertTrue($shown['actions']['can_edit']);
        $this->assertSame($case->cancellation_form_request_id, $shown['forms']['cancellation']['id']);
        $this->assertSame('created', collect($shown['timeline'])->last()['action']);
    }

    public function test_an_establishment_limited_user_only_reaches_their_establishments(): void
    {
        $est = \Workdo\HrAdvanced\Models\HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Branch A', 'is_active' => true]);
        $inside = $this->emp(null, [], ['establishment_id' => $est->id]);
        $outside = $this->emp();
        $a = $this->newCase($inside);
        $b = $this->newCase($outside);
        $user = $this->staff($this->company, ['view-hra-exit', 'manage-hra-exit']);
        \Workdo\HrAdvanced\Models\HrUserEstablishment::createForCompany($this->company->id, ['user_id' => $user->id, 'establishment_id' => $est->id]);
        $this->signIn($user);
        $rows = collect($this->props('/hr-advanced/exits')['rows']['data'])->pluck('id')->all();
        $this->assertSame([$a->id], $rows);
        $this->get('/hr-advanced/exits/' . $b->id)->assertNotFound();
        $this->post('/hr-advanced/exits/' . $b->id . '/cancel', ['reason' => 'x'])->assertNotFound();
    }

    public function test_store_over_http_creates_the_case_and_the_list_filters_and_exports(): void
    {
        $e = $this->emp();
        $this->post('/hr-advanced/exits', ['employee_id' => $e->id, 'exit_type' => 'illness', 'last_working_day' => now()->addDays(10)->toDateString(), 'reason' => 'Health'])->assertRedirect();
        $case = HrExitCase::forCompany($this->company->id)->where('employee_id', $e->id)->firstOrFail();
        $this->assertSame('illness', $case->exit_type);
        $this->post('/hr-advanced/exits', ['employee_id' => $e->id, 'exit_type' => 'illness', 'last_working_day' => '2031-01-01'])->assertSessionHasErrors('employee_id');
        $this->post('/hr-advanced/exits', ['exit_type' => 'illness', 'last_working_day' => '2031-01-01'])->assertSessionHasErrors('employee_id');
        $this->post('/hr-advanced/exits', ['employee_id' => $this->emp($this->other)->id, 'exit_type' => 'illness', 'last_working_day' => '2031-01-01'])->assertNotFound();

        $list = $this->props('/hr-advanced/exits?type=illness&status=draft');
        $this->assertCount(1, $list['rows']['data']);
        $this->assertCount(0, $this->props('/hr-advanced/exits?type=death')['rows']['data']);
        $this->assertSame(1, $this->props('/hr-advanced/exits')['counts']['draft']);

        $csv = $this->get('/hr-advanced/exits/export?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString($e->employee_id, $csv);
        $this->assertStringContainsString('illness', $csv);
        $this->staff($this->company, []);
        $plain = $this->staff($this->company, ['view-hra-exit']);
        $this->signIn($plain);
        $this->get('/hr-advanced/exits/export?format=csv')->assertRedirect();
    }

    public function test_absconded_and_found_work_over_http(): void
    {
        $e = $this->emp();
        $this->post('/hr-advanced/exits/absconded', ['employee_id' => $e->id, 'date' => now()->subDay()->toDateString(), 'reason' => 'No contact'])->assertRedirect();
        $case = HrExitCase::forCompany($this->company->id)->where('employee_id', $e->id)->firstOrFail();
        $this->assertSame('absconded', $case->exit_type);
        $shown = $this->props('/hr-advanced/exits/' . $case->id);
        $this->assertTrue($shown['actions']['can_found']);
        $this->post('/hr-advanced/exits/' . $case->id . '/found', ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post('/hr-advanced/exits/' . $case->id . '/found', ['reason' => 'Found at home'])->assertRedirect();
        $this->assertSame('cancelled', $case->fresh()->status);
    }

    public function test_the_handover_file_download_needs_sensitive_data_permission(): void
    {
        $case = $this->newCase($this->emp());
        $this->exits()->confirmHandoverNote($this->company->id, $this->company, $case, 'Signed', UploadedFile::fake()->create('note.png', 10, 'image/png'));
        $this->get('/hr-advanced/exits/' . $case->id . '/handover/file')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $viewer = $this->staff($this->company, ['view-hra-exit']);
        $this->signIn($viewer);
        $this->get('/hr-advanced/exits/' . $case->id . '/handover/file')->assertRedirect();
    }

    public function test_exit_import_over_http_is_dry_run_by_default_and_needs_permissions(): void
    {
        $this->emp(null, ['employee_id' => 'XH1']);
        $path = $this->workbook([['XH1', 'Cancelled', 'Last working day 05/05/2024']]);
        $upload = fn () => new UploadedFile($path, 'staff.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $res = $this->postJson('/hr-advanced/exits/import', ['file' => $upload()])->assertOk()->json();
        $this->assertSame('dry_run', $res['mode']);
        $this->assertTrue($res['report']['ok']);
        $this->assertSame(0, HrExitCase::forCompany($this->company->id)->count());
        $res = $this->postJson('/hr-advanced/exits/import', ['file' => $upload(), 'commit' => 1])->assertOk()->json();
        $this->assertTrue($res['report']['committed']);
        $this->assertSame(1, HrExitCase::forCompany($this->company->id)->count());

        $limited = $this->staff($this->company, ['view-hra-exit', 'manage-hra-exit']);
        $this->signIn($limited);
        $this->post('/hr-advanced/exits/import', ['file' => $upload()])->assertRedirect();
        $this->assertSame(1, HrExitCase::forCompany($this->company->id)->count());
    }
}
