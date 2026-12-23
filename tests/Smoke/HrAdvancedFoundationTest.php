<?php

namespace Tests\Smoke;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Database\Seeders\DocumentTypeSeeder;
use Workdo\HrAdvanced\Models\HrAuditLog;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrEstablishment;
use Workdo\HrAdvanced\Models\HrPassportMovement;
use Workdo\HrAdvanced\Services\EstablishmentScope;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/** HR Advanced Release 1 foundation: schema, masking, audit log, establishment scope, document status, tenant isolation. */
class HrAdvancedFoundationTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('hra_documents')) {
            $this->markTestSkipped('Run the HrAdvanced migrations first.');
        }
        foreach (['view-hra-sensitive-data'] as $p) {
            if (!Permission::where('name', $p)->exists()) {
                $this->markTestSkipped("Permission {$p} missing (run HrAdvanced PermissionTableSeeder).");
            }
        }
        $this->company = $this->makeCompany('hra-a');
        $this->other = $this->makeCompany('hra-b');
        $this->be($this->company);
    }

    private function makeCompany(string $slug): User
    {
        return User::create([
            'name' => 'HRA ' . $slug, 'email' => $slug . '-' . uniqid() . '@example.test', 'password' => bcrypt('x-' . uniqid()),
            'type' => 'company', 'is_enable_login' => 0,
        ]);
    }

    private function employee(User $company, array $extra = []): Employee
    {
        return Employee::create($extra + ['employee_id' => 'E' . uniqid(), 'basic_salary' => 5000, 'creator_id' => $company->id, 'created_by' => $company->id]);
    }

    private function doc(Employee $e, ?string $expiry, int $companyId = null): HrDocument
    {
        $type = HrDocumentType::forCompany($e->created_by)->where('code', 'passport')->first()
            ?? HrDocumentType::createForCompany($e->created_by, ['code' => 'passport', 'name_en' => 'Passport']);
        // version is unique per employee and type; older rows are history
        $version = (int) HrDocument::where('employee_id', $e->id)->where('document_type_id', $type->id)->max('version') + 1;
        return HrDocument::createForCompany($companyId ?? $e->created_by, ['employee_id' => $e->id, 'document_type_id' => $type->id, 'number' => 'P1234567890', 'expiry_date' => $expiry, 'version' => $version]);
    }

    public function test_tables_exist(): void
    {
        foreach (['hra_establishments', 'hra_masters', 'hra_employee_profiles', 'hra_salary_history', 'hra_performance_reviews', 'hra_document_types',
            'hra_documents', 'hra_document_alerts', 'hra_passport_movements', 'hra_user_establishments', 'hra_audit_logs'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
            if ($t !== 'hra_user_establishments') {
                $this->assertTrue(Schema::hasColumn($t, 'created_by'), "$t created_by");
            }
        }
    }

    public function test_masking_with_and_without_permission(): void
    {
        $this->assertSame('****7890', SensitiveDataMasker::mask('P1234567890'));
        $this->assertSame('****', SensitiveDataMasker::mask('5000.00'));
        $this->assertNull(SensitiveDataMasker::mask(null));

        $staff = User::create(['name' => 'Staff', 'email' => 'st-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff', 'created_by' => $this->company->id]);
        $data = ['qid_number' => '29850000001', 'iban' => 'QA58DOHB00001234567890ABCDEFG', 'basic_salary' => 5000, 'name' => 'Visible'];

        $masked = SensitiveDataMasker::maskArray($data, null, $staff);
        $this->assertSame('****0001', $masked['qid_number']);
        $this->assertSame('****DEFG', $masked['iban']);
        $this->assertSame('****', $masked['basic_salary']);
        $this->assertSame('Visible', $masked['name']);

        $staff->givePermissionTo('view-hra-sensitive-data');
        $staff = $staff->fresh();
        $this->assertSame($data, SensitiveDataMasker::maskArray($data, null, $staff));
        $this->assertSame('P1234567890', SensitiveDataMasker::value('P1234567890', $staff));
    }

    public function test_audit_log_written_with_masked_sensitive_values(): void
    {
        $e = $this->employee($this->company);
        $profile = HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $e->id, 'iban' => 'QA58DOHB00001234567890ABCDEFG', 'file_no' => 'F-1']);
        $profile->update(['iban' => 'QA00NEWBANK0000000000000001', 'file_no' => 'F-2', 'contract_salary' => 7500]);

        $iban = HrAuditLog::forCompany($this->company->id)->where('auditable_id', $profile->id)->where('field', 'iban')->orderByDesc('id')->first();
        $this->assertSame('****', $iban->old_value);
        $this->assertSame('****', $iban->new_value);
        $this->assertSame($this->company->id, $iban->changed_by);
        $this->assertSame($e->employee_id, $iban->employee_label);

        $file = HrAuditLog::forCompany($this->company->id)->where('auditable_id', $profile->id)->where('field', 'file_no')->orderByDesc('id')->first();
        $this->assertSame('F-1', $file->old_value);
        $this->assertSame('F-2', $file->new_value);

        $salary = HrAuditLog::forCompany($this->company->id)->where('auditable_id', $profile->id)->where('field', 'contract_salary')->first();
        $this->assertSame('****', $salary->new_value);
        $this->assertNull(HrAuditLog::where('new_value', 'like', '%QA00NEWBANK%')->first());

        $doc = $this->doc($e, '2027-01-01');
        $doc->update(['number' => 'P9999999999']);
        $n = HrAuditLog::forCompany($this->company->id)->where('auditable_type', HrDocument::class)->where('field', 'number')->orderByDesc('id')->first();
        $this->assertSame('****', $n->old_value);
        $this->assertSame('****', $n->new_value);

        // The log survives the employee being deleted.
        $before = HrAuditLog::forCompany($this->company->id)->count();
        $e->delete();
        $this->assertGreaterThanOrEqual($before, HrAuditLog::forCompany($this->company->id)->count());
        $this->assertNull(HrAuditLog::forCompany($this->company->id)->where('auditable_id', $profile->id)->first()->employee_id);
        $this->assertNotNull(HrAuditLog::forCompany($this->company->id)->where('auditable_id', $profile->id)->first()->employee_label);
    }

    public function test_establishment_scope(): void
    {
        $a = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Est A']);
        $b = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Est B']);
        $foreign = HrEstablishment::createForCompany($this->other->id, ['name_en' => 'Est X']);
        $e1 = $this->employee($this->company);
        $e2 = $this->employee($this->company);
        HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $e1->id, 'establishment_id' => $a->id]);
        HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $e2->id, 'establishment_id' => $b->id]);

        $hr = User::create(['name' => 'HR', 'email' => 'hr-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff', 'created_by' => $this->company->id]);

        // No rows: sees everything.
        $this->assertNull(EstablishmentScope::allowedIds($hr, $this->company->id));
        $this->assertSame(2, EstablishmentScope::applyToEmployees(Employee::where('created_by', $this->company->id), $hr, $this->company->id)->count());

        // Assigned to A (plus a foreign establishment that must be ignored).
        \DB::table('hra_user_establishments')->insert([
            ['user_id' => $hr->id, 'establishment_id' => $a->id, 'created_by' => $this->company->id],
            ['user_id' => $hr->id, 'establishment_id' => $foreign->id, 'created_by' => $this->company->id],
        ]);
        $this->assertSame([$a->id], EstablishmentScope::allowedIds($hr, $this->company->id));
        $this->assertSame([$e1->id], EstablishmentScope::applyToEmployees(Employee::where('created_by', $this->company->id), $hr, $this->company->id)->pluck('id')->all());
        $this->assertSame(1, EstablishmentScope::apply(HrEmployeeProfile::forCompany($this->company->id), $hr, $this->company->id)->count());
        $this->assertTrue(EstablishmentScope::allows($hr, $this->company->id, $a->id));
        $this->assertFalse(EstablishmentScope::allows($hr, $this->company->id, $b->id));
        $this->assertFalse(EstablishmentScope::allows($hr, $this->company->id, null));
    }

    public function test_document_status_thresholds(): void
    {
        $e = $this->employee($this->company);
        $cases = [91 => 'valid', 90 => 'expiring_90', 61 => 'expiring_90', 60 => 'expiring_60', 31 => 'expiring_60', 30 => 'expiring_30', 0 => 'expiring_30', -1 => 'expired'];
        foreach ($cases as $days => $status) {
            $d = $this->doc($e, now()->addDays($days)->toDateString());
            $this->assertSame($days, $d->days_to_expiry, "days $days");
            $this->assertSame($status, $d->status, "status at $days days");
        }
        $this->assertSame('valid', $this->doc($e, null)->status);
        $this->assertNull($this->doc($e, null)->days_to_expiry);
    }

    public function test_calculated_profile_fields(): void
    {
        $e = $this->employee($this->company, ['date_of_birth' => now()->subYears(30)->subDays(5)->toDateString(), 'date_of_joining' => now()->subYears(2)->toDateString(), 'basic_salary' => 5000]);
        $p = HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $e->id, 'accommodation_allowance' => 1000, 'transport_allowance' => 500, 'other_allowance' => 250.50, 'mobile_allowance' => 100,
            'old_salary' => 4000, 'increment_amount' => 400]);
        $this->assertSame(30, $p->age);
        $this->assertSame(2.0, $p->service_years);
        $this->assertSame(6850.50, $p->total_salary);
        $this->assertSame(10.0, $p->increment_percentage);
        $this->assertNull(HrEmployeeProfile::createForCompany($this->company->id, ['employee_id' => $this->employee($this->company)->id])->increment_percentage);
    }

    public function test_passport_current_holder(): void
    {
        $e = $this->employee($this->company);
        $cid = $this->company->id;
        $this->assertNull(HrPassportMovement::currentHolder($e->id, $cid));
        HrPassportMovement::createForCompany($cid, ['employee_id' => $e->id, 'action' => 'in', 'holder' => 'hr_safe', 'moved_at' => '2026-01-01 09:00:00']);
        HrPassportMovement::createForCompany($cid, ['employee_id' => $e->id, 'action' => 'out', 'holder' => 'pro', 'moved_at' => '2026-02-01 09:00:00']);
        $this->assertSame('pro', HrPassportMovement::currentHolder($e->id, $cid));
        HrPassportMovement::createForCompany($cid, ['employee_id' => $e->id, 'action' => 'in', 'holder' => 'hr_safe', 'moved_at' => '2026-03-01 09:00:00']);
        $this->assertSame('hr_safe', HrPassportMovement::currentHolder($e->id, $cid));
        $this->assertNull(HrPassportMovement::currentHolder($e->id, $this->other->id));
    }

    public function test_tenant_isolation_and_default_document_types(): void
    {
        DocumentTypeSeeder::seedForCompany($this->company->id);
        DocumentTypeSeeder::seedForCompany($this->company->id); // idempotent
        $this->assertSame(8, HrDocumentType::forCompany($this->company->id)->count());
        $this->assertSame(0, HrDocumentType::forCompany($this->other->id)->count());
        $this->assertSame([90, 60, 30], HrDocumentType::forCompany($this->company->id)->where('code', 'qid')->first()->alert_days);

        $e = $this->employee($this->company);
        $this->doc($e, '2027-01-01');
        $this->assertSame(0, HrDocument::forCompany($this->other->id)->count());
        $this->assertSame(1, HrDocument::forCompany($this->company->id)->count());

        $est = HrEstablishment::createForCompany($this->company->id, ['name_en' => 'Mine']);
        $this->assertSame(0, HrEstablishment::forCompany($this->other->id)->count());
        $this->assertSame(1, HrEstablishment::forCompany($this->company->id)->count());

        // created_by is not mass-assignable on models that take request data.
        $est2 = new HrEstablishment(['name_en' => 'X', 'created_by' => $this->other->id]);
        $this->assertNull($est2->created_by);
    }
}
