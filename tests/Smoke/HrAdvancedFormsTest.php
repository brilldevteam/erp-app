<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Database\Seeders\ApprovalChainSeeder;
use Workdo\HrAdvanced\Database\Seeders\DocumentTypeSeeder;
use Workdo\HrAdvanced\Database\Seeders\FormTemplateSeeder;
use Workdo\HrAdvanced\Database\Seeders\LeavePolicySeeder;
use Workdo\HrAdvanced\Models\HrApprovalDelegation;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrFormEvent;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrFormSequence;
use Workdo\HrAdvanced\Models\HrFormTemplate;
use Workdo\HrAdvanced\Models\HrFormTemplateVersion;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrLeaveHandoverItem;
use Workdo\HrAdvanced\Models\HrLeaveLedger;
use Workdo\HrAdvanced\Models\HrLeavePolicy;
use Workdo\HrAdvanced\Models\HrSignature;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\Forms\FormLookupService;
use Workdo\HrAdvanced\Services\Forms\FormNumberService;
use Workdo\HrAdvanced\Services\Forms\FormPdfService;
use Workdo\HrAdvanced\Services\Forms\FormRequestService;
use Workdo\HrAdvanced\Services\Forms\FormSchema;
use Workdo\HrAdvanced\Services\Forms\FormTemplateService;
use Workdo\HrAdvanced\Services\Forms\SignatureService;
use Workdo\HrAdvanced\Services\Leave\LeaveApprovalService;

/**
 * HR Advanced Release 3: form engine (templates, numbering, lookups, signatures, posting, print / PDF / bulk).
 * Runs on a scratch database; every change is rolled back. Approver roles are unset placeholders in the seeded chains,
 * so every step falls back to the company owner: one person approves each step in turn.
 */
class HrAdvancedFormsTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('hra_form_requests') || !Schema::hasTable('hra_approval_chains') || !Permission::where('name', 'view-hra-forms')->exists()) {
            $this->markTestSkipped('Run the HrAdvanced migrations (2026_12_24_* and 2026_12_25_*) first.');
        }
        Role::firstOrCreate(['name' => 'company', 'guard_name' => 'web'], ['label' => 'Company']);
        DB::table('add_ons')->insertOrIgnore(['module' => 'HrAdvanced', 'name' => 'HR Advanced', 'monthly_price' => 0, 'yearly_price' => 0, 'package_name' => 'hr-advanced', 'is_enable' => 1, 'for_admin' => 0, 'priority' => 31]);
        DB::table('add_ons')->where('module', 'HrAdvanced')->update(['is_enable' => 1]);
        Storage::fake('local');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->company = $this->makeCompany('hrf-a');
        $this->other = $this->makeCompany('hrf-b');
        foreach ([$this->company, $this->other] as $c) {
            DocumentTypeSeeder::seedForCompany($c->id);
            LeavePolicySeeder::seedForCompany($c->id);
            ApprovalChainSeeder::seedForCompany($c->id);
            FormTemplateSeeder::seedForCompany($c->id);
        }
        $this->signIn($this->company);
    }

    // ----------------------------------------------------------- helpers

    private function makeCompany(string $slug): User
    {
        $user = User::create([
            'name' => 'HRF ' . $slug, 'email' => $slug . '-' . uniqid() . '@example.test', 'password' => bcrypt('x-' . uniqid()),
            'type' => 'company', 'is_enable_login' => 1, 'email_verified_at' => now(), 'active_plan' => 1, 'total_user' => -1,
        ]);
        $user->assignRole('company');
        DB::table('user_active_modules')->insert(['user_id' => $user->id, 'module' => 'HrAdvanced', 'created_at' => now(), 'updated_at' => now()]);
        foreach (Permission::where('add_on', 'HrAdvanced')->get() as $p) {
            $user->givePermissionTo($p);
        }

        return $user->fresh();
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(User $company, array $permissions): User
    {
        $user = User::create([
            'name' => 'Staff ' . uniqid(), 'email' => 'st-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => $company->id, 'creator_id' => $company->id, 'email_verified_at' => now(), 'is_enable_login' => 1,
        ]);
        foreach ($permissions as $p) {
            $user->givePermissionTo($p);
        }

        return $user->fresh();
    }

    private function emp(?User $company = null, array $extra = [], array $profile = []): Employee
    {
        $company ??= $this->company;
        $user = User::create(['name' => 'Emp ' . uniqid(), 'email' => 'e-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => $company->id, 'creator_id' => $company->id, 'is_enable_login' => 0]);
        $employee = Employee::create($extra + ['employee_id' => 'E' . random_int(100000, 999999), 'gender' => 'Male', 'basic_salary' => 5000, 'user_id' => $user->id, 'creator_id' => $company->id, 'created_by' => $company->id]);
        HrEmployeeProfile::createForCompany($company->id, $profile + ['employee_id' => $employee->id, 'status' => 'working']);

        return $employee;
    }

    private function png(): string
    {
        $img = imagecreatetruecolor(240, 80);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imageline($img, 10, 60, 120, 15, imagecolorallocate($img, 0, 0, 0));
        imageline($img, 120, 15, 230, 60, imagecolorallocate($img, 0, 0, 0));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,' . base64_encode((string) ob_get_clean());
    }

    private function sig(): array
    {
        return ['signature_data' => $this->png()];
    }

    private function svc(): FormRequestService
    {
        return app(FormRequestService::class);
    }

    private function template(string $code, ?User $company = null): HrFormTemplate
    {
        return HrFormTemplate::forCompany(($company ?? $this->company)->id)->where('code', $code)->firstOrFail();
    }

    private function newForm(string $code, Employee $e, array $request = [], ?User $actor = null): HrFormRequest
    {
        return $this->svc()->create($this->company->id, $actor ?? $this->company, $this->template($code), $e, $request);
    }

    private function submit(HrFormRequest $f, ?array $request = null, ?User $actor = null): HrFormRequest
    {
        return $this->svc()->submit($this->company->id, $actor ?? $this->company, $f, $this->sig(), $request);
    }

    private function annualRequest(Employee $handover, array $extra = []): array
    {
        return $extra + [
            'kind' => 'annual', 'start_date' => '2030-03-04', 'end_date' => '2030-03-08', 'reason' => 'Rest', 'handover_to_employee_id' => $handover->id,
            'ticket_option' => 'company', 'conditions_accepted' => true, 'undertaking_accepted' => true,
        ];
    }

    private function annualForm(Employee $e, Employee $handover, array $extra = []): HrFormRequest
    {
        return $this->newForm('annual_leave', $e, $this->annualRequest($handover, $extra));
    }

    /** Valid input for an approver section: every required field, every checklist item. */
    private function sectionInput(HrFormRequest $form, HrApprovalRequestStep $step, array $overrides = []): array
    {
        $schema = app(FormRequestService::class)->version($form)->schema;
        $section = $step->form_section ? FormSchema::section($schema, $step->form_section) : null;
        $data = [];
        foreach ($section ? FormSchema::inputFields($section) : [] as $field) {
            if (empty($field['required'])) {
                continue;
            }
            $data[$field['key']] = match ($field['type']) {
                'date' => '2030-01-02', 'number', 'money' => 100, 'checkbox' => true, 'select' => $field['options'][0]['value'] ?? '1', default => 'ok',
            };
        }
        foreach ($section['items'] ?? [] as $item) {
            $data['items'][$item['key']] = ['status' => $section['item_statuses'][0]['value'], 'remarks' => 'ok', 'value' => isset($section['item_value']) ? 10 : null];
        }

        return array_replace($data, $overrides[$step->form_section] ?? []);
    }

    /** The company owner approves every pending step until the approval finishes. @return string[] names of the sections signed */
    private function approveAll(HrFormRequest $form, array $overrides = [], ?User $actor = null): array
    {
        $actor ??= $this->company;
        $signed = [];
        for ($guard = 0; $guard < 20; $guard++) {
            $form = $form->fresh();
            $approval = HrApprovalRequest::forCompany($this->company->id)->find($form->approval_request_id);
            if (!$approval || $approval->status !== 'pending') {
                break;
            }
            $steps = app(ApprovalEngine::class)->actionableStepsFor($actor, $approval);
            $this->assertNotEmpty($steps, 'a pending approval must have a step the owner can act on');
            $step = $steps->first();
            $this->svc()->act($this->company->id, $actor, $form, $step->id, 'approve', ['comment' => 'ok', 'data' => $this->sectionInput($form, $step, $overrides)] + $this->sig());
            $signed[] = $step->form_section;
        }

        return $signed;
    }

    private function pendingStep(HrFormRequest $form): HrApprovalRequestStep
    {
        $approval = HrApprovalRequest::forCompany($this->company->id)->findOrFail($form->approval_request_id);

        return HrApprovalRequestStep::forCompany($this->company->id)->where('approval_request_id', $approval->id)->where('round', $approval->round)->where('status', 'pending')->orderBy('id')->firstOrFail();
    }

    private function assertField(string $field, callable $fn): void
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), 'Expected an error on ' . $field . ', got ' . json_encode(array_keys($e->errors())));

            return;
        }
        $this->fail('Expected a validation error on ' . $field);
    }

    private function inertia(string $url): \Illuminate\Testing\TestResponse
    {
        return $this->get($url, [
            'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        ]);
    }

    private function mpdfAvailable(): bool
    {
        return class_exists(\Mpdf\Mpdf::class);
    }

    // ----------------------------------------------------------- templates

    public function test_eleven_templates_are_seeded_idempotently_with_placeholder_format_boxes(): void
    {
        $cid = $this->company->id;
        $this->assertSame(11, HrFormTemplate::forCompany($cid)->count());
        $this->assertSame(11, HrFormTemplateVersion::forCompany($cid)->count());
        FormTemplateSeeder::seedForCompany($cid);
        FormTemplateSeeder::seedForCompany($cid);
        $this->assertSame(11, HrFormTemplate::forCompany($cid)->count());
        $this->assertSame(11, HrFormTemplateVersion::forCompany($cid)->count());

        $chains = DB::table('hra_approval_chains')->where('created_by', $cid)->pluck('code')->all();
        $placeholders = [];
        foreach (HrFormTemplate::forCompany($cid)->orderBy('id')->get() as $t) {
            $v = HrFormTemplateVersion::forCompany($cid)->findOrFail($t->current_version_id);
            $this->assertSame('published', $v->status);
            $this->assertSame(1, $v->revision);
            $this->assertTrue($v->format_is_placeholder);
            $this->assertNull($v->issue_date);
            $this->assertMatchesRegularExpression('/^HR-F-\d{2}$/', $v->format_no);
            $placeholders[] = $v->format_no;
            $this->assertContains($t->chain_code, $chains, $t->code . ' must name a seeded chain');
            // Every approver section of the form must be a form_section of a step in its chain.
            $steps = DB::table('hra_approval_steps')->join('hra_approval_chains', 'hra_approval_chains.id', '=', 'hra_approval_steps.chain_id')
                ->where('hra_approval_chains.created_by', $cid)->where('hra_approval_chains.code', $t->chain_code)->pluck('hra_approval_steps.form_section')->all();
            foreach (FormSchema::sections($v->schema) as $section) {
                if (!in_array($section['key'], ['employee', 'request', 'result'], true)) {
                    $this->assertContains($section['key'], $steps, $t->code . ': section ' . $section['key'] . ' has no step in chain ' . $t->chain_code);
                }
                $this->assertNotSame('', trim((string) $section['title_ar']), 'Arabic title for ' . $section['key']);
                foreach ($section['fields'] as $field) {
                    $this->assertNotSame('', trim((string) ($field['label_ar'] ?? '')), $t->code . '.' . $field['key'] . ' needs an Arabic label');
                }
            }
            // The client's name and its real format numbers are never seeded.
            $this->assertStringNotContainsStringIgnoringCase('nab' . 'co', json_encode([$v->schema, $v->conditions_en, $v->conditions_ar, $t->name_en, $t->name_ar], JSON_UNESCAPED_UNICODE));
            $this->assertStringNotContainsString('EJF', (string) $v->format_no);
        }
        $this->assertCount(11, array_unique($placeholders));
        $this->assertSame(['annual_leave', 'contract_cancellation', 'emergency_leave', 'exit_clearance', 'handover', 'joining', 'loan', 'rejoin_annual', 'rejoin_short', 'short_leave', 'special_leave'],
            HrFormTemplate::forCompany($cid)->orderBy('code')->pluck('code')->all());
        // Another company is untouched.
        $this->assertSame(11, HrFormTemplate::forCompany($this->other->id)->count());
    }

    public function test_new_company_defaultdata_seeds_chains_and_templates(): void
    {
        $fresh = $this->makeCompany('hrf-new');
        \Workdo\HrAdvanced\Models\HrAdvancedUtility::defaultdata($fresh->id);
        $this->assertSame(11, HrFormTemplate::forCompany($fresh->id)->count());
        $this->assertSame(10, DB::table('hra_approval_chains')->where('created_by', $fresh->id)->count());
    }

    public function test_no_client_name_in_the_package(): void
    {
        $needle = 'nab' . 'co';
        $root = dirname(__DIR__, 2) . '/packages/workdo/HrAdvanced/src';
        $hits = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && preg_match('/\.(php|tsx?|json)$/', $file->getFilename()) && stripos((string) file_get_contents($file->getPathname()), $needle) !== false) {
                $hits[] = $file->getPathname();
            }
        }
        $this->assertSame([], $hits);
    }

    // ----------------------------------------------------------- numbering

    public function test_numbers_are_per_prefix_and_year_and_never_repeat(): void
    {
        $numbers = app(FormNumberService::class);
        $cid = $this->company->id;
        Carbon::setTestNow('2026-05-01 10:00:00');
        $this->assertSame('LV-2026-0001', $numbers->next($cid, 'LV'));
        $this->assertSame('LV-2026-0002', $numbers->next($cid, 'LV'));
        $this->assertSame('LN-2026-0001', $numbers->next($cid, 'LN'));
        $this->assertSame('LV-2026-0003', $numbers->next($cid, 'lv'));
        // Another company and another year have their own counters.
        $this->assertSame('LV-2026-0001', $numbers->next($this->other->id, 'LV'));
        Carbon::setTestNow('2027-01-02 10:00:00');
        $this->assertSame('LV-2027-0001', $numbers->next($cid, 'LV'));
        Carbon::setTestNow();

        // More than 9999 grows the width.
        HrFormSequence::forCompany($cid)->where('prefix', 'LV')->where('year', 2027)->update(['last_number' => 9999]);
        Carbon::setTestNow('2027-02-01 10:00:00');
        $this->assertSame('LV-2027-10000', $numbers->next($cid, 'LV'));
        Carbon::setTestNow();

        // The counter row is the single lock point: one row per (company, prefix, year), and the database refuses a duplicate.
        $this->assertSame(1, HrFormSequence::forCompany($cid)->where('prefix', 'LV')->where('year', 2026)->count());
        try {
            DB::transaction(fn () => HrFormSequence::createForCompany($cid, ['prefix' => 'LV', 'year' => 2026, 'last_number' => 0]));
            $this->fail('duplicate sequence row must be refused');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertTrue(true);
        }
        $this->assertStringContainsString('ON DUPLICATE KEY UPDATE', (string) file_get_contents(dirname(__DIR__, 2) . '/packages/workdo/HrAdvanced/src/Services/Forms/FormNumberService.php'));

        // Two forms get two numbers.
        $e = $this->emp();
        $a = $this->newForm('loan', $e);
        $b = $this->newForm('loan', $e);
        $this->assertNotSame($a->number, $b->number);
        $this->assertMatchesRegularExpression('/^LN-\d{4}-\d{4,}$/', $a->number);
    }

    // ----------------------------------------------------------- lookup

    public function test_lookup_never_errors_and_masks_sensitive_values(): void
    {
        $service = app(FormLookupService::class);
        $bare = $this->emp(null, ['basic_salary' => null], []);
        HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $bare->id)->delete();
        $values = $service->forEmployee($this->company->id, $bare);
        $this->assertSame(FormLookupService::KEYS, array_keys($values));
        $this->assertNotNull($values['employee_no']);
        $this->assertNull($values['qid_number']);
        $this->assertNull($values['eos_estimate']);
        $this->assertNull($values['last_annual_from']);
        // Unknown employee, another company's employee, null: all empty, no exception.
        $this->assertNull($service->forEmployee($this->company->id, 999999999)['name']);
        $foreign = $this->emp($this->other);
        $this->assertNull($service->forEmployee($this->company->id, $foreign)['name']);
        $this->assertNull($service->forEmployee($this->company->id, null)['name']);

        // A fully described employee, and the end-of-service estimate = basic / 30 x 21 x years.
        $e = $this->emp(null, ['basic_salary' => 3000, 'qid_number' => '29012345678', 'date_of_joining' => now()->subYears(2)->format('Y-m-d')]);
        $full = $service->forEmployee($this->company->id, $e);
        $this->assertSame('29012345678', $full['qid_number']);
        $this->assertEqualsWithDelta(3000 / 30 * 21 * $full['years_of_service'], $full['eos_estimate'], 0.01);
        $masked = $service->maskFor($full, $this->staff($this->company, []));
        $this->assertStringStartsWith('****', (string) $masked['qid_number']);
        $this->assertStringStartsWith('****', (string) $masked['basic_salary']);
        $this->assertSame('29012345678', $service->maskFor($full, $this->company)['qid_number']);
    }

    // ----------------------------------------------------------- required fields

    public function test_submit_checks_required_fields_on_the_server(): void
    {
        $e = $this->emp();
        $form = $this->newForm('annual_leave', $e, ['kind' => 'annual']);
        try {
            $this->submit($form);
            $this->fail('required fields must be checked');
        } catch (ValidationException $ex) {
            $errors = $ex->errors();
            $this->assertArrayHasKey('data.request.start_date', $errors);
            $this->assertArrayHasKey('data.request.end_date', $errors);
            $this->assertArrayHasKey('data.request.handover_to_employee_id', $errors);
            $this->assertArrayHasKey('data.request.undertaking_accepted', $errors);
        }
        $this->assertSame('draft', $form->fresh()->status);
        $this->assertSame(0, HrLeaveDetail::forCompany($this->company->id)->count());
        // Bad values are rejected while saving too.
        $this->assertField('data.request.start_date', fn () => $this->svc()->updateRequest($this->company->id, $this->company, $form, ['start_date' => '2030-13-45']));
        $this->assertField('data.request.kind', fn () => $this->svc()->updateRequest($this->company->id, $this->company, $form, ['kind' => 'sick']));
    }

    // ----------------------------------------------------------- annual leave, full chain

    public function test_submit_creates_the_leave_and_starts_the_chain_and_final_approval_posts_everything(): void
    {
        $e = $this->emp();
        $handover = $this->emp();
        $form = $this->annualForm($e, $handover);
        $this->assertSame('draft', $form->status);
        $this->assertSame($this->template('annual_leave')->version_id ?? $form->template_version_id, $form->template_version_id);

        $form = $this->submit($form);
        $this->assertSame('submitted', $form->status);
        $this->assertNotNull($form->leave_application_id);
        $this->assertNotNull($form->approval_request_id);
        $detail = HrLeaveDetail::forCompany($this->company->id)->where('leave_application_id', $form->leave_application_id)->firstOrFail();
        $this->assertSame('requested', $detail->state);
        $this->assertSame('annual', $detail->kind);
        $this->assertEquals(5, (float) $detail->days);
        $this->assertSame($handover->id, $detail->handover_to_employee_id);
        // The employee signature is stored, signed, hashed and locks the request section.
        $employeeSig = HrSignature::forCompany($this->company->id)->where('form_request_id', $form->id)->where('section', 'request')->firstOrFail();
        $this->assertSame('drawn', $employeeSig->method);
        $this->assertSame(64, strlen($employeeSig->image_sha256));
        $this->assertSame(64, strlen($employeeSig->data_sha256));
        // The company account submitted for the employee, so the signature says so.
        $this->assertSame('Submitted on behalf of the employee', $employeeSig->signer_role);
        $this->assertSame($this->company->name, $employeeSig->signer_name);
        Storage::disk('local')->assertExists($employeeSig->image_path);
        // Days, a chain of 4 steps (the general manager only above 30 days) and a frozen lookup snapshot.
        $approval = HrApprovalRequest::forCompany($this->company->id)->findOrFail($form->approval_request_id);
        $this->assertEquals(5.0, (float) $approval->context['days']);
        $this->assertSame(4, HrApprovalRequestStep::forCompany($this->company->id)->where('approval_request_id', $approval->id)->where('status', '!=', 'skipped')->count());
        $this->assertNotEmpty($form->lookup_snapshot['submitted']);

        $this->assertSame(['superior', 'dept_head', 'hr_officer', 'hr_manager'], $this->approveAll($form, ['hr_officer' => ['eligible_paid_days' => 5]]));

        $form = $form->fresh();
        $this->assertSame('approved', $form->status);
        $this->assertNotNull($form->final_at);
        $this->assertNotEmpty($form->lookup_snapshot['final']);
        $detail = $detail->fresh();
        $this->assertSame('approved', $detail->state);
        $this->assertEquals(5.0, (float) $detail->hr_eligible_paid_days);
        $this->assertSame('approved', DB::table('leave_applications')->where('id', $form->leave_application_id)->value('status'));
        $this->assertSame(1, HrLeaveLedger::forCompany($this->company->id)->where('leave_application_id', $form->leave_application_id)->where('entry_type', 'taken')->count());
        $this->assertEquals(-5.0, (float) HrLeaveLedger::forCompany($this->company->id)->where('leave_application_id', $form->leave_application_id)->where('entry_type', 'taken')->sum('days'));
        $this->assertSame(5, HrSignature::forCompany($this->company->id)->where('form_request_id', $form->id)->whereNull('voided_at')->count());
        $this->assertNotNull(HrSignature::forCompany($this->company->id)->where('section', 'hr_officer')->where('form_request_id', $form->id)->value('request_step_id'));
        $this->assertSame('approved', HrApprovalRequest::forCompany($this->company->id)->find($form->approval_request_id)->status);
        // The finished form is archived on the private disk (needs mPDF).
        if ($this->mpdfAvailable()) {
            $this->assertNotNull($form->final_pdf_path);
            $this->assertStringStartsWith('%PDF', app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->get($form->final_pdf_path));
            $this->assertTrue(\Workdo\HrAdvanced\Services\Documents\ScanVault::isEncrypted(Storage::disk('local')->get($form->final_pdf_path)), 'the archived PDF is encrypted on disk');
        }
        // Event log: create, sign, submit, approve ...
        $actions = HrFormEvent::forCompany($this->company->id)->where('form_request_id', $form->id)->pluck('action')->all();
        foreach (['create', 'submit', 'sign', 'approve'] as $action) {
            $this->assertContains($action, $actions);
        }
    }

    public function test_general_manager_step_is_included_only_above_the_leave_days_threshold(): void
    {
        $e = $this->emp();
        $handover = $this->emp();
        $long = $this->submit($this->annualForm($e, $handover, ['start_date' => '2030-06-01', 'end_date' => '2030-07-10']));
        $steps = HrApprovalRequestStep::forCompany($this->company->id)->where('approval_request_id', $long->approval_request_id)->where('status', '!=', 'skipped')->pluck('form_section')->all();
        $this->assertContains('gm', $steps);
        $this->assertCount(5, $steps);
    }

    public function test_signed_sections_are_locked_and_a_step_cannot_be_signed_twice(): void
    {
        $e = $this->emp();
        $form = $this->submit($this->annualForm($e, $this->emp()));
        // The employee's signature locks the request section.
        $this->assertField('form', fn () => $this->svc()->updateRequest($this->company->id, $this->company, $form, ['reason' => 'changed']));
        $this->assertSame('Rest', $form->fresh()->data['request']['reason']);

        $step = $this->pendingStep($form);
        $this->svc()->act($this->company->id, $this->company, $form, $step->id, 'approve', ['data' => ['comments' => 'first'], 'comment' => 'ok'] + $this->sig());
        $this->assertTrue(app(SignatureService::class)->isLocked($form->fresh(), 'superior'));
        // The same step is not pending any more; its section stays as signed.
        $this->assertField('form', fn () => $this->svc()->act($this->company->id, $this->company, $form, $step->id, 'approve', ['data' => ['comments' => 'second']] + $this->sig()));
        $this->assertSame('first', $form->fresh()->data['superior']['comments']);
    }

    public function test_approve_needs_a_signature_and_reject_and_return_need_a_comment(): void
    {
        $form = $this->submit($this->annualForm($this->emp(), $this->emp()));
        $step = $this->pendingStep($form);
        $this->assertField('signature_data', fn () => $this->svc()->act($this->company->id, $this->company, $form, $step->id, 'approve', ['data' => []]));
        $this->assertField('signature_data', fn () => $this->svc()->act($this->company->id, $this->company, $form, $step->id, 'approve', ['signature_data' => 'data:image/png;base64,AAAA']));
        $this->assertField('signature_data', fn () => $this->svc()->act($this->company->id, $this->company, $form, $step->id, 'approve', ['signature_data' => 'data:image/gif;base64,R0lGODlhAQABAAAAACw=']));
        $this->assertField('comment', fn () => $this->svc()->act($this->company->id, $this->company, $form, $step->id, 'reject', []));
        $this->assertField('comment', fn () => $this->svc()->act($this->company->id, $this->company, $form, $step->id, 'return', ['comment' => '  ']));
        // Nothing was written by the failed attempts.
        $this->assertSame(1, HrSignature::forCompany($this->company->id)->where('form_request_id', $form->id)->count());
        // An oversize image is refused.
        $big = imagecreatetruecolor(1900, 900);
        for ($i = 0; $i < 4000; $i++) {
            imagesetpixel($big, random_int(0, 1899), random_int(0, 899), random_int(0, 0xFFFFFF));
        }
        ob_start();
        imagepng($big, null, 0);
        $bytes = (string) ob_get_clean();
        $this->assertGreaterThan(SignatureService::MAX_BYTES, strlen($bytes));
        $this->assertField('signature_data', fn () => $this->svc()->act($this->company->id, $this->company, $form, $step->id, 'approve', ['signature_data' => 'data:image/png;base64,' . base64_encode($bytes)]));
    }

    public function test_return_voids_signatures_cancels_the_leave_and_resubmit_makes_a_new_round(): void
    {
        $e = $this->emp();
        $handover = $this->emp();
        $form = $this->submit($this->annualForm($e, $handover));
        $firstLeave = $form->leave_application_id;
        $step = $this->pendingStep($form);
        $this->svc()->act($this->company->id, $this->company, $form, $step->id, 'approve', ['comment' => 'fine', 'data' => ['comments' => 'c1']] + $this->sig());
        $second = $this->pendingStep($form);
        $this->svc()->act($this->company->id, $this->company, $form, $second->id, 'return', ['comment' => 'Dates are wrong']);

        $form = $form->fresh();
        $this->assertSame('returned', $form->status);
        $this->assertSame(0, HrSignature::forCompany($this->company->id)->where('form_request_id', $form->id)->whereNull('voided_at')->count());
        $this->assertSame(2, HrSignature::forCompany($this->company->id)->where('form_request_id', $form->id)->whereNotNull('voided_at')->count());
        $this->assertSame('cancelled', HrLeaveDetail::forCompany($this->company->id)->where('leave_application_id', $firstLeave)->value('state'));
        $this->assertSame('Returned for changes', HrLeaveDetail::forCompany($this->company->id)->where('leave_application_id', $firstLeave)->value('cancel_reason'));

        // The requester can edit again, and resubmits: round 2, a NEW leave, the old rounds and comments stay.
        $this->svc()->updateRequest($this->company->id, $this->company, $form, ['start_date' => '2030-04-01', 'end_date' => '2030-04-03']);
        $form = $this->submit($form);
        $this->assertSame('submitted', $form->status);
        $this->assertNotSame($firstLeave, $form->leave_application_id);
        $approval = HrApprovalRequest::forCompany($this->company->id)->findOrFail($form->approval_request_id);
        $this->assertSame(2, $approval->round);
        $this->assertSame(1, HrSignature::forCompany($this->company->id)->where('form_request_id', $form->id)->whereNull('voided_at')->where('round', 2)->count());
        $comments = HrApprovalRequestStep::forCompany($this->company->id)->where('approval_request_id', $approval->id)->where('round', 1)->whereNotNull('comment')->pluck('comment')->all();
        $this->assertContains('Dates are wrong', $comments);
        $this->assertSame(['superior', 'dept_head', 'hr_officer', 'hr_manager'], $this->approveAll($form, ['hr_officer' => ['eligible_paid_days' => 3]]));
        $this->assertSame('approved', $form->fresh()->status);
        // The first leave never produced ledger rows.
        $this->assertSame(0, HrLeaveLedger::forCompany($this->company->id)->where('leave_application_id', $firstLeave)->count());
    }

    public function test_reject_rejects_the_leave_and_cancel_withdraws_it(): void
    {
        $e = $this->emp();
        $form = $this->submit($this->annualForm($e, $this->emp()));
        $this->svc()->act($this->company->id, $this->company, $form, $this->pendingStep($form)->id, 'reject', ['comment' => 'Not now']);
        $form = $form->fresh();
        $this->assertSame('rejected', $form->status);
        $this->assertSame('rejected', HrLeaveDetail::forCompany($this->company->id)->where('leave_application_id', $form->leave_application_id)->value('state'));
        $this->assertNotNull($form->final_at);

        $second = $this->submit($this->annualForm($e, $this->emp(), ['start_date' => '2030-09-02', 'end_date' => '2030-09-03']));
        $this->assertField('reason', fn () => $this->svc()->cancel($this->company->id, $this->company, $second, ' '));
        $cancelled = $this->svc()->cancel($this->company->id, $this->company, $second, 'Changed my mind');
        $this->assertSame('cancelled', $cancelled->status);
        $this->assertSame('cancelled', HrLeaveDetail::forCompany($this->company->id)->where('leave_application_id', $second->leave_application_id)->value('state'));
        $this->assertSame('cancelled', HrApprovalRequest::forCompany($this->company->id)->find($second->approval_request_id)->status);
        // A closed form cannot be cancelled again; a draft can be cancelled without an approval.
        $this->assertField('form', fn () => $this->svc()->cancel($this->company->id, $this->company, $second, 'again'));
        $draft = $this->newForm('loan', $e);
        $this->assertSame('cancelled', $this->svc()->cancel($this->company->id, $this->company, $draft, 'not needed')->status);
    }

    public function test_leave_rule_failures_come_back_as_field_errors_and_leave_nothing_behind(): void
    {
        $e = $this->emp();
        $first = $this->submit($this->annualForm($e, $this->emp()));
        // Overlapping dates: the leave service refuses, the error lands on the form field, and the second form stays a draft.
        $second = $this->annualForm($e, $this->emp(), ['start_date' => '2030-03-05', 'end_date' => '2030-03-06']);
        $this->assertField('data.request.start_date', fn () => $this->submit($second));
        $this->assertSame('draft', $second->fresh()->status);
        $this->assertNull($second->fresh()->approval_request_id);
        $this->assertSame(1, HrLeaveDetail::forCompany($this->company->id)->where('employee_id', $e->id)->count());
        $this->assertSame(1, HrSignature::forCompany($this->company->id)->whereIn('form_request_id', [$first->id, $second->id])->count());
        // Maternity leave is for female employees only.
        $m = $this->newForm('special_leave', $e, ['kind' => 'maternity', 'start_date' => '2030-10-01', 'end_date' => '2030-10-30']);
        $this->assertField('data.request.kind', fn () => $this->submit($m));
    }

    public function test_direct_leave_approval_is_refused_while_the_leave_is_in_a_form_chain(): void
    {
        $form = $this->submit($this->annualForm($this->emp(), $this->emp()));
        $leaveService = app(LeaveApprovalService::class);
        $this->assertField('state', fn () => $leaveService->approve($this->company->id, $this->company, $form->leave_application_id));
        $this->assertField('state', fn () => $leaveService->reject($this->company->id, $this->company, $form->leave_application_id, 'no'));
        $this->assertField('state', fn () => $leaveService->cancel($this->company->id, $this->company, $form->leave_application_id, 'no'));
        $this->assertSame('requested', HrLeaveDetail::forCompany($this->company->id)->where('leave_application_id', $form->leave_application_id)->value('state'));
        // Through the HTTP leave page too.
        $this->post(route('hra.leave.approve', $form->leave_application_id), [])->assertSessionHasErrors('state');
        // Once the form is closed (approved) the Release 2 page rules apply again.
        $this->approveAll($form, ['hr_officer' => ['eligible_paid_days' => 5]]);
        $this->assertSame('approved', $form->fresh()->status);
        $leaveService->cancel($this->company->id, $this->company, $form->leave_application_id, 'HR correction');
        $this->assertSame('cancelled', HrLeaveDetail::forCompany($this->company->id)->where('leave_application_id', $form->leave_application_id)->value('state'));
    }

    // ----------------------------------------------------------- the other templates

    public function test_short_leave_form_posts_hr_figures_and_hides_a_sick_reason_without_permission(): void
    {
        $e = $this->emp();
        $form = $this->newForm('short_leave', $e, ['kind' => 'sick', 'start_date' => '2030-05-06', 'end_date' => '2030-05-07', 'reason' => 'Private medical detail']);
        // The sick policy asks for a certificate: the leave service's error is surfaced as an attachment error.
        $this->assertField('attachments', fn () => $this->submit($form));
        $this->svc()->attach($this->company->id, $this->company, $form, 'medical_certificate', UploadedFile::fake()->create('cert.pdf', 20, 'application/pdf'));
        $form = $this->submit($form);
        $this->assertNotNull(HrLeaveDetail::forCompany($this->company->id)->where('leave_application_id', $form->leave_application_id)->value('medical_certificate_path'));

        // The reason shows "Hidden" for a user without view-hra-sensitive-data (print data and show page).
        $template = $this->template('short_leave');
        $version = HrFormTemplateVersion::find($form->template_version_id);
        $pdf = app(FormPdfService::class);
        $masked = $pdf->viewData($this->company->id, $form, $template, $version, true);
        $request = collect($masked['sections'])->firstWhere('key', 'request');
        $reason = collect($request['fields'])->firstWhere('key', 'reason');
        $this->assertTrue($reason['hidden']);
        $this->assertSame('Hidden', $reason['value_en']);
        $this->assertStringNotContainsString('Private medical detail', json_encode($masked));
        $open = $pdf->viewData($this->company->id, $form, $template, $version, false);
        $this->assertStringContainsString('Private medical detail', json_encode($open));

        $staff = $this->staff($this->company, ['view-hra-forms']);
        $this->signIn($staff);
        $props = $this->inertia(route('hra.forms.show', $form->id))->assertOk()->json('props');
        $this->assertTrue($props['reason_hidden']);
        $this->assertNull($props['data']['request']['reason']);
        $this->signIn($this->company);

        $this->approveAll($form, ['hr_manager' => ['hr_paid_days' => 1, 'hr_unpaid_days' => 1]]);
        $detail = HrLeaveDetail::forCompany($this->company->id)->where('leave_application_id', $form->leave_application_id)->firstOrFail();
        $this->assertSame('approved', $detail->state);
        $this->assertEquals(1.0, (float) $detail->hr_paid_days);
        $this->assertEquals(1.0, (float) $detail->hr_unpaid_days);

        // Approver comments of a sick form are hidden too (timeline on screen, decisions in the PDF) without view-hra-sensitive-data.
        $form = $form->fresh();
        $commentsOf = fn (array $tl) => collect($tl['rounds'])->flatMap(fn ($r) => $r['steps'])->pluck('comment')->filter()->unique()->values()->all();
        $this->signIn($staff);
        $hidden = $this->inertia(route('hra.forms.show', $form->id))->assertOk()->json('props.timeline');
        $this->assertSame(['Hidden'], $commentsOf($hidden));
        $this->assertSame(['Hidden'], collect($hidden['actions'])->pluck('comment')->filter()->unique()->values()->all());
        $this->signIn($this->company);
        $open = $this->inertia(route('hra.forms.show', $form->id))->assertOk()->json('props.timeline');
        $this->assertSame(['ok'], $commentsOf($open));
        $this->assertSame(['Hidden'], collect($pdf->viewData($this->company->id, $form, $template, $version, true)['decisions'])->pluck('comment')->unique()->values()->all());
        $this->assertSame(['ok'], collect($pdf->viewData($this->company->id, $form, $template, $version, false)['decisions'])->pluck('comment')->unique()->values()->all());
    }

    public function test_bulk_download_with_no_matching_form_returns_a_message_not_an_empty_file(): void
    {
        $this->postJson(route('hra.forms.bulk'), ['format' => 'zip', 'date_from' => '2001-01-01', 'date_to' => '2001-01-02'])
            ->assertStatus(422)->assertJsonValidationErrors('forms');
    }

    public function test_joining_form_posts_status_and_joining_date(): void
    {
        $e = $this->emp(null, ['date_of_joining' => null], ['status' => 'working']);
        HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $e->id)->update(['status' => 'transferred']);
        $form = $this->submit($this->newForm('joining', $e, ['declaration' => true]));
        $signed = $this->approveAll($form, ['hr_officer' => ['joining_date' => '2030-02-01']]);
        $this->assertSame(['hr_officer', 'superior', 'dept_head', 'accounts', 'hr_supervisor', 'hr_manager', 'gm'], $signed);
        $this->assertSame('approved', $form->fresh()->status);
        $this->assertSame('working', HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $e->id)->value('status'));
        $this->assertSame('2030-02-01', Employee::find($e->id)->date_of_joining->format('Y-m-d'));
        // The enclosures checklist was filled and saved on the HR officer section.
        $this->assertCount(9, $form->fresh()->data['hr_officer']['items']);
    }

    public function test_loan_form_includes_the_gm_only_above_the_threshold_and_keeps_the_approved_amount(): void
    {
        $e = $this->emp();
        // Release 4: one open loan at a time is a company setting (default on); this test submits three loans for one employee.
        \Workdo\HrAdvanced\Services\Money\MoneySettings::save($this->company->id, ['loan_one_open_at_a_time' => false]);
        $small = $this->submit($this->newForm('loan', $e, ['loan_reason' => 'Family', 'loan_amount' => 3000, 'monthly_installment' => 300, 'consent' => true]));
        $this->assertSame(['hr_officer', 'accounts', 'hr_manager'], $this->approveAll($small, ['hr_manager' => ['approved_amount' => 2500]]));
        $this->assertEquals(2500.0, (float) $small->fresh()->data['result']['approved_amount']);

        $big = $this->submit($this->newForm('loan', $e, ['loan_reason' => 'House', 'loan_amount' => 9000, 'monthly_installment' => 500, 'consent' => true]));
        $this->assertSame(['hr_officer', 'accounts', 'hr_manager', 'gm'], $this->approveAll($big, ['hr_manager' => ['approved_amount' => 8000], 'gm' => ['approved_amount' => 7000]]));
        $this->assertEquals(7000.0, (float) $big->fresh()->data['result']['approved_amount']);

        // The approved amount cannot exceed the amount asked for; required fields are enforced for the step.
        $third = $this->submit($this->newForm('loan', $e, ['loan_reason' => 'Car', 'loan_amount' => 1000, 'monthly_installment' => 100, 'consent' => true]));
        $this->svc()->act($this->company->id, $this->company, $third, $this->pendingStep($third)->id, 'approve', ['data' => []] + $this->sig());
        $this->svc()->act($this->company->id, $this->company, $third, $this->pendingStep($third)->id, 'approve', ['data' => []] + $this->sig());
        $step = $this->pendingStep($third);
        $this->assertSame('hr_manager', $step->form_section);
        $this->assertField('data.approved_amount', fn () => $this->svc()->act($this->company->id, $this->company, $third, $step->id, 'approve', ['data' => []] + $this->sig()));
        $this->assertField('data.approved_amount', fn () => $this->svc()->act($this->company->id, $this->company, $third, $step->id, 'approve', ['data' => ['approved_amount' => 5000]] + $this->sig()));
    }

    public function test_handover_rejoin_cancellation_and_clearance_forms_post_their_results(): void
    {
        $e = $this->emp();
        $cover = $this->emp();
        // Annual leave (approved through its form) to hand over and re-join from.
        $leaveForm = $this->submit($this->annualForm($e, $cover, ['start_date' => '2030-01-07', 'end_date' => '2030-01-09']));
        $this->approveAll($leaveForm, ['hr_officer' => ['eligible_paid_days' => 3]]);
        $leaveId = $leaveForm->fresh()->leave_application_id;
        $detail = HrLeaveDetail::forCompany($this->company->id)->where('leave_application_id', $leaveId)->firstOrFail();
        $this->assertNull($detail->handover_confirmed_at);

        // Handover form: the linked leave's handover is confirmed at the end.
        $handover = $this->submit($this->newForm('handover', $e, ['leave_application_id' => $leaveId, 'handed_over_to_employee_id' => $cover->id]));
        $done = $this->approveAll($handover);
        $this->assertEqualsCanonicalizing(['dept_head', 'it_vehicle', 'accounts', 'hr_supervisor'], $done);
        $this->assertSame('approved', $handover->fresh()->status);
        $this->assertNotNull($detail->fresh()->handover_confirmed_at);
        // A second handover form for the same leave is refused.
        $dup2 = $this->newForm('handover', $e, ['leave_application_id' => $leaveId, 'handed_over_to_employee_id' => $cover->id]);
        $this->assertField('data.request.leave_application_id', fn () => $this->submit($dup2));

        // Re-joining: must be the right kind, not in the future, and the return updates the leave and the status.
        $this->assertField('data.request.actual_return_date', fn () => $this->submit($this->newForm('rejoin_annual', $e, ['leave_application_id' => $leaveId, 'actual_return_date' => now()->addDays(3)->format('Y-m-d')])));
        $wrong = $this->newForm('rejoin_short', $e, ['leave_application_id' => $leaveId, 'actual_return_date' => '2030-01-10']);
        $this->assertField('data.request.leave_application_id', fn () => $this->submit($wrong));
        // The leave is in 2030, so the return date cannot be today: the leave start is after it.
        $early = $this->newForm('rejoin_annual', $e, ['leave_application_id' => $leaveId, 'actual_return_date' => now()->format('Y-m-d')]);
        $this->assertField('data.request.actual_return_date', fn () => $this->submit($early));

        // A leave in the past, approved through its form, can be re-joined through the form.
        $pastForm = $this->newForm('emergency_leave', $e, ['kind' => 'unpaid', 'start_date' => '2025-01-05', 'end_date' => '2025-01-07', 'ticket_option' => 'not_required', 'undertaking_accepted' => true]);
        $pastForm = $this->submit($pastForm);
        $this->approveAll($pastForm);
        $pastLeave = $pastForm->fresh()->leave_application_id;
        $this->assertSame('approved', HrLeaveDetail::forCompany($this->company->id)->where('leave_application_id', $pastLeave)->value('state'));
        $rejoin = $this->submit($this->newForm('rejoin_short', $e, ['leave_application_id' => $pastLeave, 'actual_return_date' => '2025-01-10']));
        // Delay (4 days: 8, 9, 10 - one counted day is the return day) needs a treatment chosen by the HR supervisor step.
        $stepsDone = [];
        while (HrApprovalRequest::forCompany($this->company->id)->find($rejoin->approval_request_id)->status === 'pending') {
            $step = $this->pendingStep($rejoin);
            if ($step->form_section === 'hr_supervisor') {
                $this->assertField('data.delay_treatment', fn () => $this->svc()->act($this->company->id, $this->company, $rejoin, $step->id, 'approve', ['data' => []] + $this->sig()));
            }
            $this->svc()->act($this->company->id, $this->company, $rejoin, $step->id, 'approve', ['data' => $this->sectionInput($rejoin, $step, ['hr_supervisor' => ['delay_treatment' => 'unpaid']])] + $this->sig());
            $stepsDone[] = $step->form_section;
        }
        $this->assertSame('approved', $rejoin->fresh()->status);
        $back = HrLeaveDetail::forCompany($this->company->id)->where('leave_application_id', $pastLeave)->firstOrFail();
        $this->assertSame('ended', $back->state);
        $this->assertSame('2025-01-10', $back->actual_return_date->format('Y-m-d'));
        $this->assertGreaterThan(0, (float) $back->delay_days);
        $this->assertSame('unpaid', $back->delay_treatment);
        $this->assertSame(1, DB::table('hra_payroll_items')->where('created_by', $this->company->id)->where('leave_application_id', $pastLeave)->where('kind', 'delay_days')->count());
        $this->assertContains('hr_supervisor', $stepsDone);

        // Contract cancellation: profile status under cancellation.
        $cc = $this->submit($this->newForm('contract_cancellation', $e, ['last_working_day' => '2030-05-31', 'cancellation_type' => 'resignation', 'rp_status' => 'change_employer', 'reason' => 'New job']));
        $this->assertSame(['dept_head', 'hr_supervisor', 'hr_manager', 'gm'], $this->approveAll($cc));
        $this->assertSame('under_cancellation', HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $e->id)->value('status'));
        $this->assertField('data.request.cancellation_type', fn () => $this->svc()->updateRequest($this->company->id, $this->company, $this->newForm('contract_cancellation', $e), ['cancellation_type' => 'quit']));

        // Exit clearance: four parallel checklists in one position, with statuses, notes and values; filed only.
        $ex = $this->submit($this->newForm('exit_clearance', $this->emp(), ['last_working_day' => '2030-06-30', 'employment_status' => 'termination']));
        $steps = HrApprovalRequestStep::forCompany($this->company->id)->where('approval_request_id', $ex->approval_request_id)->where('status', 'pending')->count();
        $this->assertSame(4, $steps);
        $this->assertCount(4, $this->approveAll($ex));
        $data = $ex->fresh()->data;
        $this->assertSame('returned_yes', $data['dept_head']['items']['keys']['status']);
        $this->assertEquals(10.0, $data['accounts']['items']['loan']['value']);
        $this->assertSame('approved', $ex->fresh()->status);
        // An invalid clearance status is refused.
        $ex2 = $this->submit($this->newForm('exit_clearance', $this->emp(), ['last_working_day' => '2030-06-30', 'employment_status' => 'death']));
        $this->assertField('data.items.keys', fn () => $this->svc()->act($this->company->id, $this->company, $ex2, $this->pendingStep($ex2)->id, 'approve', ['data' => ['items' => ['keys' => ['status' => 'lost']]]] + $this->sig()));
    }

    // ----------------------------------------------------------- delegation, stored signature, one tap

    public function test_delegate_acts_on_behalf_and_the_signature_records_it(): void
    {
        $form = $this->submit($this->annualForm($this->emp(), $this->emp()));
        $delegate = $this->staff($this->company, []);
        $step = $this->pendingStep($form);
        // Not an approver yet: refused (403 class).
        try {
            $this->svc()->act($this->company->id, $delegate, $form, $step->id, 'approve', ['data' => []] + $this->sig());
            $this->fail('a non-approver must be refused');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertSame('pending', HrApprovalRequestStep::find($step->id)->status);
        }
        HrApprovalDelegation::createForCompany($this->company->id, ['user_id' => $this->company->id, 'delegate_user_id' => $delegate->id, 'starts_on' => now()->toDateString(), 'ends_on' => now()->toDateString(), 'reason' => 'away', 'is_active' => true]);
        $this->svc()->act($this->company->id, $delegate, $form, $step->id, 'approve', ['data' => []] + $this->sig());
        $sig = HrSignature::forCompany($this->company->id)->where('form_request_id', $form->id)->where('section', 'superior')->firstOrFail();
        $this->assertSame($delegate->id, $sig->signer_user_id);
        $this->assertSame($this->company->id, $sig->on_behalf_of_user_id);
        $this->assertSame($this->company->id, HrApprovalRequestStep::find($step->id)->on_behalf_of_user_id);
    }

    public function test_stored_signature_one_tap_approval(): void
    {
        $form = $this->submit($this->annualForm($this->emp(), $this->emp()));
        $step = $this->pendingStep($form);
        $this->assertField('signature_data', fn () => $this->svc()->act($this->company->id, $this->company, $form, $step->id, 'approve', ['use_stored_signature' => 1]));

        $sigs = app(SignatureService::class);
        $this->post(route('hra.forms.signature.save'), ['signature_data' => $this->png()])->assertSessionHasNoErrors();
        $stored = $sigs->stored($this->company, $this->company->id);
        $this->assertNotNull($stored);
        $this->assertSame(1, \Workdo\HrAdvanced\Models\HrUserSignature::forCompany($this->company->id)->where('user_id', $this->company->id)->count());
        $this->get(route('hra.forms.signature.image'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $props = $this->inertia(route('hra.forms.signature'))->assertOk()->json('props');
        $this->assertTrue($props['signature']['has_signature']);

        // The inbox posts {request_step_id, action=approve, use_stored_signature=1} to the summary's act_url.
        $summary = app(ApprovalEngine::class)->summary(HrApprovalRequest::forCompany($this->company->id)->find($form->approval_request_id));
        $this->assertSame(route('hra.forms.act', $form->id), $summary['act_url']);
        $this->assertTrue($summary['requires_signature']);
        $this->assertSame($form->number, $summary['number']);
        $this->postJson($summary['act_url'], ['request_step_id' => $step->id, 'action' => 'approve', 'use_stored_signature' => 1])
            ->assertOk()->assertJson(['ok' => true, 'form_status' => 'in_approval']);
        $sig = HrSignature::forCompany($this->company->id)->where('form_request_id', $form->id)->where('section', 'superior')->firstOrFail();
        $this->assertSame('stored', $sig->method);
        // The form keeps its own copy: replacing the stored one later changes nothing already signed.
        $before = $sig->image_sha256;
        $this->post(route('hra.forms.signature.save'), ['signature_data' => $this->png()]);
        $this->assertSame($before, $sig->fresh()->image_sha256);
        $this->delete(route('hra.forms.signature.destroy'))->assertSessionHasNoErrors();
        $this->assertNull($sigs->stored($this->company, $this->company->id));
        Storage::disk('local')->assertExists($sig->image_path);
        // Bad images are rejected.
        $this->post(route('hra.forms.signature.save'), ['signature_data' => 'data:image/png;base64,AAAA'])->assertSessionHasErrors('signature_data');
    }

    public function test_signatures_and_events_are_immutable(): void
    {
        $form = $this->submit($this->annualForm($this->emp(), $this->emp()));
        $sig = HrSignature::forCompany($this->company->id)->where('form_request_id', $form->id)->firstOrFail();
        try {
            $sig->forceFill(['signer_name' => 'Someone else'])->save();
            $this->fail('signature data must not change');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
        try {
            $sig->delete();
            $this->fail('signatures cannot be deleted');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
        $sig = $sig->fresh();
        $sig->forceFill(['voided_at' => now()])->save();
        $this->assertNotNull($sig->fresh()->voided_at);
        $event = HrFormEvent::forCompany($this->company->id)->where('form_request_id', $form->id)->firstOrFail();
        $this->expectException(\LogicException::class);
        $event->forceFill(['action' => 'view'])->save();
    }

    // ----------------------------------------------------------- template revisions

    public function test_old_requests_keep_their_template_revision_after_a_new_one_is_published(): void
    {
        $e = $this->emp();
        $old = $this->newForm('loan', $e, ['loan_amount' => 100]);
        $template = $this->template('loan');
        $v1 = HrFormTemplateVersion::forCompany($this->company->id)->findOrFail($template->current_version_id);
        $this->assertSame($v1->id, $old->template_version_id);

        $service = app(FormTemplateService::class);
        $draft = $service->saveDraft($this->company->id, $this->company, $template, [
            'format_no' => 'LN-77', 'issue_date' => '2031-01-01', 'revision_date' => '2031-01-01', 'format_confirmed' => true,
            'conditions_en' => 'New conditions', 'distribution' => ['to' => [['en' => 'Finance', 'ar' => 'المالية']], 'cc' => []],
            'sections' => [['key' => 'request', 'title_en' => 'Loan details', 'fields' => [['key' => 'loan_amount', 'label_en' => 'Amount requested', 'label_ar' => 'المبلغ المطلوب']]]],
        ]);
        $this->assertSame(2, $draft->revision);
        $this->assertSame('draft', $draft->status);
        // The draft is reused by a second save; the published revision is unchanged.
        $again = $service->saveDraft($this->company->id, $this->company, $template, ['conditions_en' => 'Newer conditions']);
        $this->assertSame($draft->id, $again->id);
        $this->assertNull(HrFormTemplateVersion::find($v1->id)->conditions_en);
        $this->assertSame('HR-F-09', HrFormTemplateVersion::find($v1->id)->format_no);
        $this->assertTrue(HrFormTemplateVersion::find($v1->id)->format_is_placeholder);

        $service->publish($this->company->id, $this->company, $template);
        $template = $template->fresh();
        $this->assertSame($draft->id, $template->current_version_id);
        $published = HrFormTemplateVersion::find($draft->id);
        $this->assertFalse($published->format_is_placeholder);
        $this->assertSame('LN-77', $published->format_no);

        $new = $this->newForm('loan', $e);
        $this->assertSame($draft->id, $new->template_version_id);
        $this->assertSame($v1->id, $old->fresh()->template_version_id);
        // The old request still prints its own revision's format box and labels.
        $pdf = app(FormPdfService::class);
        $oldData = $pdf->viewData($this->company->id, $old->fresh(), $template, HrFormTemplateVersion::find($old->template_version_id), false);
        $this->assertSame('HR-F-09', $oldData['format']['format_no']);
        $this->assertSame(1, $oldData['format']['revision']);
        $newData = $pdf->viewData($this->company->id, $new, $template, $published, false);
        $this->assertSame('LN-77', $newData['format']['format_no']);
        $this->assertSame(2, $newData['format']['revision']);

        // A published revision is immutable, and a version used by a form cannot be deleted.
        try {
            $published->forceFill(['format_no' => 'X'])->save();
            $this->fail('published revisions are immutable');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
        // (The database cascades only for a company delete; the app refuses to delete a published revision.)
        try {
            HrFormTemplateVersion::findOrFail($v1->id)->delete();
            $this->fail('a revision used by a form cannot be deleted');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
    }

    public function test_designer_keeps_posting_checklist_items_and_allows_other_edits(): void
    {
        $service = app(FormTemplateService::class);
        $template = $this->template('rejoin_annual');
        $draft = $service->draftFor($this->company->id, $template, $this->company);
        $section = FormSchema::section($draft->schema, 'it_vehicle');
        // Removing an item the posting reads fails; renaming and adding is fine.
        $this->assertField('sections.0.items', fn () => $service->saveDraft($this->company->id, $this->company, $template, ['sections' => [['key' => 'it_vehicle', 'items' => [['key' => 'laptop', 'label_en' => 'Laptop']]]]]));
        $saved = $service->saveDraft($this->company->id, $this->company, $template, ['sections' => [['key' => 'it_vehicle', 'items' => [
            ['key' => 'laptop', 'label_en' => 'Laptop and charger', 'label_ar' => 'حاسوب'], ['key' => 'sim', 'label_en' => 'SIM'], ['label_en' => 'Headset', 'label_ar' => 'سماعة'],
        ]]]]);
        $items = collect(FormSchema::section($saved->schema, 'it_vehicle')['items']);
        $this->assertSame(['laptop', 'sim'], $items->pluck('key')->take(2)->all());
        $this->assertStringStartsWith('custom_', $items->last()['key']);
        $this->assertSame('Laptop and charger', $items->first()['label_en']);
        // Field keys and sections are not editable: unknown keys are refused, existing field definitions stay.
        $this->assertField('sections.0.key', fn () => $service->saveDraft($this->company->id, $this->company, $template, ['sections' => [['key' => 'made_up', 'title_en' => 'x']]]));
        $this->assertSame('date', collect(FormSchema::section($saved->schema, 'request')['fields'])->firstWhere('key', 'actual_return_date')['type']);
        // Publishing needs a format number.
        $service->saveDraft($this->company->id, $this->company, $template, ['format_no' => '']);
        $this->assertField('format_no', fn () => $service->publish($this->company->id, $this->company, $template));
    }

    // ----------------------------------------------------------- print, PDF, bulk

    public function test_print_data_masks_sensitive_values_and_is_bilingual(): void
    {
        $e = $this->emp(null, ['basic_salary' => 4321, 'qid_number' => '29012345678']);
        $form = $this->submit($this->newForm('loan', $e, ['loan_reason' => 'Family', 'loan_amount' => 3000, 'monthly_installment' => 300, 'consent' => true]));
        $template = $this->template('loan');
        $version = HrFormTemplateVersion::find($form->template_version_id);
        $pdf = app(FormPdfService::class);

        $masked = json_encode($pdf->viewData($this->company->id, $form, $template, $version, true));
        $this->assertStringNotContainsString('29012345678', $masked);
        $this->assertStringContainsString('****', $masked);
        $open = $pdf->viewData($this->company->id, $form, $template, $version, false);
        $this->assertStringContainsString('29012345678', json_encode($open));
        $employee = collect($open['sections'])->firstWhere('key', 'employee');
        $salary = collect($employee['fields'])->firstWhere('key', 'basic_salary');
        $this->assertSame('4,321', $salary['value_en']);
        $this->assertSame('Monthly basic salary', $salary['label_en']);
        $this->assertSame('الراتب الشهري الأساسي', $salary['label_ar']);
        $this->assertSame($form->number, $open['number']);
        $this->assertSame(route('hra.forms.show', $form->id), $open['qr_url']);

        // The Blade view carries the page numbering, the QR code, both languages and escapes values.
        $form2 = $this->newForm('loan', $e, ['loan_reason' => '<script>alert(1)</script>']);
        $html = view('hr-advanced::forms.pdf', ['d' => $pdf->viewData($this->company->id, $form2, $template, $version, false)])->render();
        $this->assertStringContainsString('{PAGENO}', $html);
        $this->assertStringContainsString('{nbpg}', $html);
        $this->assertStringContainsString('<img src="data:image/svg+xml;base64,', $html);
        $this->assertStringContainsString('نموذج طلب قرض', $html);
        $this->assertStringContainsString('Loan request form', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_pdf_renders_with_qr_page_numbers_and_a_conditions_page(): void
    {
        if (!$this->mpdfAvailable()) {
            $this->markTestSkipped('mPDF is not autoloadable yet (composer dump-autoload).');
        }
        $e = $this->emp();
        $form = $this->submit($this->annualForm($e, $this->emp()));
        $bytes = app(FormPdfService::class)->pdf($this->company->id, $form, $this->template('annual_leave'), HrFormTemplateVersion::find($form->template_version_id), false);
        $this->assertStringStartsWith('%PDF', $bytes);
        $this->assertGreaterThan(5000, strlen($bytes));
        $this->assertGreaterThanOrEqual(2, preg_match_all('/\/Type\s*\/Page[^s]/', $bytes), 'form page + conditions page');

        // The PDF route: attachment, nosniff, no store, and a download event.
        $response = $this->get(route('hra.forms.pdf', $form->id));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertTrue(HrFormEvent::forCompany($this->company->id)->where('form_request_id', $form->id)->where('action', 'download')->exists());
    }

    public function test_blank_print_has_no_values_and_is_logged(): void
    {
        $e = $this->emp(null, ['qid_number' => '29012345678']);
        $pdf = app(FormPdfService::class);
        foreach (HrFormTemplate::forCompany($this->company->id)->get() as $template) {
            $data = $pdf->viewData($this->company->id, null, $template, HrFormTemplateVersion::find($template->current_version_id), false, true);
            $this->assertTrue($data['blank']);
            $this->assertNull($data['number']);
            $this->assertNull($data['qr_url']);
            foreach ($data['sections'] as $section) {
                $this->assertNull($section['signature']);
                foreach ($section['fields'] as $field) {
                    $this->assertSame('', $field['value_en'], $template->code . '.' . $field['key']);
                }
                foreach ($section['items'] as $item) {
                    $this->assertNull($item['status']);
                }
            }
        }
        $props = $this->inertia(route('hra.forms.blank.print', 'annual_leave'))->assertOk()->json('props');
        $this->assertTrue($props['blank']);
        $this->assertSame('HrAdvanced/Forms/Print', $this->inertia(route('hra.forms.blank.print', 'annual_leave'))->json('component'));
        $this->assertTrue(HrFormEvent::forCompany($this->company->id)->where('action', 'blank_print')->whereNull('form_request_id')->exists());
        // A real form can be printed blank too (?blank=1), with no employee values.
        $form = $this->newForm('loan', $e);
        $blank = $this->inertia(route('hra.forms.print', $form->id) . '?blank=1')->assertOk()->json('props');
        $this->assertTrue($blank['blank']);
        $this->assertStringNotContainsString('29012345678', json_encode($blank['print']));
        $normal = $this->inertia(route('hra.forms.print', $form->id))->assertOk()->json('props');
        $this->assertFalse($normal['blank']);
        $this->assertSame($form->number, $normal['print']['number']);
        if ($this->mpdfAvailable()) {
            $this->assertStringStartsWith('%PDF', $this->get(route('hra.forms.blank.pdf', 'loan'))->assertOk()->getContent());
        }
    }

    public function test_bulk_download_as_zip_and_merged_pdf(): void
    {
        if (!$this->mpdfAvailable()) {
            $this->markTestSkipped('mPDF is not autoloadable yet (composer dump-autoload).');
        }
        $e = $this->emp();
        $a = $this->submit($this->newForm('loan', $e, ['loan_reason' => 'A', 'loan_amount' => 100, 'monthly_installment' => 10, 'consent' => true]));
        $b = $this->submit($this->newForm('loan', $e, ['loan_reason' => 'B', 'loan_amount' => 200, 'monthly_installment' => 20, 'consent' => true]));
        $this->newForm('loan', $e, ['loan_reason' => 'draft stays out']);

        $zipResponse = $this->post(route('hra.forms.bulk'), ['employee_id' => $e->id, 'format' => 'zip']);
        $zipResponse->assertOk();
        $file = $zipResponse->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($file));
        $this->assertSame(2, $zip->numFiles);
        $names = [$zip->getNameIndex(0), $zip->getNameIndex(1)];
        sort($names);
        $this->assertSame([preg_replace('/[^A-Za-z0-9-]/', '', $a->number) . '.pdf', preg_replace('/[^A-Za-z0-9-]/', '', $b->number) . '.pdf'], $names);
        $this->assertStringStartsWith('%PDF', (string) $zip->getFromIndex(0));
        $zip->close();

        $merged = $this->post(route('hra.forms.bulk'), ['employee_id' => $e->id, 'format' => 'pdf']);
        $merged->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', file_get_contents($merged->baseResponse->getFile()->getPathname()));
        $this->assertTrue(HrFormEvent::forCompany($this->company->id)->where('action', 'bulk_download')->exists());

        // Limits: at most 50, something must match, a filter is required.
        $this->post(route('hra.forms.bulk'), [])->assertSessionHasErrors('employee_id');
        $this->post(route('hra.forms.bulk'), ['employee_id' => $this->emp()->id])->assertSessionHasErrors('forms');
        $many = collect(range(1, 51))->map(fn ($i) => $a)->all();
        $this->expectException(ValidationException::class);
        app(FormPdfService::class)->bulk($this->company->id, collect($many), false, 'zip');
    }

    // ----------------------------------------------------------- permissions and tenants

    public function test_permissions_and_visibility(): void
    {
        $e = $this->emp();
        $form = $this->submit($this->annualForm($e, $this->emp()));

        $nobody = $this->staff($this->company, []);
        $this->signIn($nobody);
        $this->get(route('hra.forms.show', $form->id))->assertNotFound();
        $this->get(route('hra.forms.create'))->assertSessionHas('error');
        $this->post(route('hra.forms.bulk'), ['employee_id' => $e->id])->assertSessionHas('error');
        $this->get(route('hra.forms.templates.index'))->assertSessionHas('error');
        $this->get(route('hra.forms.pdf', $form->id))->assertNotFound();
        $this->assertSame(0, $this->inertia(route('hra.forms.index'))->assertOk()->json('props.rows.total'));

        // view-hra-forms sees it; downloading in bulk still needs download-hra-forms.
        $viewer = $this->staff($this->company, ['view-hra-forms']);
        $this->signIn($viewer);
        $this->get(route('hra.forms.show', $form->id))->assertOk();
        $this->assertSame(1, $this->inertia(route('hra.forms.index'))->json('props.rows.total'));
        $this->post(route('hra.forms.bulk'), ['employee_id' => $e->id])->assertSessionHas('error');
        $this->get(route('hra.forms.templates.edit', $this->template('loan')->id))->assertSessionHas('error');
        $this->put(route('hra.forms.templates.update', $this->template('loan')->id), ['format_no' => 'Z'])->assertSessionHas('error');
        $this->post(route('hra.forms.cancel', $form->id), ['reason' => 'x'])->assertSessionHas('error');
        $this->assertSame('submitted', $form->fresh()->status);

        // The employee themself (own user) sees and prints their form; a stranger cannot.
        $own = $this->emp();
        $ownUser = User::find($own->user_id);
        $ownUser->forceFill(['email_verified_at' => now(), 'is_enable_login' => 1])->save();
        $ownUser->givePermissionTo('request-own-hra-forms');
        $this->signIn($ownUser->fresh());
        $created = $this->postJson(route('hra.forms.store'), ['template' => 'loan', 'data' => ['request' => ['loan_amount' => 500]]])->assertStatus(201)->json();
        $this->assertSame($own->id, HrFormRequest::find($created['id'])->employee_id);
        $this->postJson(route('hra.forms.store'), ['template' => 'loan', 'employee_id' => $e->id])->assertForbidden();
        $this->get(route('hra.forms.show', $created['id']))->assertOk();
        $this->get(route('hra.forms.show', $form->id))->assertNotFound();
        $this->get(route('hra.forms.lookup', ['template' => 'loan', 'employee_id' => $e->id]))->assertForbidden();
        $lookup = $this->getJson(route('hra.forms.lookup', ['template' => 'loan', 'employee_id' => $own->id]))->assertOk()->json();
        $this->assertArrayHasKey('lookup', $lookup);
        $this->assertStringStartsWith('****', (string) ($lookup['lookup']['basic_salary'] ?? '****'));

        // Approvers see only the forms they are assigned: a delegate/assignee user is added to the chain by the fallback (company owner).
        $this->signIn($this->company);
        $this->get(route('hra.forms.show', $form->id))->assertOk();
    }

    public function test_tenant_isolation(): void
    {
        $e = $this->emp();
        $form = $this->submit($this->annualForm($e, $this->emp()));
        $foreignEmployee = $this->emp($this->other);
        $this->signIn($this->other);
        $this->get(route('hra.forms.show', $form->id))->assertNotFound();
        $this->get(route('hra.forms.print', $form->id))->assertNotFound();
        $this->get(route('hra.forms.pdf', $form->id))->assertNotFound();
        $this->post(route('hra.forms.act', $form->id), ['request_step_id' => 1, 'action' => 'approve', 'use_stored_signature' => 1])->assertNotFound();
        $this->post(route('hra.forms.cancel', $form->id), ['reason' => 'x'])->assertNotFound();
        $this->get(route('hra.forms.templates.edit', $this->template('loan')->id))->assertNotFound();
        $this->put(route('hra.forms.templates.update', $this->template('loan')->id), ['format_no' => 'Z'])->assertNotFound();
        $this->get(route('hra.forms.blank.print', 'loan'))->assertOk();
        $this->assertSame(0, $this->inertia(route('hra.forms.index'))->json('props.rows.total'));
        // The other company cannot use this company's employee or its signature images.
        $this->postJson(route('hra.forms.store'), ['template' => 'loan', 'employee_id' => $e->id])->assertStatus(422);
        $sig = HrSignature::forCompany($this->company->id)->where('form_request_id', $form->id)->firstOrFail();
        $this->get(route('hra.forms.signatures.image', [$form->id, $sig->id]))->assertNotFound();
        // Own company works.
        $own = $this->postJson(route('hra.forms.store'), ['template' => 'loan', 'employee_id' => $foreignEmployee->id])->assertStatus(201)->json();
        $this->assertSame($this->other->id, HrFormRequest::find($own['id'])->created_by);
        $this->assertNotSame($form->number, $own['number'] . 'x');
        // Another company's form in the bulk filter stays out.
        $this->post(route('hra.forms.bulk'), ['ids' => [$form->id]])->assertSessionHasErrors('forms');
    }

    public function test_attachments_are_private_and_certificates_need_sensitive_access(): void
    {
        $form = $this->newForm('short_leave', $this->emp(), ['kind' => 'local', 'start_date' => '2030-05-06', 'end_date' => '2030-05-06']);
        $this->post(route('hra.forms.attach', $form->id), ['section' => 'medical_certificate', 'file' => UploadedFile::fake()->create('note.exe', 10, 'application/octet-stream')])->assertSessionHasErrors('file');
        $this->post(route('hra.forms.attach', $form->id), ['section' => 'medical_certificate', 'file' => UploadedFile::fake()->create('note.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
        $attachment = \Workdo\HrAdvanced\Models\HrFormAttachment::forCompany($this->company->id)->where('form_request_id', $form->id)->firstOrFail();
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertStringContainsString('hr-advanced/' . $this->company->id . '/forms/' . $form->id, $attachment->path);
        $this->get(route('hra.forms.attachment', [$form->id, $attachment->id]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $viewer = $this->staff($this->company, ['view-hra-forms']);
        $this->signIn($viewer);
        $this->get(route('hra.forms.attachment', [$form->id, $attachment->id]))->assertSessionHas('error');
        // Scans need manage-hra-forms.
        $this->signIn($this->company);
        $this->post(route('hra.forms.attach', $form->id), ['section' => 'scan', 'file' => UploadedFile::fake()->create('scan.png', 10, 'image/png')])->assertSessionHasNoErrors();
        $this->signIn($viewer);
        $this->post(route('hra.forms.attach', $form->id), ['section' => 'scan', 'file' => UploadedFile::fake()->create('scan2.png', 10, 'image/png')])->assertSessionHas('error');
    }

    public function test_show_props_follow_the_documented_contract(): void
    {
        $e = $this->emp();
        $form = $this->submit($this->annualForm($e, $this->emp()));
        $props = $this->inertia(route('hra.forms.show', $form->id))->assertOk()->json('props');
        foreach (['form', 'version', 'schema', 'data', 'reason_hidden', 'lookup', 'leave', 'signatures', 'locked_sections', 'attachments', 'timeline', 'viewer', 'options'] as $key) {
            $this->assertArrayHasKey($key, $props, $key);
        }
        $this->assertSame('submitted', $props['form']['status']);
        $this->assertSame(['request'], $props['locked_sections']);
        $this->assertFalse($props['viewer']['can_edit_request']);
        $this->assertTrue($props['viewer']['can_cancel']);
        $this->assertCount(1, $props['viewer']['actionable_steps']);
        $this->assertSame('superior', $props['viewer']['actionable_steps'][0]['form_section']);
        $this->assertSame(['superior'], $props['viewer']['editable_sections']);
        $this->assertTrue($props['viewer']['actionable_steps'][0]['requires_signature']);
        $this->assertSame('request', $props['signatures'][0]['section']);
        $this->assertSame('HR-F-02', $props['version']['format_no']);
        $this->assertCount(1, $props['timeline']['rounds']);
        $this->assertNotNull($props['leave']);
        $this->assertNotEmpty($props['schema']['sections']);

        $index = $this->inertia(route('hra.forms.index'))->assertOk()->json('props');
        $this->assertSame(1, $index['counts']['open']);
        $this->assertCount(11, $index['options']['templates']);
        $create = $this->inertia(route('hra.forms.create'))->assertOk()->json('props');
        $this->assertCount(11, $create['templates']);
        $this->assertSame('request', $create['templates'][0]['request_section']['key']);
        $templates = $this->inertia(route('hra.forms.templates.index'))->assertOk()->json('props.templates');
        $this->assertCount(11, $templates);
        $edit = $this->inertia(route('hra.forms.templates.edit', $templates[0]['id']))->assertOk()->json('props');
        $this->assertNull($edit['draft']);
        $this->assertNotNull($edit['current']);
        // Review pass: lookup preview and the leaves a rejoin form may pick.
        $json = $this->getJson(route('hra.forms.lookup', ['template' => 'rejoin_annual', 'employee_id' => $e->id]))->assertOk()->json();
        $this->assertSame([], $json['leaves']);
        $this->assertArrayHasKey('name', $json['lookup']);
    }

    public function test_the_approval_engine_registers_the_form_subject(): void
    {
        $this->assertTrue(ApprovalEngine::hasSubject('form_request'));
        $this->assertInstanceOf(\Workdo\HrAdvanced\Services\Forms\FormApprovalHandler::class, app(ApprovalEngine::class)->handler('form_request'));
        $this->assertSame(11, HrFormTemplate::forCompany($this->company->id)->count());
        $this->assertInstanceOf(HrLeavePolicy::class, HrLeavePolicy::forCompany($this->company->id)->first());
    }

    public function test_deleting_a_company_removes_its_forms_signatures_and_templates(): void
    {
        // Schema review: RESTRICT on template/version could make the company-delete cascade fail depending on order.
        $e = $this->emp();
        $form = $this->annualForm($e, $this->emp());
        $this->submit($form);
        $this->approveAll($form);
        $this->assertSame('approved', $form->fresh()->status);
        $cid = $this->company->id;
        $this->assertTrue(DB::table('hra_signatures')->where('created_by', $cid)->exists());
        $this->assertTrue(DB::table('hra_form_events')->where('created_by', $cid)->exists());

        // A template with forms on file is never deleted through the app.
        try {
            $this->template('annual_leave')->delete();
            $this->fail('deleting a template with forms must be refused');
        } catch (\LogicException) {
        }

        DB::table('users')->where('id', $cid)->delete();
        foreach (['hra_form_requests', 'hra_form_templates', 'hra_form_template_versions', 'hra_signatures', 'hra_form_events', 'hra_form_sequences', 'hra_approval_requests'] as $table) {
            $this->assertFalse(DB::table($table)->where('created_by', $cid)->exists(), $table . ' rows must cascade with the company');
        }
    }

    public function test_a_section_can_hold_only_one_active_signature_at_database_level(): void
    {
        $form = $this->annualForm($this->emp(), $this->emp());
        $this->submit($form);
        $row = (array) DB::table('hra_signatures')->where('form_request_id', $form->id)->whereNull('voided_at')->first();
        $this->assertNotEmpty($row);
        unset($row['id'], $row['active_key']);
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        DB::table('hra_signatures')->insert($row);
    }

    // ----------------------------------------------------------- security review

    public function test_the_employee_signature_says_employee_only_when_the_employee_signs_for_themself(): void
    {
        $own = $this->emp();
        $ownUser = User::find($own->user_id);
        $ownUser->forceFill(['email_verified_at' => now(), 'is_enable_login' => 1])->save();
        $loan = ['loan_reason' => 'Car', 'loan_amount' => 1000, 'monthly_installment' => 100, 'consent' => true];

        $self = $this->submit($this->newForm('loan', $own, $loan, $ownUser), null, $ownUser);
        $sig = HrSignature::forCompany($this->company->id)->where('form_request_id', $self->id)->where('section', 'request')->firstOrFail();
        $this->assertSame('Employee', $sig->signer_role);
        $this->assertSame($ownUser->name, $sig->signer_name);

        $hr = $this->staff($this->company, ['create-hra-forms']);
        $behalf = $this->submit($this->newForm('loan', $own, $loan, $hr), null, $hr);
        $sig2 = HrSignature::forCompany($this->company->id)->where('form_request_id', $behalf->id)->where('section', 'request')->firstOrFail();
        $this->assertSame('Submitted on behalf of the employee', $sig2->signer_role);
        $this->assertSame($hr->name, $sig2->signer_name);
    }

    public function test_the_hr_user_who_raised_a_form_cannot_approve_it_and_the_step_goes_to_someone_else(): void
    {
        $role = Role::create(['name' => 'hr-role-' . uniqid(), 'label' => 'HR', 'guard_name' => 'web', 'created_by' => $this->company->id]);
        $hr = $this->staff($this->company, ['create-hra-forms', 'view-hra-forms']);
        $colleague = $this->staff($this->company, []);
        $hr->assignRole($role);
        $colleague->assignRole($role);
        $chain = \Workdo\HrAdvanced\Models\HrApprovalChain::forCompany($this->company->id)->where('code', 'loan')->firstOrFail();
        foreach (\Workdo\HrAdvanced\Models\HrApprovalStep::forCompany($this->company->id)->where('chain_id', $chain->id)->where('form_section', 'hr_officer')->get() as $step) {
            $step->forceFill(['approver_type' => 'role', 'role_id' => $role->id])->save();
        }

        $e = $this->emp();
        $form = $this->submit($this->newForm('loan', $e, ['loan_reason' => 'Car', 'loan_amount' => 100, 'monthly_installment' => 10, 'consent' => true], $hr), null, $hr);
        $step = $this->pendingStep($form);
        $this->assertSame('hr_officer', $step->form_section);
        $this->assertSame([$colleague->id], $step->assignee_user_ids);
        $this->assertFalse(app(ApprovalEngine::class)->canAct($hr, $step));
        try {
            $this->svc()->act($this->company->id, $hr, $form, $step->id, 'approve', ['comment' => 'ok', 'data' => $this->sectionInput($form, $step)] + $this->sig());
            $this->fail('The person who raised the form must not approve it');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertNotSame('approved', $form->fresh()->status);
        }
        $this->assertSame('pending', $step->fresh()->status);
        $this->assertTrue(app(ApprovalEngine::class)->canAct($colleague, $step));
    }

    public function test_employee_lists_are_limited_for_users_without_view_or_create_rights(): void
    {
        $dept = \Workdo\Hrm\Models\Department::create(['department_name' => 'Ops', 'created_by' => $this->company->id, 'creator_id' => $this->company->id]);
        $dept2 = \Workdo\Hrm\Models\Department::create(['department_name' => 'Fin', 'created_by' => $this->company->id, 'creator_id' => $this->company->id]);
        $own = $this->emp(null, ['department_id' => $dept->id]);
        $mate = $this->emp(null, ['department_id' => $dept->id]);
        $elsewhere = $this->emp(null, ['department_id' => $dept2->id]);
        $nodept = $this->emp();
        $ownUser = User::find($own->user_id);
        $ownUser->forceFill(['email_verified_at' => now(), 'is_enable_login' => 1])->save();
        $ownUser->givePermissionTo('request-own-hra-forms');

        $this->signIn($ownUser->fresh());
        $create = $this->inertia(route('hra.forms.create'))->assertOk()->json('props.options');
        $this->assertSame([$own->id], array_column($create['employees'], 'id'));
        $candidates = array_column($create['handover_candidates'], 'id');
        $this->assertContains($mate->id, $candidates);
        $this->assertNotContains($elsewhere->id, $candidates);
        $this->assertNotContains($nodept->id, $candidates);

        $form = $this->newForm('loan', $own, ['loan_amount' => 100], $ownUser);
        $show = $this->inertia(route('hra.forms.show', $form->id))->assertOk()->json('props.options.employees');
        $this->assertEqualsCanonicalizing([$own->id, $mate->id], array_column($show, 'id'));

        // An employee without a department gets an empty list, not everybody.
        $lonely = $this->emp();
        $lonelyUser = User::find($lonely->user_id);
        $lonelyUser->forceFill(['email_verified_at' => now(), 'is_enable_login' => 1])->save();
        $lonelyUser->givePermissionTo('request-own-hra-forms');
        $this->signIn($lonelyUser->fresh());
        $this->assertSame([], $this->inertia(route('hra.forms.create'))->assertOk()->json('props.options.handover_candidates'));
        $lonelyForm = $this->newForm('loan', $lonely, ['loan_amount' => 100], $lonelyUser);
        $this->assertSame([], $this->inertia(route('hra.forms.show', $lonelyForm->id))->assertOk()->json('props.options.employees'));

        // view-hra-forms and create-hra-forms still get the full list.
        $viewer = $this->staff($this->company, ['view-hra-forms']);
        $this->signIn($viewer);
        $all = array_column($this->inertia(route('hra.forms.show', $form->id))->assertOk()->json('props.options.employees'), 'id');
        $this->assertContains($elsewhere->id, $all);
        $this->assertContains($nodept->id, $all);
        $creator = $this->staff($this->company, ['create-hra-forms']);
        $this->signIn($creator);
        $handover = array_column($this->inertia(route('hra.forms.create'))->assertOk()->json('props.options.handover_candidates'), 'id');
        $this->assertContains($elsewhere->id, $handover);
    }

    public function test_bulk_download_is_capped_at_50_forms(): void
    {
        $this->assertSame(50, FormPdfService::BULK_MAX);
        $this->post(route('hra.forms.bulk'), ['ids' => range(1, 51), 'format' => 'zip'])->assertSessionHasErrors('ids');
        $form = $this->submit($this->newForm('loan', $this->emp(), ['loan_reason' => 'A', 'loan_amount' => 100, 'monthly_installment' => 10, 'consent' => true]));
        $this->assertField('forms', fn () => app(FormPdfService::class)->bulk($this->company->id, collect(array_fill(0, 51, $form)), false, 'zip'));
    }

    public function test_hrm_leave_status_update_is_refused_while_the_leave_is_in_a_form_approval_chain(): void
    {
        DB::table('add_ons')->insertOrIgnore(['module' => 'Hrm', 'name' => 'HRM', 'monthly_price' => 0, 'yearly_price' => 0, 'package_name' => 'hrm', 'is_enable' => 1, 'for_admin' => 0, 'priority' => 1]);
        DB::table('add_ons')->where('module', 'Hrm')->update(['is_enable' => 1]);
        DB::table('user_active_modules')->insert(['user_id' => $this->company->id, 'module' => 'Hrm', 'created_at' => now(), 'updated_at' => now()]);
        $this->company->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'manage-leave-status', 'guard_name' => 'web'], ['module' => 'leave-applications', 'label' => 'Manage Leave Status', 'add_on' => 'Hrm']));
        $this->actingAs($this->company->fresh());

        $form = $this->submit($this->annualForm($this->emp(), $this->emp()));
        $leaveId = (int) $form->fresh()->leave_application_id;
        $this->assertGreaterThan(0, $leaveId);
        $this->assertSame('pending', DB::table('leave_applications')->where('id', $leaveId)->value('status'));

        $this->assertNotNull(\Workdo\HrAdvanced\Services\LeaveChainGuard::reason($this->company->id, $leaveId));
        $this->assertNull(\Workdo\HrAdvanced\Services\LeaveChainGuard::reason($this->company->id, 999999));
        $this->assertNull(\Workdo\HrAdvanced\Services\LeaveChainGuard::reason($this->other->id, $leaveId), 'another company is never affected');

        $this->from(route('hrm.leave-applications.calendar'))
            ->put(route('hrm.leave-applications.updateStatus', $leaveId), ['status' => 'approved'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'approval chain'));
        $this->assertSame('pending', DB::table('leave_applications')->where('id', $leaveId)->value('status'), 'status must not change');

        // Another company's leave is never changed from this company (404), and its status stays as it was.
        $foreign = $this->emp($this->other);
        $foreignLeave = DB::table('leave_applications')->insertGetId(['employee_id' => $foreign->user_id, 'start_date' => '2030-01-01', 'end_date' => '2030-01-02', 'total_days' => 2, 'reason' => 'x', 'status' => 'pending', 'created_by' => $this->other->id, 'creator_id' => $this->other->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->put(route('hrm.leave-applications.updateStatus', $foreignLeave), ['status' => 'approved'])->assertNotFound();
        $this->assertSame('pending', DB::table('leave_applications')->where('id', $foreignLeave)->value('status'));
    }
}
