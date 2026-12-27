<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Database\Seeders\DocumentTypeSeeder;
use Workdo\HrAdvanced\Models\HrAuditLog;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentAlert;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrEstablishment;
use Workdo\HrAdvanced\Models\HrMaster;
use Workdo\HrAdvanced\Models\HrPassportMovement;

/** HR Advanced Release 1 backend: controllers, import, alerts. Runs on a scratch database; every change is rolled back. */
class HrAdvancedBackendTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private User $other;
    private array $tmpFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('hra_documents') || !Permission::where('name', 'view-hra-sensitive-data')->exists()) {
            $this->markTestSkipped('Run the HrAdvanced migrations and PermissionTableSeeder first.');
        }
        Role::firstOrCreate(['name' => 'company', 'guard_name' => 'web'], ['label' => 'Company']); // scratch databases have no roles; rolled back with the test
        DB::table('add_ons')->insertOrIgnore(['module' => 'HrAdvanced', 'name' => 'HR Advanced', 'monthly_price' => 0, 'yearly_price' => 0, 'package_name' => 'hr-advanced', 'is_enable' => 1, 'for_admin' => 0, 'priority' => 31]);
        DB::table('add_ons')->where('module', 'HrAdvanced')->update(['is_enable' => 1]);
        Storage::fake('local');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->company = $this->makeCompany('hra-a');
        $this->other = $this->makeCompany('hra-b');
        DocumentTypeSeeder::seedForCompany($this->company->id);
        DocumentTypeSeeder::seedForCompany($this->other->id);
        $this->signIn($this->company);
    }

    protected function tearDown(): void
    {
        foreach ($this->tmpFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    // ----------------------------------------------------------- helpers

    private function makeCompany(string $slug): User
    {
        $user = User::create([
            'name' => 'HRA ' . $slug, 'email' => $slug . '-' . uniqid() . '@example.test', 'password' => bcrypt('x-' . uniqid()),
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

    /** Staff user of a company with exactly these permissions. */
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

    private function inertia(string $url): \Illuminate\Testing\TestResponse
    {
        return $this->get($url, [
            'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        ]);
    }

    private function props(string $url): array
    {
        $response = $this->inertia($url);
        $response->assertOk();

        return $response->json('props');
    }

    private function employee(User $company, string $name = 'Emp', array $extra = []): Employee
    {
        $user = User::create(['name' => $name . ' ' . uniqid(), 'email' => 'e-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => $company->id, 'creator_id' => $company->id, 'is_enable_login' => 0]);

        return Employee::create($extra + ['employee_id' => 'E' . uniqid(), 'basic_salary' => 5000, 'user_id' => $user->id, 'creator_id' => $company->id, 'created_by' => $company->id]);
    }

    private function type(User $company, string $code): HrDocumentType
    {
        return HrDocumentType::forCompany($company->id)->where('code', $code)->firstOrFail();
    }

    private function doc(Employee $e, string $code, ?string $expiry, array $extra = []): HrDocument
    {
        $type = $this->type(User::find($e->created_by), $code);

        return HrDocument::createForCompany($e->created_by, $extra + ['employee_id' => $e->id, 'document_type_id' => $type->id, 'number' => 'N' . random_int(100000, 999999) . 'X', 'expiry_date' => $expiry]);
    }

    private function pdf(string $name = 'scan.pdf'): UploadedFile
    {
        $mpdf = new \Mpdf\Mpdf(['mode' => 'utf-8', 'tempDir' => storage_path('app/mpdf-tmp')]);
        $mpdf->AddPage();
        $mpdf->WriteHTML('<p>Scan</p>'); // a real PDF: downloads are watermarked

        return UploadedFile::fake()->createWithContent($name, $mpdf->Output('', 'S'));
    }

    // ------------------------------------------------------ CRUD and tenants

    public function test_masters_establishments_document_types_crud_and_tenant_isolation(): void
    {
        $this->post(route('hra.establishments.store'), ['name_en' => 'Est One', 'computer_card_number' => '555'])->assertSessionHasNoErrors();
        $est = HrEstablishment::forCompany($this->company->id)->where('name_en', 'Est One')->firstOrFail();
        $this->assertSame($this->company->id, (int) $est->created_by);

        $this->post(route('hra.masters.store'), ['type' => 'grade', 'name_en' => 'Staff'])->assertSessionHasNoErrors();
        $this->post(route('hra.masters.store'), ['type' => 'work_location', 'name_en' => 'HQ', 'establishment_id' => $est->id])->assertSessionHasNoErrors();
        $this->post(route('hra.masters.store'), ['type' => 'grade', 'name_en' => 'Staff'])->assertSessionHasErrors('name_en'); // unique per type
        $this->post(route('hra.masters.store'), ['type' => 'bogus', 'name_en' => 'X'])->assertSessionHasErrors('type');
        $grade = HrMaster::forCompany($this->company->id)->where('name_en', 'Staff')->firstOrFail();
        $this->post(route('hra.document-types.store'), ['code' => 'visa', 'name_en' => 'Visa', 'alert_days' => [120, 30]])->assertSessionHasNoErrors();
        $this->assertSame([120, 30], HrDocumentType::forCompany($this->company->id)->where('code', 'visa')->value('alert_days'));

        // The other company's master/establishment ids cannot be used or touched.
        $foreignEst = HrEstablishment::createForCompany($this->other->id, ['name_en' => 'Foreign Est']);
        $foreignGrade = HrMaster::createForCompany($this->other->id, ['type' => 'grade', 'name_en' => 'Foreign Grade']);
        $this->post(route('hra.masters.store'), ['type' => 'work_location', 'name_en' => 'X', 'establishment_id' => $foreignEst->id])->assertSessionHasErrors('establishment_id');

        $this->put(route('hra.establishments.update', $foreignEst->id), ['name_en' => 'Hacked'])->assertNotFound();
        $this->delete(route('hra.establishments.destroy', $foreignEst->id))->assertNotFound();
        $this->put(route('hra.masters.update', $foreignGrade->id), ['name_en' => 'Hacked'])->assertNotFound();
        $this->delete(route('hra.masters.destroy', $foreignGrade->id))->assertNotFound();
        $foreignType = $this->type($this->other, 'passport');
        $this->put(route('hra.document-types.update', $foreignType->id), ['name_en' => 'Hacked'])->assertNotFound();
        $this->delete(route('hra.document-types.destroy', $foreignType->id))->assertNotFound();
        $this->assertSame('Foreign Est', $foreignEst->fresh()->name_en);

        // Lists show only this company's rows.
        $names = collect($this->props(route('hra.establishments.index'))['establishments'])->pluck('name_en')->all();
        $this->assertContains('Est One', $names);
        $this->assertNotContains('Foreign Est', $names);
        $masters = collect($this->props(route('hra.masters.index', ['type' => 'grade']))['masters'])->pluck('name_en')->all();
        $this->assertSame(['Staff'], $masters);

        // Update works, type cannot change.
        $this->put(route('hra.masters.update', $grade->id), ['name_en' => 'Staff A', 'type' => 'nationality'])->assertSessionHasNoErrors();
        $this->assertSame('grade', $grade->fresh()->type);
        $this->assertSame('Staff A', $grade->fresh()->name_en);

        // A user of another company with the permission still cannot see this company's rows.
        $otherAdmin = $this->staff($this->other, ['view-hra-establishments', 'view-hra-masters']);
        $this->signIn($otherAdmin);
        $this->assertNotContains('Est One', collect($this->props(route('hra.establishments.index'))['establishments'])->pluck('name_en')->all());
    }

    public function test_delete_in_use_is_refused_and_unused_can_be_deleted(): void
    {
        $est = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Used Est']);
        $grade = HrMaster::createForCompany($this->company->id, ['type' => 'grade', 'name_en' => 'Used Grade']);
        $loc = HrMaster::createForCompany($this->company->id, ['type' => 'work_location', 'name_en' => 'Loc', 'establishment_id' => $est->id]);
        $e = $this->employee($this->company);
        HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $e->id, 'grade_id' => $grade->id, 'establishment_id' => $est->id]);
        $this->doc($e, 'passport', '2030-01-01');

        $this->delete(route('hra.master' . 's.destroy', $grade->id))->assertSessionHas('error');
        $this->assertNotNull(HrMaster::find($grade->id));
        $this->delete(route('hra.establishments.destroy', $est->id))->assertSessionHas('error');
        $this->assertNotNull(HrEstablishment::find($est->id));
        $this->delete(route('hra.document-types.destroy', $this->type($this->company, 'passport')->id))->assertSessionHas('error');
        $this->assertNotNull($this->type($this->company, 'passport'));

        // Unused ones go. A work location that still belongs to an establishment blocks that establishment even with no employees.
        $freeEst = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Free Est']);
        HrMaster::createForCompany($this->company->id, ['type' => 'work_location', 'name_en' => 'Only Loc', 'establishment_id' => $freeEst->id]);
        $this->delete(route('hra.establishments.destroy', $freeEst->id))->assertSessionHas('error');
        $freeGrade = HrMaster::createForCompany($this->company->id, ['type' => 'grade', 'name_en' => 'Free Grade']);
        $this->delete(route('hra.masters.destroy', $freeGrade->id))->assertSessionHas('success');
        $this->assertNull(HrMaster::find($freeGrade->id));
        $this->assertNotNull($loc->fresh());
        $freeType = HrDocumentType::createForCompany($this->company->id, ['code' => 'free', 'name_en' => 'Free']);
        $this->delete(route('hra.document-types.destroy', $freeType->id))->assertSessionHas('success');
    }

    public function test_fixed_values_and_foreign_ids_are_rejected(): void
    {
        $foreignGrade = HrMaster::createForCompany($this->other->id, ['type' => 'grade', 'name_en' => 'FG']);
        $foreignEst = HrEstablishment::createForCompany($this->other->id, ['name_en' => 'FE']);
        $foreignEmp = $this->employee($this->other);
        $mine = $this->employee($this->company);
        $nationality = HrMaster::createForCompany($this->company->id, ['type' => 'nationality', 'name_en' => 'N']);

        $base = ['employee_no' => 'X-1', 'name' => 'Test Person'];
        foreach ([
            ['status' => 'bogus'],
            ['grade_id' => $foreignGrade->id],
            ['establishment_id' => $foreignEst->id],
            ['superior_employee_id' => $foreignEmp->id],
            ['grade_id' => $nationality->id], // right company, wrong master type
            ['gender' => 'Other'],
        ] as $bad) {
            $this->post(route('hra.employees.store'), $base + $bad)->assertSessionHasErrors();
        }
        $this->assertFalse(Employee::where('employee_id', 'X-1')->exists());

        $this->post(route('hra.passport.store'), ['employee_id' => $mine->id, 'action' => 'in', 'holder' => 'pro'])->assertSessionHasErrors('holder');
        $this->post(route('hra.passport.store'), ['employee_id' => $mine->id, 'action' => 'out', 'holder' => 'hr_safe'])->assertSessionHasErrors('holder');
        $this->post(route('hra.passport.store'), ['employee_id' => $mine->id, 'action' => 'sideways', 'holder' => 'pro'])->assertSessionHasErrors('action');
        $this->post(route('hra.passport.store'), ['employee_id' => $mine->id, 'action' => 'out', 'holder' => 'nobody'])->assertSessionHasErrors('holder');
        $this->post(route('hra.passport.store'), ['employee_id' => $foreignEmp->id, 'action' => 'out', 'holder' => 'pro'])->assertSessionHasErrors('employee_id');
        $this->assertSame(0, HrPassportMovement::count());
        $this->post(route('hra.documents.store'), ['employee_id' => $foreignEmp->id, 'document_type_id' => $this->type($this->company, 'qid')->id, 'number' => '1'])->assertSessionHasErrors('employee_id');
        $this->post(route('hra.documents.store'), ['employee_id' => $mine->id, 'document_type_id' => $this->type($this->other, 'qid')->id, 'number' => '1'])->assertSessionHasErrors('document_type_id');
        $this->post(route('hra.documents.store'), ['employee_id' => $mine->id, 'document_type_id' => $this->type($this->company, 'qid')->id])->assertSessionHasErrors('number');
        $this->post(route('hra.documents.store'), ['employee_id' => $mine->id, 'document_type_id' => $this->type($this->company, 'qid')->id, 'number' => '1',
            'file' => UploadedFile::fake()->createWithContent('x.exe', 'MZ binary')])->assertSessionHasErrors('file');
    }

    // ------------------------------------------------- employee flow, masking

    public function test_create_employee_makes_login_disabled_user_and_profile(): void
    {
        $est = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'E1']);
        $this->post(route('hra.employees.store'), [
            'employee_no' => 'A 77/1', 'name' => 'New Person', 'establishment_id' => $est->id, 'basic_salary' => 3000, 'qid_number' => '29850000001',
            'iban' => 'QA58DOHB00001234567890ABCDEFG', 'status' => 'working',
        ])->assertSessionHasNoErrors();

        $employee = Employee::where('created_by', $this->company->id)->where('employee_id', 'A 77/1')->firstOrFail();
        $user = User::findOrFail($employee->user_id);
        $this->assertSame(0, (int) $user->is_enable_login);
        $this->assertSame($this->company->id, (int) $user->created_by);
        $this->assertStringEndsWith('@import.local', $user->email);
        $this->assertStringStartsWith('a-77-1', $user->email);
        $this->assertNotEmpty($user->password);
        $profile = HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame($est->id, (int) $profile->establishment_id);
        $this->assertSame('29850000001', $employee->qid_number);

        // Same number again: refused, and nothing half created.
        $users = User::count();
        $this->post(route('hra.employees.store'), ['employee_no' => 'A 77/1', 'name' => 'Dup'])->assertSessionHasErrors('employee_no');
        $this->assertSame($users, User::count());

        // Update through the profile form, audited.
        $this->put(route('hra.employees.update', $employee->id), ['name' => 'Renamed', 'file_no' => 'F-9', 'basic_salary' => 3500, 'status' => 'on_leave'])->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $user->fresh()->name);
        $this->assertSame('on_leave', $profile->fresh()->status);
        $this->assertSame('3500.00', $employee->fresh()->basic_salary);
        $this->assertTrue(HrAuditLog::forCompany($this->company->id)->where('field', 'basic_salary')->where('auditable_type', Employee::class)->exists());
        $this->assertTrue(HrAuditLog::forCompany($this->company->id)->where('field', 'file_no')->exists());
        $this->put(route('hra.employees.update', $employee->id), ['name' => 'X', 'employee_no' => 'CHANGED'])->assertSessionHasErrors('employee_no');
    }

    public function test_sensitive_fields_are_masked_without_permission(): void
    {
        $est = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'E1']);
        $e = $this->employee($this->company, 'Mask', ['qid_number' => '29850000001', 'basic_salary' => 12345, 'account_number' => 'ACC123456789']);
        $profile = HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $e->id, 'establishment_id' => $est->id, 'iban' => 'QA58DOHB00001234567890ABCDEFG', 'contract_salary' => 9999, 'accommodation_allowance' => 500]);
        $this->doc($e, 'passport', now()->addYear()->toDateString(), ['number' => 'P1234567890']);

        $reader = $this->staff($this->company, ['view-hra-profiles', 'view-hra-documents', 'export-hra-employees']);
        $this->signIn($reader);
        $show = $this->props(route('hra.employees.show', $e->id));
        $this->assertSame('****0001', $show['employee']['identity']['qid_number']);
        $this->assertSame('****', $show['employee']['salary']['basic_salary']);
        $this->assertSame('****', $show['employee']['salary']['contract_salary']);
        $this->assertSame('****DEFG', $show['employee']['banking']['iban']);
        $this->assertSame('****6789', $show['employee']['banking']['account_number']);
        $this->assertSame('****7890', $show['documents'][0]['number']);
        $this->assertStringNotContainsString('12345', json_encode($show['employee']));
        $list = $this->props(route('hra.employees.index'))['employees']['data'][0];
        $this->assertSame('****0001', $list['qid_number']);
        $this->assertSame('****', $list['total_salary']);

        // Masked export, and the masked values never overwrite real ones on save (no edit permission anyway).
        $csv = $this->get(route('hra.employees.export', ['format' => 'csv']));
        $csv->assertOk();
        $body = $csv->streamedContent();
        $this->assertStringContainsString('****0001', $body);
        $this->assertStringNotContainsString('29850000001', $body);
        $this->assertTrue(HrAuditLog::forCompany($this->company->id)->where('auditable_type', 'hra_export')->exists());

        $editor = $this->staff($this->company, ['view-hra-profiles', 'edit-hra-profiles']);
        $this->signIn($editor);
        $this->put(route('hra.employees.update', $e->id), ['name' => 'Mask Edited', 'qid_number' => '****0001', 'basic_salary' => 1, 'iban' => 'QA00FAKE', 'contract_salary' => 1])->assertSessionHasNoErrors();
        $this->assertSame('29850000001', $e->fresh()->qid_number);
        $this->assertSame('12345.00', $e->fresh()->basic_salary);
        $this->assertSame('QA58DOHB00001234567890ABCDEFG', $profile->fresh()->iban);
        $this->assertSame('9999.00', $profile->fresh()->contract_salary);

        // With the permission the real values come through; without export permission no file at all.
        $boss = $this->staff($this->company, ['view-hra-profiles', 'view-hra-documents', 'view-hra-sensitive-data', 'export-hra-employees', 'edit-hra-profiles']);
        $this->signIn($boss);
        $show = $this->props(route('hra.employees.show', $e->id));
        $this->assertSame('29850000001', $show['employee']['identity']['qid_number']);
        $this->assertEquals(12345, $show['employee']['salary']['basic_salary']);
        $this->assertSame('P1234567890', $show['documents'][0]['number']);
        $this->assertStringContainsString('29850000001', $this->get(route('hra.employees.export', ['format' => 'csv']))->streamedContent());
        $this->put(route('hra.employees.update', $e->id), ['name' => 'Mask', 'basic_salary' => 13000])->assertSessionHasNoErrors();
        $this->assertSame('13000.00', $e->fresh()->basic_salary);

        $this->signIn($editor);
        $this->get(route('hra.employees.export'))->assertSessionHas('error');
    }

    public function test_salary_history_and_reviews(): void
    {
        $e = $this->employee($this->company);
        $this->post(route('hra.employees.salary-history.store', $e->id), ['effective_date' => '2025-01-01', 'basic_salary' => 4000, 'accommodation_allowance' => 1000])->assertSessionHasNoErrors();
        $this->post(route('hra.employees.salary-history.store', $e->id), ['effective_date' => '2026-01-01', 'basic_salary' => 4500, 'accommodation_allowance' => 1000])->assertSessionHasNoErrors();
        $this->post(route('hra.employees.salary-history.store', $e->id), ['effective_date' => '2026-01-01', 'basic_salary' => 1])->assertSessionHasErrors('effective_date');
        $rows = $this->props(route('hra.employees.show', $e->id))['salary_history'];
        $this->assertCount(2, $rows);
        $this->assertEquals(500, $rows[0]['increment_amount']);
        $this->assertEquals(5500, $rows[0]['new_total']);

        $this->post(route('hra.employees.reviews.store', $e->id), ['review_date' => '2026-06-01', 'score' => 81, 'rating' => 'Good'])->assertSessionHasNoErrors();
        $this->post(route('hra.employees.reviews.store', $e->id), ['review_date' => '2026-06-01', 'score' => 70])->assertSessionHasErrors('review_date');
        $this->assertCount(1, $this->props(route('hra.employees.show', $e->id))['performance_reviews']);

        $foreign = $this->employee($this->other);
        $this->post(route('hra.employees.salary-history.store', $foreign->id), ['effective_date' => '2026-01-01', 'basic_salary' => 1])->assertNotFound();
        $this->post(route('hra.employees.reviews.store', $foreign->id), ['review_date' => '2026-06-01'])->assertNotFound();
    }

    // ---------------------------------------------------------- documents

    public function test_upload_renew_versioning_and_download_authorisation(): void
    {
        $e = $this->employee($this->company);
        $type = $this->type($this->company, 'passport');
        $this->post(route('hra.documents.store'), [
            'employee_id' => $e->id, 'document_type_id' => $type->id, 'number' => 'P111', 'issue_date' => '2024-01-01', 'expiry_date' => '2026-12-31', 'file' => $this->pdf(),
        ])->assertSessionHasNoErrors();
        $v1 = HrDocument::forCompany($this->company->id)->where('employee_id', $e->id)->firstOrFail();
        $this->assertSame(1, $v1->version);
        $this->assertTrue($v1->is_current);
        $this->assertStringStartsWith('hr-advanced/' . $this->company->id . '/documents/', $v1->file_path);
        Storage::disk('local')->assertExists($v1->file_path);

        // A second "new" document of the same type is refused: renew instead.
        $this->post(route('hra.documents.store'), ['employee_id' => $e->id, 'document_type_id' => $type->id, 'number' => 'P222'])->assertSessionHas('error');
        $this->assertSame(1, HrDocument::forCompany($this->company->id)->count());

        $this->post(route('hra.documents.renew', $v1->id), ['number' => 'P333', 'issue_date' => '2026-12-01', 'expiry_date' => '2031-12-01', 'file' => $this->pdf('new.pdf')])->assertSessionHasNoErrors();
        $v1->refresh();
        $v2 = HrDocument::forCompany($this->company->id)->where('supersedes_id', $v1->id)->firstOrFail();
        $this->assertFalse($v1->is_current);
        $this->assertTrue($v2->is_current);
        $this->assertSame(2, $v2->version);
        $this->assertSame('P333', $v2->number);

        // The old version cannot be renewed again.
        $this->post(route('hra.documents.renew', $v1->id), ['expiry_date' => '2040-01-01'])->assertSessionHas('error');
        $this->assertSame(2, HrDocument::forCompany($this->company->id)->count());

        $this->post(route('hra.documents.renew', $v2->id), ['expiry_date' => '2036-01-01'])->assertSessionHasNoErrors();
        $this->assertSame(1, HrDocument::forCompany($this->company->id)->where('employee_id', $e->id)->where('is_current', true)->count());
        $this->assertSame([1, 2, 3], HrDocument::forCompany($this->company->id)->orderBy('version')->pluck('version')->all());
        // Version number is unique per employee and type, also at database level.
        $this->expectDatabaseRejects(fn () => HrDocument::createForCompany($this->company->id, ['employee_id' => $e->id, 'document_type_id' => $type->id, 'version' => 3]));

        // Download: owner gets the file (attachment, private disk), no public URL.
        $res = $this->get(route('hra.documents.download', $v1->id));
        $res->assertOk();
        $this->assertStringContainsString('attachment', (string) $res->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertStringNotContainsString('storage/', $v1->file_path);
        $this->get(route('hra.documents.download', $v2->id))->assertOk();
        $this->get(route('hra.documents.download', HrDocument::forCompany($this->company->id)->where('version', 3)->value('id')))->assertNotFound(); // no file stored

        // Other company: 404. Staff without permission: denied. Establishment-limited staff of another establishment: 404.
        $this->signIn($this->makeCompany('hra-c'));
        $this->get(route('hra.documents.download', $v1->id))->assertNotFound();
        $this->post(route('hra.documents.renew', $v1->id), ['expiry_date' => '2040-01-01'])->assertNotFound();
        $this->delete(route('hra.documents.destroy', $v1->id))->assertNotFound();

        $estA = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'A']);
        $estB = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'B']);
        HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $e->id, 'establishment_id' => $estB->id]);
        $noPerm = $this->staff($this->company, ['view-hra-profiles']);
        $this->signIn($noPerm);
        $this->get(route('hra.documents.download', $v1->id))->assertSessionHas('error');
        $limited = $this->staff($this->company, ['view-hra-documents', 'view-hra-profiles', 'view-hra-sensitive-data']);
        DB::table('hra_user_establishments')->insert(['user_id' => $limited->id, 'establishment_id' => $estA->id, 'created_by' => $this->company->id]);
        $this->signIn($limited);
        $this->get(route('hra.documents.download', $v1->id))->assertNotFound();
        DB::table('hra_user_establishments')->insert(['user_id' => $limited->id, 'establishment_id' => $estB->id, 'created_by' => $this->company->id]);
        $this->get(route('hra.documents.download', $v1->id))->assertOk();
    }

    private function expectDatabaseRejects(callable $fn): void
    {
        $this->expectsDatabaseQueryFailure($fn);
    }

    private function expectsDatabaseQueryFailure(callable $fn): void
    {
        DB::statement('SAVEPOINT hra_guard');
        try {
            $fn();
            $this->fail('The database accepted a duplicate.');
        } catch (\Illuminate\Database\QueryException) {
            DB::statement('ROLLBACK TO SAVEPOINT hra_guard');
            $this->assertTrue(true);
        }
    }

    public function test_scan_download_needs_the_sensitive_data_permission(): void
    {
        $e = $this->employee($this->company);
        $this->post(route('hra.documents.store'), ['employee_id' => $e->id, 'document_type_id' => $this->type($this->company, 'contract')->id, 'file' => $this->pdf()])->assertSessionHasNoErrors();
        $doc = HrDocument::forCompany($this->company->id)->firstOrFail();

        $viewer = $this->staff($this->company, ['view-hra-documents', 'view-hra-profiles']);
        $this->signIn($viewer);
        $this->get(route('hra.documents.download', $doc->id))->assertSessionHas('error');
        $row = collect($this->props(route('hra.documents.index'))['documents']['data'])->firstWhere('id', $doc->id);
        $this->assertTrue($row['has_file']);
        $this->assertFalse($row['can_download']);

        $trusted = $this->staff($this->company, ['view-hra-documents', 'view-hra-sensitive-data']);
        $this->signIn($trusted);
        $this->get(route('hra.documents.download', $doc->id))->assertOk();
        $this->assertTrue(collect($this->props(route('hra.documents.index'))['documents']['data'])->firstWhere('id', $doc->id)['can_download']);

        $outsider = $this->staff($this->makeCompany('hra-z'), ['view-hra-documents', 'view-hra-sensitive-data']);
        $this->signIn($outsider);
        $this->get(route('hra.documents.download', $doc->id))->assertNotFound();
    }

    public function test_company_with_three_version_document_chain_can_be_deleted(): void
    {
        $company = $this->makeCompany('hra-del');
        DocumentTypeSeeder::seedForCompany($company->id);
        $e = $this->employee($company);
        $est = HrEstablishment::createForCompany($company->id, ['name_en' => 'Del']);
        HrEmployeeProfile::createForCompany($company->id, ['employee_id' => $e->id, 'establishment_id' => $est->id]);
        $v1 = $this->doc($e, 'passport', '2025-01-01', ['version' => 1, 'is_current' => false]);
        $v2 = $this->doc($e, 'passport', '2027-01-01', ['version' => 2, 'is_current' => false, 'supersedes_id' => $v1->id]);
        $v3 = $this->doc($e, 'passport', '2029-01-01', ['version' => 3, 'supersedes_id' => $v2->id]);
        HrPassportMovement::createForCompany($company->id, ['employee_id' => $e->id, 'document_id' => $v3->id, 'action' => 'in', 'holder' => 'hr_safe', 'moved_at' => now()]);
        HrDocumentAlert::createForCompany($company->id, ['document_id' => $v3->id, 'employee_id' => $e->id, 'threshold_days' => 90, 'recipient_type' => 'hr', 'recipient_user_id' => $company->id, 'sent_at' => now()]);

        $company->delete();

        $this->assertSame(0, HrDocument::where('created_by', $company->id)->count());
        $this->assertSame(0, DB::table('hra_document_alerts')->where('created_by', $company->id)->count());
        $this->assertSame(0, Employee::where('created_by', $company->id)->count());
    }

    public function test_company_wide_documents_page_status_filter_and_missing_core(): void
    {
        $a = $this->employee($this->company, 'A');
        $b = $this->employee($this->company, 'B');
        $c = $this->employee($this->company, 'C');
        $d = $this->employee($this->company, 'D');
        $this->doc($a, 'qid', now()->addDays(10)->toDateString());
        $this->doc($b, 'qid', now()->addDays(45)->toDateString());
        $this->doc($c, 'qid', now()->subDays(3)->toDateString());
        $this->doc($d, 'qid', now()->addDays(200)->toDateString());
        $foreign = $this->employee($this->other);
        $this->doc($foreign, 'qid', now()->subDays(1)->toDateString());

        $counts = $this->props(route('hra.documents.index'))['counts'];
        $this->assertSame(['valid' => 1, 'expiring_90' => 0, 'expiring_60' => 1, 'expiring_30' => 1, 'expired' => 1], $counts);
        foreach (['expired' => $c, 'expiring_30' => $a, 'expiring_60' => $b, 'valid' => $d] as $status => $emp) {
            $rows = $this->props(route('hra.documents.index', ['status' => $status]))['documents']['data'];
            $this->assertSame([$emp->employee_id], array_column($rows, 'employee_no'), $status);
            $this->assertSame($status, $rows[0]['status']);
        }

        // Core types are all seeded as core; every employee lacks most of them. Employee A has the QID only.
        $missing = collect($this->props(route('hra.documents.missing'))['rows']['data'])->keyBy('employee_id');
        $this->assertCount(4, $missing);
        $this->assertNotContains('QID', collect($missing[$a->id]['missing'])->pluck('name_en')->all());
        $this->assertContains('Passport', collect($missing[$a->id]['missing'])->pluck('name_en')->all());
        $this->assertFalse($missing->has($foreign->id));
    }

    // ------------------------------------------------------- passport, audit, dashboard

    public function test_passport_custody_list_dashboard_and_audit_viewer(): void
    {
        $a = $this->employee($this->company, 'A');
        $b = $this->employee($this->company, 'B');
        $c = $this->employee($this->company, 'C');
        $this->post(route('hra.passport.store'), ['employee_id' => $a->id, 'action' => 'in', 'holder' => 'hr_safe', 'moved_at' => '2026-01-01 09:00:00'])->assertSessionHasNoErrors();
        $this->post(route('hra.passport.store'), ['employee_id' => $a->id, 'action' => 'out', 'holder' => 'pro', 'moved_at' => '2026-02-01 09:00:00', 'reason' => 'Renewal'])->assertSessionHasNoErrors();
        $this->post(route('hra.passport.store'), ['employee_id' => $b->id, 'action' => 'in', 'holder' => 'hr_safe'])->assertSessionHasNoErrors();

        $this->assertSame('pro', HrPassportMovement::currentHolder($a->id, $this->company->id));
        $rows = collect($this->props(route('hra.passport.index'))['rows']['data'])->keyBy('employee_id');
        $this->assertSame('pro', $rows[$a->id]['holder']);
        $this->assertSame('hr_safe', $rows[$b->id]['holder']);
        $this->assertNull($rows[$c->id]['holder']);
        $this->assertSame([$a->employee_id], collect($this->props(route('hra.passport.index', ['holder' => 'not_in_safe']))['rows']['data'])->pluck('employee_no')->all());
        $this->assertSame([$c->employee_id], collect($this->props(route('hra.passport.index', ['holder' => 'unknown']))['rows']['data'])->pluck('employee_no')->all());
        $this->assertCount(2, $this->props(route('hra.passport.history', $a->id))['movements']);

        $dash = $this->props(route('hra.dashboard'));
        $this->assertSame(3, $dash['employees_total']);
        $this->assertSame(['not_in_safe' => 1, 'never_recorded' => 1], $dash['passports']);
        $this->assertSame(3, $dash['by_status']['none']);

        // Audit viewer: filter by employee, other company's logs never show.
        $profile = HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $a->id, 'file_no' => 'F1']);
        $profile->update(['file_no' => 'F2']);
        $foreignEmp = $this->employee($this->other);
        HrEmployeeProfile::createForCompany($this->other->id, ['employee_id' => $foreignEmp->id, 'file_no' => 'FX']);
        $logs = $this->props(route('hra.audit.index', ['employee_id' => $a->id, 'field' => 'file_no']))['logs']['data'];
        $this->assertCount(2, $logs);
        $this->assertSame('F2', $logs[0]['new_value']);
        $all = $this->props(route('hra.audit.index'))['logs']['data'];
        $this->assertNotContains($foreignEmp->employee_id, array_column($all, 'employee_label'));
        $this->assertSame([], $this->props(route('hra.audit.index', ['date_from' => now()->addDay()->toDateString()]))['logs']['data']);

        $viewer = $this->staff($this->company, ['view-hra-profiles']);
        $this->signIn($viewer);
        $this->get(route('hra.audit.index'))->assertSessionHas('error');
        $this->get(route('hra.passport.index'))->assertSessionHas('error');
        $this->get(route('hra.dashboard'))->assertSessionHas('error');
    }

    public function test_establishment_scoped_user_sees_only_own_establishment(): void
    {
        $estA = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Scope A']);
        $estB = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Scope B']);
        $ea = $this->employee($this->company, 'InA');
        $eb = $this->employee($this->company, 'InB');
        HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $ea->id, 'establishment_id' => $estA->id, 'file_no' => 'FA']);
        $profB = HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $eb->id, 'establishment_id' => $estB->id, 'file_no' => 'FB']);
        $this->doc($ea, 'passport', now()->addDays(5)->toDateString());
        $this->doc($eb, 'passport', now()->addDays(5)->toDateString());

        // Admin screen: assign, foreign ids refused.
        $limited = $this->staff($this->company, ['view-hra-profiles', 'edit-hra-profiles', 'create-hra-profiles', 'view-hra-documents', 'view-hra-audit-log', 'manage-hr-advanced',
            'view-hra-establishments', 'manage-hra-passport-custody']);
        $foreignEst = HrEstablishment::createForCompany($this->other->id, ['name_en' => 'Foreign']);
        $this->put(route('hra.user-establishments.update', $limited->id), ['establishment_ids' => [$foreignEst->id]])->assertSessionHasErrors('establishment_ids.0');
        $this->put(route('hra.user-establishments.update', $limited->id), ['establishment_ids' => [$estA->id]])->assertSessionHasNoErrors();
        $this->assertSame([$estA->id], DB::table('hra_user_establishments')->where('user_id', $limited->id)->pluck('establishment_id')->map(fn ($i) => (int) $i)->all());
        $this->assertSame($this->company->id, (int) DB::table('hra_user_establishments')->where('user_id', $limited->id)->value('created_by'));
        $this->put(route('hra.user-establishments.update', $this->employee($this->other)->user_id), ['establishment_ids' => []])->assertNotFound();
        $this->assertSame([$estA->id], collect($this->props(route('hra.user-establishments.index'))['users'])->firstWhere('id', $limited->id)['establishment_ids']);

        $this->signIn($limited);
        $list = $this->props(route('hra.employees.index'))['employees']['data'];
        $this->assertSame([$ea->employee_id], array_column($list, 'employee_no'));
        $this->assertSame([], $this->props(route('hra.employees.index', ['establishment_id' => $estB->id]))['employees']['data']);
        $this->inertia(route('hra.employees.show', $eb->id))->assertNotFound();
        $this->inertia(route('hra.employees.edit', $eb->id))->assertNotFound();
        $this->put(route('hra.employees.update', $eb->id), ['name' => 'Hacked'])->assertNotFound();
        $this->assertSame($profB->file_no, $profB->fresh()->file_no);
        $this->assertSame(1, $this->props(route('hra.documents.index'))['documents']['total']);
        $this->assertSame(1, $this->props(route('hra.dashboard'))['employees_total']);
        $this->post(route('hra.passport.store'), ['employee_id' => $eb->id, 'action' => 'out', 'holder' => 'pro'])->assertNotFound();
        $this->assertSame([], array_values(array_filter(array_column($this->props(route('hra.audit.index'))['logs']['data'], 'employee_label'), fn ($l) => $l === $eb->employee_id)));
        // Cannot place a new employee in the other establishment, and cannot manage scoping or import.
        $this->post(route('hra.employees.store'), ['employee_no' => 'LIM-1', 'name' => 'Limited', 'establishment_id' => $estB->id])->assertSessionHasErrors('establishment_id');
        $this->post(route('hra.employees.store'), ['employee_no' => 'LIM-2', 'name' => 'Limited'])->assertSessionHasErrors('establishment_id');
        $this->post(route('hra.employees.store'), ['employee_no' => 'LIM-3', 'name' => 'Limited', 'establishment_id' => $estA->id])->assertSessionHasNoErrors();
        $this->get(route('hra.user-establishments.index'))->assertSessionHas('error');
        $this->get(route('hra.import.index'))->assertSessionHas('error');
    }

    // -------------------------------------------------------------- import

    private function workbook(array $rows, bool $withGroups = true): string
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Master List');
        // Mirrors the real layout: group titles (row 2), Arabic group row (3), English headers (4), Arabic headers (5), data from row 6.
        $headers = [
            ['Employee Data', 'SUPERIOR'], ['Employee Data', 'Grade'], ['Employee Data', 'Total'], ['Employee Data', 'Salary No.'], ['Employee Data', 'Name'],
            ['Employee Data', 'ID NO.'], ['Employee Data', 'ID Expiry Date'], ['Employee Data', 'GENDER'], ['Employee Data', 'Work permit expires'],
            ['position', 'Main Job'], ['position', 'Nationality'], ['Passport Data', 'Passport Location'], ['Passport Data', 'Passport No.'],
            ['Passport Data', 'Passport Validity'], ['Passport Data', 'Status'],
            ['MEDICAL INSURANCE CARD / HAMAD HEALTH CARD', 'Type'], ['MEDICAL INSURANCE CARD / HAMAD HEALTH CARD', 'Card Number'], ['MEDICAL INSURANCE CARD / HAMAD HEALTH CARD', 'Expiry Date'],
            ['Department data', 'Date of Joining'], ['Department data', 'Place of work'], ['Department data', 'Department'],
            ['Salary Data', 'Basic Salary'], ['Salary Data', 'Accommodation Allowance'], ['Salary Data', 'Transportation Allowance'], ['Salary Data', 'Other Allowance'],
            ['Salary Data', 'Mobile Allowance'], ['Salary Data', 'Total'],
            ['Last Salary Data', 'Old Salary'], ['Last Salary Data', 'Date of last Increment'], ['Last Salary Data', 'Increment Amount'],
            ['PERFORMANCE EVALUATION 1', 'Date'], ['PERFORMANCE EVALUATION 1', 'Percentage'], ['PERFORMANCE EVALUATION 1', 'Rating'],
            ['Contact information', 'Email'], ['Driving licenses', 'Expiry Date'], ['Sponsor', 'Computer Card Number'],
        ];
        $lastGroup = null;
        foreach ($headers as $i => [$group, $title]) {
            if ($withGroups && $group !== $lastGroup) {
                $sheet->setCellValue([$i + 1, 2], $group);
                $sheet->setCellValue([$i + 1, 3], 'مجموعة');
                $lastGroup = $group;
            }
            $sheet->setCellValue([$i + 1, 4], $title);
            $sheet->setCellValue([$i + 1, 5], 'عنوان');
        }
        $date = fn (?string $d) => $d !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? XlDate::PHPToExcel(new \DateTime($d)) : null;
        $r = 6;
        foreach ($rows as $row) {
            $row = $row + array_fill_keys(['sup', 'grade', 'no', 'name', 'id', 'idexp', 'gender', 'wp', 'job', 'nat', 'ploc', 'pno', 'pexp', 'status', 'hctype', 'hcno', 'hcexp',
                'join', 'place', 'dept', 'basic', 'acc', 'trans', 'other', 'mob', 'total', 'old', 'incdate', 'inc', 'revdate', 'revpct', 'rating', 'email', 'drv', 'card'], null);
            $values = [$row['sup'], $row['grade'], 1, $row['no'], $row['name'], $row['id'], $date($row['idexp']) ?? $row['idexp'], $row['gender'], $date($row['wp']) ?? $row['wp'],
                $row['job'], $row['nat'], $row['ploc'], $row['pno'], $date($row['pexp']) ?? $row['pexp'], $row['status'],
                $row['hctype'], $row['hcno'], $date($row['hcexp']) ?? $row['hcexp'], $date($row['join']) ?? $row['join'], $row['place'], $row['dept'],
                $row['basic'], $row['acc'], $row['trans'], $row['other'], $row['mob'], $row['total'], $row['old'], $date($row['incdate']) ?? $row['incdate'], $row['inc'],
                $date($row['revdate']) ?? $row['revdate'], $row['revpct'], $row['rating'], $row['email'], $date($row['drv']) ?? $row['drv'], $row['card']];
            foreach ($values as $i => $v) {
                if ($v !== null) {
                    $sheet->setCellValue([$i + 1, $r], $v);
                }
            }
            $r++;
        }
        $path = tempnam(sys_get_temp_dir(), 'hra-imp-') . '.xlsx';
        (new Xlsx($book))->save($path);
        $this->tmpFiles[] = $path;

        return $path;
    }

    private function upload(string $path): UploadedFile
    {
        return new UploadedFile($path, 'staff.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function goodRows(): array
    {
        $future = now()->addDays(200)->toDateString();

        return [
            ['sup' => 'GM Bob Boss', 'grade' => 'Staff', 'no' => 'T-1001', 'name' => 'Alice Test', 'id' => 29800000001, 'idexp' => $future, 'gender' => 'Female', 'wp' => $future,
                'job' => 'Accountant', 'nat' => 'Testland', 'ploc' => 'IN', 'pno' => 'PP1000001', 'pexp' => '2031-05-01', 'status' => 'working',
                'hctype' => 'HEALTH CARD', 'hcno' => 'HC1', 'hcexp' => now()->addDays(20)->toDateString(), 'join' => '2020-03-01', 'place' => 'Head Office', 'dept' => 'Finance',
                'basic' => 5000, 'acc' => 1000, 'trans' => 300, 'other' => 200, 'mob' => 0, 'total' => 6500, 'old' => 6000, 'incdate' => '2025-01-01', 'inc' => 500,
                'revdate' => '2026-01-15', 'revpct' => 0.81, 'rating' => 'Good', 'email' => 'alice@example.test', 'drv' => now()->addDays(400)->toDateString(), 'card' => '10880112'],
            ['grade' => 'Labor', 'no' => 'T-1002', 'name' => 'Bob Boss', 'id' => '29800000002', 'gender' => 'Male', 'job' => 'General Manager', 'nat' => 'Testland', 'ploc' => 'OUT',
                'status' => 'on leave', 'join' => '2019-01-01', 'place' => 'Head Office', 'dept' => 'Finance', 'basic' => 20000, 'acc' => 5000, 'trans' => 0, 'other' => 0, 'mob' => 0, 'total' => 25000, 'card' => '10880112'],
            ['grade' => 'Staff', 'no' => 'T-1003', 'name' => 'Carol Cee', 'gender' => 'Female', 'job' => 'Clerk', 'nat' => 'Otherland', 'status' => 'Runaway', 'join' => '2022-02-02',
                'place' => 'Branch', 'dept' => 'Admin', 'basic' => 3000, 'acc' => 500, 'trans' => 100, 'other' => 0, 'mob' => 50, 'total' => 3650],
        ];
    }

    private function snapshot(): array
    {
        $cid = $this->company->id;

        return [
            'employees' => Employee::where('created_by', $cid)->count(),
            'users' => User::where('created_by', $cid)->count(),
            'profiles' => DB::table('hra_employee_profiles')->where('created_by', $cid)->count(),
            'documents' => DB::table('hra_documents')->where('created_by', $cid)->count(),
            'masters' => DB::table('hra_masters')->where('created_by', $cid)->count(),
            'establishments' => DB::table('hra_establishments')->where('created_by', $cid)->count(),
            'salary' => DB::table('hra_salary_history')->where('created_by', $cid)->count(),
            'reviews' => DB::table('hra_performance_reviews')->where('created_by', $cid)->count(),
            'movements' => DB::table('hra_passport_movements')->where('created_by', $cid)->count(),
            'audit' => DB::table('hra_audit_logs')->where('created_by', $cid)->count(),
            'departments' => DB::table('departments')->where('created_by', $cid)->count(),
            'branches' => DB::table('branches')->where('created_by', $cid)->count(),
        ];
    }

    private function postImport(string $route, string $path, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route($route), ['file' => $this->upload($path)] + $extra, ['Accept' => 'application/json']);
    }

    public function test_dry_run_saves_nothing_and_reports_each_error_type(): void
    {
        $rows = $this->goodRows();
        $rows[] = ['no' => null, 'name' => 'No Number', 'grade' => 'Staff'];                                              // missing employee number
        $rows[] = ['no' => 'T-1001', 'name' => 'Dup Alice'];                                                              // duplicate in the file
        $rows[] = ['no' => 'T-2001', 'name' => 'Bad Date', 'idexp' => '31/31/2026', 'basic' => 100, 'total' => 100];      // bad date
        $rows[] = ['no' => 'T-2002', 'name' => 'Mismatch', 'basic' => 1000, 'acc' => 100, 'total' => 1500];               // salary mismatch (warning)
        $rows[] = ['no' => 'T-2003', 'name' => 'Bad Status', 'status' => 'vanished', 'gender' => 'Robot'];                // invalid values
        $rows[] = ['no' => 'T-2004', 'name' => 'Bad Number', 'basic' => 'lots'];                                          // bad number
        $rows[] = ['no' => 'T-2005', 'name' => 'Unknown Superior', 'sup' => 'Nobody Known', 'ploc' => 'Somewhere'];       // warnings
        $existingEmail = User::create(['name' => 'Taken', 'email' => 'taken@example.test', 'password' => bcrypt('x'), 'type' => 'staff', 'created_by' => $this->other->id]);
        $rows[] = ['no' => 'T-2006', 'name' => 'Email Clash', 'email' => 'taken@example.test'];
        $path = $this->workbook($rows);

        $before = $this->snapshot();
        $res = $this->postImport('hra.import.analyse', $path);
        $res->assertOk();
        $report = $res->json('report');
        $this->assertSame('dry_run', $res->json('mode'));
        $this->assertSame($before, $this->snapshot(), 'A dry run must save nothing.');
        $this->assertFalse($report['committed']);
        $this->assertFalse($report['ok']);

        $byType = collect($report['issues'])->groupBy('type');
        foreach (['missing_employee_no', 'duplicate_employee', 'bad_date', 'salary_mismatch', 'invalid_value', 'bad_number', 'unknown_superior', 'unmapped_passport_location', 'duplicate_email'] as $type) {
            $this->assertTrue($byType->has($type), "Missing issue type {$type}");
        }
        // Row numbers are the spreadsheet rows (data starts at row 6; the 4 good rows are 6-8, so the first bad row is 9).
        // An address used outside this company is reported generically (no address, no owner).
        $foreignClash = collect($report['issues'])->where('row', 16)->firstWhere('type', 'duplicate_email');
        $this->assertSame('duplicate_email', $foreignClash['type']);
        $this->assertSame('warning', $foreignClash['severity'], 'A duplicate email never blocks the import.');
        $this->assertStringNotContainsString('taken@example.test', $foreignClash['message']);
        // An unknown employee status is an error on its own row and field (so the report shows it).
        $statusIssue = collect($report['issues'])->where('row', 13)->firstWhere('field', 'status');
        $this->assertSame('invalid_value', $statusIssue['type']);
        $this->assertSame('error', $statusIssue['severity']);
        $this->assertStringContainsString('vanished', $statusIssue['message']);
        $this->assertSame(9, $byType['missing_employee_no'][0]['row']);
        $this->assertSame(10, $byType['duplicate_employee'][0]['row']);
        $this->assertSame(11, $byType['bad_date'][0]['row']);
        $this->assertSame('warning', $byType['salary_mismatch'][0]['severity']);
        $this->assertSame(12, $byType['salary_mismatch'][0]['row']);
        $this->assertSame('error', $byType['bad_date'][0]['severity']);
        $this->assertSame('Salary No.', $report['columns']['employee_no']);

        // Unknown masters are errors when masters may not be created.
        $res = $this->postImport('hra.import.analyse', $this->workbook($this->goodRows()), ['create_masters' => 0]);
        $this->assertTrue(collect($res->json('report.issues'))->contains('type', 'unknown_master'));
        $this->assertFalse($res->json('report.ok'));

        // Confirm with errors saves nothing at all.
        $res = $this->postImport('hra.import.confirm', $path);
        $res->assertOk();
        $this->assertFalse($res->json('report.committed'));
        $this->assertSame($before, $this->snapshot());
    }

    public function test_confirmed_import_creates_everything_and_reimport_is_idempotent(): void
    {
        $path = $this->workbook($this->goodRows());
        $before = $this->snapshot();
        $dry = $this->postImport('hra.import.analyse', $path)->json('report');
        $this->assertTrue($dry['ok'], json_encode($dry['issues']));
        $this->assertSame(3, $dry['summary']['employees_new']);
        $this->assertSame($before, $this->snapshot());
        // "Total" under Employee Data was not mistaken for the salary total (3 rows, no mismatch warnings).
        $this->assertFalse(collect($dry['issues'])->contains('type', 'salary_mismatch'));
        $this->assertSame('Total', $dry['columns']['total_salary']);

        $res = $this->postImport('hra.import.confirm', $path);
        $res->assertOk();
        $this->assertTrue($res->json('report.committed'), json_encode($res->json('report.issues')));

        $cid = $this->company->id;
        $after = $this->snapshot();
        $this->assertSame(3, $after['employees']);
        $this->assertSame(3, $after['profiles']);
        $this->assertSame(3, $after['users'] - $before['users']);

        $alice = Employee::where('created_by', $cid)->where('employee_id', 'T-1001')->firstOrFail();
        $bob = Employee::where('created_by', $cid)->where('employee_id', 'T-1002')->firstOrFail();
        $carol = Employee::where('created_by', $cid)->where('employee_id', 'T-1003')->firstOrFail();
        foreach ([$alice, $bob, $carol] as $emp) {
            $u = User::find($emp->user_id);
            $this->assertSame(0, (int) $u->is_enable_login);
            $this->assertSame($cid, (int) $u->created_by);
        }
        $this->assertSame('alice@example.test', User::find($alice->user_id)->email);
        $this->assertSame('t-1002@import.local', User::find($bob->user_id)->email);
        $this->assertSame('29800000001', $alice->qid_number);
        $this->assertSame('Female', $alice->gender);
        $this->assertSame('2020-03-01', $alice->date_of_joining->format('Y-m-d'));
        $this->assertSame('5000.00', $alice->basic_salary);

        $profile = HrEmployeeProfile::forCompany($cid)->where('employee_id', $alice->id)->firstOrFail();
        $this->assertSame('working', $profile->status);
        $this->assertSame('Staff', $profile->grade->name_en);
        $this->assertSame('Testland', $profile->nationality->name_en);
        $this->assertSame('Accountant', $profile->jobTitle->name_en);
        $this->assertSame('Head Office', $profile->workLocation->name_en);
        $this->assertSame('10880112', $profile->establishment->computer_card_number);
        $this->assertSame($bob->id, (int) $profile->superior_employee_id);
        $this->assertSame('on_leave', HrEmployeeProfile::forCompany($cid)->where('employee_id', $bob->id)->value('status'));
        $this->assertSame('absconded', HrEmployeeProfile::forCompany($cid)->where('employee_id', $carol->id)->value('status'));
        $this->assertSame('1000.00', $profile->accommodation_allowance);
        $this->assertSame(1, HrEstablishment::forCompany($cid)->count());
        $this->assertSame(1, DB::table('departments')->where('created_by', $cid)->where('department_name', 'Finance')->count());

        $docs = HrDocument::forCompany($cid)->where('employee_id', $alice->id)->with('type')->get()->keyBy(fn ($d) => $d->type->code);
        $this->assertEqualsCanonicalizing(['qid', 'work_permit', 'passport', 'health_card', 'driving_licence'], $docs->keys()->all());
        $this->assertSame('PP1000001', $docs['passport']->number);
        $this->assertSame('2031-05-01', $docs['passport']->expiry_date->format('Y-m-d'));
        $this->assertSame(['card_type' => 'HEALTH CARD'], $docs['health_card']->meta);
        $this->assertTrue($docs->every(fn ($d) => $d->is_current && $d->version === 1));
        $this->assertSame(1, DB::table('hra_salary_history')->where('employee_id', $alice->id)->count());
        $history = DB::table('hra_salary_history')->where('employee_id', $alice->id)->first();
        $this->assertSame('2025-01-01', substr($history->effective_date, 0, 10));
        $this->assertSame('6500.00', $history->new_total);
        $this->assertSame('6000.00', $history->previous_total);
        $review = DB::table('hra_performance_reviews')->where('employee_id', $alice->id)->first();
        $this->assertSame('81.00', $review->score);
        $this->assertSame('Good', $review->rating);
        $this->assertSame('hr_safe', HrPassportMovement::currentHolder($alice->id, $cid));
        $this->assertSame('employee', HrPassportMovement::currentHolder($bob->id, $cid));
        $this->assertNull(HrPassportMovement::currentHolder($carol->id, $cid));
        $this->assertSame($docs['passport']->id, (int) HrPassportMovement::currentFor($alice->id, $cid)->document_id);

        // Re-import: nothing is duplicated, nothing changes.
        $again = $this->postImport('hra.import.confirm', $path);
        $this->assertTrue($again->json('report.committed'));
        $this->assertSame(0, $again->json('report.summary.employees_new'));
        $this->assertSame(3, $again->json('report.summary.employees_updated'));
        $this->assertSame($after, $this->snapshot());

        // A changed expiry in the file updates the existing document (no scan attached), never duplicates it.
        $rows = $this->goodRows();
        $rows[0]['pexp'] = '2033-01-01';
        $this->postImport('hra.import.confirm', $this->workbook($rows))->assertOk();
        $this->assertSame($after['documents'], $this->snapshot()['documents']);
        $this->assertSame('2033-01-01', $docs['passport']->fresh()->expiry_date->format('Y-m-d'));
    }

    public function test_import_needs_permission_and_a_real_xlsx(): void
    {
        $path = $this->workbook($this->goodRows());
        $nobody = $this->staff($this->company, ['view-hra-profiles']);
        $this->signIn($nobody);
        $before = $this->snapshot();
        $this->post(route('hra.import.confirm'), ['file' => $this->upload($path)])->assertSessionHas('error');
        $this->assertSame($before, $this->snapshot());

        $this->signIn($this->company);
        $this->post(route('hra.import.analyse'), ['file' => UploadedFile::fake()->createWithContent('a.csv', "a,b\n1,2")], ['Accept' => 'application/json'])->assertStatus(422);
        $this->post(route('hra.import.analyse'), [], ['Accept' => 'application/json'])->assertStatus(422);
        $bad = tempnam(sys_get_temp_dir(), 'hra-bad-') . '.xlsx';
        file_put_contents($bad, 'this is not a workbook');
        $this->tmpFiles[] = $bad;
        $res = $this->post(route('hra.import.analyse'), ['file' => new UploadedFile($bad, 'x.xlsx', null, null, true)], ['Accept' => 'application/json']);
        $this->assertContains($res->status(), [200, 422]);
        if ($res->status() === 200) {
            $this->assertFalse($res->json('report.ok'));
        }
        $this->assertSame($before, $this->snapshot());
    }

    // -------------------------------------------------------------- alerts

    public function test_alert_command_thresholds_recipients_and_dedupe(): void
    {
        $boss = $this->employee($this->company, 'Boss');
        $worker = $this->employee($this->company, 'Worker');
        HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $worker->id, 'superior_employee_id' => $boss->id]);
        $hrStaff = $this->staff($this->company, ['manage-hr-advanced']);
        $plainStaff = $this->staff($this->company, ['view-hra-profiles']);

        $today = now()->startOfDay();
        $far = $this->doc($worker, 'qid', $today->copy()->addDays(120)->toDateString());          // too early
        $d90 = $this->doc($this->employee($this->company, 'W90'), 'qid', $today->copy()->addDays(90)->toDateString());
        $d45 = $this->doc($this->employee($this->company, 'W45'), 'qid', $today->copy()->addDays(45)->toDateString());
        $d30 = $this->doc($worker, 'passport', $today->copy()->addDays(30)->toDateString());
        $gone = $this->doc($this->employee($this->company, 'Gone'), 'qid', $today->copy()->subDays(4)->toDateString());
        $old = $this->doc($worker, 'health_card', $today->copy()->subDays(100)->toDateString(), ['is_current' => false, 'version' => 1]); // history is never alerted
        $foreign = $this->doc($this->employee($this->other), 'qid', $today->copy()->addDays(30)->toDateString());

        $this->artisan('hra:document-alerts', ['--company' => $this->company->id, '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, HrDocumentAlert::count(), 'Dry run saves nothing');

        $this->artisan('hra:document-alerts', ['--company' => $this->company->id])->assertSuccessful();
        $alerts = HrDocumentAlert::where('created_by', $this->company->id)->get();
        $this->assertSame($this->company->id, (int) $alerts->first()->created_by);
        $this->assertFalse($alerts->contains('document_id', $far->id));
        $this->assertFalse($alerts->contains('document_id', $old->id));
        $this->assertFalse($alerts->contains('document_id', $foreign->id));
        $hrIds = [$this->company->id, $hrStaff->id];
        foreach ([[$d90, 90], [$d45, 60], [$gone, 0]] as [$doc, $threshold]) {
            $rows = $alerts->where('document_id', $doc->id);
            $this->assertEqualsCanonicalizing($hrIds, $rows->pluck('recipient_user_id')->map(fn ($i) => (int) $i)->all());
            $this->assertSame([$threshold], $rows->pluck('threshold_days')->unique()->values()->all());
            $this->assertSame(['hr'], $rows->pluck('recipient_type')->unique()->values()->all());
        }
        $this->assertFalse($alerts->contains('recipient_user_id', $plainStaff->id));
        // At 30 days the employee and the direct superior are told as well.
        $rows = $alerts->where('document_id', $d30->id);
        $this->assertEqualsCanonicalizing(['hr', 'hr', 'employee', 'superior'], $rows->pluck('recipient_type')->all());
        $this->assertSame((int) $worker->user_id, (int) $rows->firstWhere('recipient_type', 'employee')->recipient_user_id);
        $this->assertSame((int) $boss->user_id, (int) $rows->firstWhere('recipient_type', 'superior')->recipient_user_id);

        // Running again the same day sends nothing new.
        $count = $alerts->count();
        $this->artisan('hra:document-alerts', ['--company' => $this->company->id])->assertSuccessful();
        $this->assertSame($count, HrDocumentAlert::where('created_by', $this->company->id)->count());

        // The next threshold is a new alert: the 45-day document reaches 30 days.
        $d45->update(['expiry_date' => $today->copy()->addDays(30)->toDateString()]);
        $this->artisan('hra:document-alerts', ['--company' => $this->company->id])->assertSuccessful();
        $this->assertSame(5, HrDocumentAlert::where('document_id', $d45->id)->count()); // 2 HR at 60 days, then 2 HR + the employee at 30
        $this->assertTrue(HrDocumentAlert::where('document_id', $d45->id)->where('threshold_days', 30)->where('recipient_type', 'employee')->exists());

        // Without --company the other company is handled too.
        $this->artisan('hra:document-alerts')->assertSuccessful();
        $this->assertTrue(HrDocumentAlert::where('document_id', $foreign->id)->where('recipient_user_id', $this->other->id)->exists());

        // The employee sees only their own alerts, can mark them read, and another user's list is separate.
        User::whereKey($worker->user_id)->update(['is_enable_login' => 1, 'email_verified_at' => now()]); // HR enabled sign-in
        $this->signIn(User::find($worker->user_id));
        $mine = $this->props(route('hra.alerts.index'));
        $this->assertSame(1, $mine['unread']);
        $this->assertSame(30, $mine['alerts'][0]['threshold_days']);
        $this->assertSame('employee', $mine['alerts'][0]['recipient_type']);
        $this->assertArrayNotHasKey('number', $mine['alerts'][0]);
        $this->post(route('hra.alerts.read'))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->props(route('hra.alerts.index'))['unread']);
        $this->signIn($hrStaff);
        $this->assertGreaterThan(3, $this->props(route('hra.alerts.index'))['unread']);
    }

    // ------------------------------------------------------ security review fixes

    public function test_profile_update_and_import_never_change_a_user_who_can_sign_in(): void
    {
        $e = $this->employee($this->company, 'Active');
        $user = User::find($e->user_id);
        $user->update(['is_enable_login' => 1, 'email' => 'real-person@example.test', 'name' => 'Real Name']);
        HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $e->id]);

        $this->put(route('hra.employees.update', $e->id), ['name' => 'Hijack', 'email' => 'attacker@example.test', 'mobile_no' => '123', 'file_no' => 'F7'])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame('real-person@example.test', $user->email);
        $this->assertSame('Real Name', $user->name);
        $this->assertNull($user->mobile_no);
        $this->assertSame('F7', HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $e->id)->value('file_no'));

        // A login-disabled user is updated, and the email change is audited with the value hidden.
        $quiet = $this->employee($this->company, 'Quiet');
        $this->put(route('hra.employees.update', $quiet->id), ['name' => 'Quiet New', 'email' => 'quiet@example.test'])->assertSessionHasNoErrors();
        $this->assertSame('quiet@example.test', User::find($quiet->user_id)->email);
        $log = HrAuditLog::forCompany($this->company->id)->where('auditable_type', User::class)->where('field', 'email')->firstOrFail();
        $this->assertSame('****', $log->new_value);

        // Import: same rule, with a warning.
        $rows = $this->goodRows();
        $first = Employee::create(['employee_id' => 'T-1001', 'basic_salary' => 1, 'creator_id' => $this->company->id, 'created_by' => $this->company->id,
            'user_id' => User::create(['name' => 'Locked', 'email' => 'locked@example.test', 'password' => bcrypt('x'), 'type' => 'staff', 'created_by' => $this->company->id, 'is_enable_login' => 1])->id]);
        $res = $this->postImport('hra.import.confirm', $this->workbook($rows));
        $this->assertTrue($res->json('report.committed'));
        $this->assertTrue(collect($res->json('report.issues'))->contains('type', 'user_not_updated'));
        $locked = User::find($first->user_id);
        $this->assertSame('locked@example.test', $locked->email);
        $this->assertSame('Locked', $locked->name);
        $this->assertSame('29800000001', $first->fresh()->qid_number); // the rest of the row still applies
    }

    public function test_import_audits_employee_changes_with_hidden_values_and_needs_sensitive_permission(): void
    {
        $this->postImport('hra.import.confirm', $this->workbook($this->goodRows()))->assertOk();
        $cid = $this->company->id;
        $fields = HrAuditLog::forCompany($cid)->where('auditable_type', Employee::class)->pluck('new_value', 'field');
        $this->assertSame('****', $fields['qid_number']);
        $this->assertSame('****', $fields['basic_salary']);
        $this->assertSame('****', $fields['date_of_birth'] ?? '****');
        $this->assertFalse(HrAuditLog::forCompany($cid)->where('new_value', 'like', '%29800000001%')->exists());

        // Without view-hra-sensitive-data there is no import at all (and so no salary figures in a report).
        $staff = $this->staff($this->company, ['import-hra-data', 'view-hra-profiles']);
        $this->signIn($staff);
        $before = $this->snapshot();
        $this->post(route('hra.import.analyse'), ['file' => $this->upload($this->workbook($this->goodRows()))])->assertSessionHas('error');
        $this->assertSame($before, $this->snapshot());
        $this->get(route('hra.import.index'))->assertSessionHas('error');
    }

    public function test_workbook_that_unpacks_too_large_is_refused_without_loading(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'hra-bomb-') . '.xlsx';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('xl/worksheets/sheet1.xml', str_repeat('0', 60 * 1024 * 1024)); // compresses to a few KB
        $zip->close();
        $this->tmpFiles[] = $path;
        $this->assertLessThan(1024 * 1024, filesize($path));

        $before = $this->snapshot();
        $res = $this->post(route('hra.import.analyse'), ['file' => new UploadedFile($path, 'bomb.xlsx', 'application/zip', null, true)], ['Accept' => 'application/json']);
        $res->assertOk();
        $this->assertFalse($res->json('report.ok'));
        $this->assertSame('unreadable_file', $res->json('report.issues.0.type'));
        $this->assertSame($before, $this->snapshot());
    }

    public function test_import_failure_log_has_no_exception_message(): void
    {
        $this->mock(\Workdo\HrAdvanced\Services\Import\HrImportService::class, function ($mock) {
            $mock->shouldReceive('run')->andThrow(new \RuntimeException('SQL bindings 29800000001 secret@example.test'));
        });
        \Illuminate\Support\Facades\Log::shouldReceive('error')->once()->withArgs(function ($message, $context = []) {
            return !str_contains($message . json_encode($context), '29800000001') && !str_contains($message . json_encode($context), 'secret@')
                && ($context['exception'] ?? null) === \RuntimeException::class && ($context['company'] ?? null) === $this->company->id;
        });
        $this->postImport('hra.import.confirm', $this->workbook($this->goodRows()))->assertStatus(500);
    }

    public function test_superior_must_be_in_users_establishment_scope_and_routes_are_throttled(): void
    {
        $estA = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'SA']);
        $estB = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'SB']);
        $mine = $this->employee($this->company);
        $theirs = $this->employee($this->company);
        HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $mine->id, 'establishment_id' => $estA->id]);
        HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $theirs->id, 'establishment_id' => $estB->id]);
        $limited = $this->staff($this->company, ['view-hra-profiles', 'edit-hra-profiles']);
        DB::table('hra_user_establishments')->insert(['user_id' => $limited->id, 'establishment_id' => $estA->id, 'created_by' => $this->company->id]);

        $this->signIn($limited);
        $this->put(route('hra.employees.update', $mine->id), ['name' => 'Mine', 'superior_employee_id' => $theirs->id])->assertSessionHasErrors('superior_employee_id');
        $this->signIn($this->company);
        $this->put(route('hra.employees.update', $mine->id), ['name' => 'Mine', 'superior_employee_id' => $theirs->id])->assertSessionHasNoErrors();

        $routes = \Illuminate\Support\Facades\Route::getRoutes();
        $this->assertContains('throttle:10,1', $routes->getByName('hra.employees.export')->gatherMiddleware());
        $this->assertContains('throttle:60,1', $routes->getByName('hra.documents.download')->gatherMiddleware());
    }

    public function test_plain_status_column_is_the_employee_status_and_never_a_covid_document(): void
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->fromArray([['Salary No.', 'Name', 'Status', 'Nationality', 'Grade', 'Type', 'Date', 'Rating'], ['T-7', 'Plain Person', 'on leave', 'Testland', 'Staff', 'x', '2026-01-01', 'Good']], null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'hra-plain-') . '.xlsx';
        (new Xlsx($book))->save($path);
        $this->tmpFiles[] = $path;

        $res = $this->postImport('hra.import.confirm', $path);
        $this->assertTrue($res->json('report.committed'), json_encode($res->json('report.issues')));
        $this->assertSame('Status', $res->json('report.columns.status'));
        $this->assertArrayNotHasKey('covid_status', $res->json('report.columns'));
        $this->assertArrayNotHasKey('health_card_type', $res->json('report.columns'));
        $e = Employee::where('created_by', $this->company->id)->where('employee_id', 'T-7')->firstOrFail();
        $this->assertSame('on_leave', HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $e->id)->value('status'));
        $this->assertSame(0, HrDocument::forCompany($this->company->id)->where('employee_id', $e->id)->count());
        $this->assertSame(0, DB::table('hra_performance_reviews')->where('employee_id', $e->id)->count());
    }

    public function test_import_posts_redirect_to_the_import_page_and_failures_come_back_with_an_error(): void
    {
        $path = $this->workbook($this->goodRows());
        $this->post(route('hra.import.analyse'), ['file' => $this->upload($path)])->assertRedirect(route('hra.import.index'));
        $first = $this->props(route('hra.import.index'));
        $this->assertSame('dry_run', $first['mode']);
        $this->assertTrue($first['report']['ok']);
        $second = $this->props(route('hra.import.index'));
        $this->assertNull($second['report']); // read once

        $this->post(route('hra.import.confirm'), ['file' => $this->upload($path)])->assertRedirect(route('hra.import.index'));
        $this->assertTrue($this->props(route('hra.import.index'))['report']['committed']);

        // Not an xlsx / no file: back to the import page with validation errors, not a 405.
        $this->post(route('hra.import.analyse'), ['file' => UploadedFile::fake()->createWithContent('a.csv', "a,b\n1,2")])
            ->assertRedirect(route('hra.import.index'))->assertSessionHasErrors('file');
        $this->post(route('hra.import.confirm'), [])->assertRedirect(route('hra.import.index'))->assertSessionHasErrors('file');

        // A file that is named .xlsx but is not a workbook: the report says so on the import page.
        $bad = tempnam(sys_get_temp_dir(), 'hra-bad-') . '.xlsx';
        file_put_contents($bad, 'this is not a workbook');
        $this->tmpFiles[] = $bad;
        $this->post(route('hra.import.analyse'), ['file' => new UploadedFile($bad, 'x.xlsx', null, null, true)])->assertRedirect(route('hra.import.index'));
        $report = $this->props(route('hra.import.index'))['report'] ?? null;
        if ($report !== null) {
            $this->assertFalse($report['ok']);
            $this->assertSame('unreadable_file', $report['issues'][0]['type']);
        }
    }

    public function test_audit_log_rows_are_readable(): void
    {
        $grade = HrMaster::createForCompany($this->company->id, ['type' => 'grade', 'name_en' => 'Senior']);
        $est = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Main Est']);
        $e = $this->employee($this->company);
        $profile = HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $e->id]);
        $profile->update(['grade_id' => $grade->id, 'establishment_id' => $est->id, 'iban' => 'QA58DOHB00001234567890ABCDEFG']);
        $this->doc($e, 'qid', '2030-01-01', ['number' => 'SECRET123456']);

        $rows = collect($this->props(route('hra.audit.index', ['employee_id' => $e->id]))['logs']['data']);
        $g = $rows->firstWhere('field', 'grade_id');
        $this->assertSame('Grade', $g['field_label']);
        $this->assertSame('Profile', $g['record_label']);
        $this->assertSame('Senior', $g['new_value']);
        $this->assertSame('Main Est', $rows->firstWhere('field', 'establishment_id')['new_value']);
        $this->assertSame('Establishment', $rows->firstWhere('field', 'establishment_id')['field_label']);
        $this->assertSame('****', $rows->firstWhere('field', 'iban')['new_value']);
        $number = $rows->firstWhere('field', 'number');
        $this->assertSame('Document', $number['record_label']);
        $this->assertSame('****', $number['new_value']);
        $this->assertStringNotContainsString('SECRET123456', json_encode($rows));
    }

    public function test_alert_thresholds_helper(): void
    {
        $service = new \Workdo\HrAdvanced\Services\DocumentAlertService();
        foreach ([[100, null], [90, 90], [75, 90], [61, 90], [60, 60], [31, 60], [30, 30], [1, 30], [0, 0], [-1, 0], [-400, 0]] as [$days, $expected]) {
            $this->assertSame($expected, $service->thresholdFor($days, [90, 60, 30]), "days {$days}");
        }
        $this->assertSame(120, $service->thresholdFor(110, [120, 30]));
    }
}
