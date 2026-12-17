<?php

namespace Tests\Smoke;

use App\Models\AuditLog;
use App\Models\SalesInvoice;
use App\Models\Setting;
use App\Models\User;
use App\Services\Audit\AuditDocuments;
use App\Services\Audit\AuditMasterRecords;
use App\Services\Audit\AuditReportQuery;
use App\Services\Audit\AuditSettings;
use App\Services\Audit\AuditTrail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Workdo\Account\Models\BankAccount;

/** Names, masked values, settings and the one reader of the audit trail. */
class AuditReportQueryTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private const OTHER = 664;

    private AuditTrail $audit;

    private int $lastId;

    protected function setUp(): void
    {
        parent::setUp();
        Auth::setUser(User::findOrFail(self::COMPANY));
        $this->audit = app(AuditTrail::class);
        $this->lastId = (int) DB::table('audit_logs')->max('id');
    }

    private function logs()
    {
        return AuditLog::withRestricted()->where('id', '>', $this->lastId)->orderBy('id')->get();
    }

    private function log(array $values = []): AuditLog
    {
        return AuditLog::create($values + [
            'company_id' => self::COMPANY, 'user_id' => self::COMPANY, 'user_name' => 'Owner', 'document_type' => 'sales_invoice', 'document_id' => 900001,
            'document_number' => 'QUERY-1', 'action' => 'changed', 'new_values' => ['status' => 'posted'], 'source' => 'screen',
            'batch_id' => '00000000-0000-4000-8000-000000000001', 'created_at' => '2031-01-10 10:00:00',
        ]);
    }

    /** A staff user of the company whose role has only these permissions. */
    private function staff(array $permissions): User
    {
        $role = (new Role())->forceFill(['name' => 'audit-test-'.uniqid(), 'guard_name' => 'web', 'label' => 'Audit test', 'created_by' => self::COMPANY]);
        $role->save();
        $role->givePermissionTo($permissions);
        $user = User::factory()->make()->forceFill(['type' => $role->name, 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY]);
        $user->save();
        $user->assignRole($role);

        return $user;
    }

    private function ids($rows): array
    {
        return collect($rows instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $rows->items() : $rows)->pluck('id')->all();
    }

    public function test_names_are_stored_and_stay_after_a_later_change(): void
    {
        $invoice = SalesInvoice::where('created_by', self::COMPANY)->whereNotNull('customer_id')->firstOrFail();
        $old = User::findOrFail($invoice->customer_id);
        $new = User::where('created_by', self::COMPANY)->where('id', '!=', $old->id)->firstOrFail();
        $this->audit->record($invoice, 'changed', fn () => $invoice->update(['customer_id' => $new->id]));
        $name = $old->name;
        DB::table('users')->where('id', $old->id)->update(['name' => 'Renamed later']);

        $names = (new AuditReportQuery(Auth::user()))->names($this->logs()[0]);
        $this->assertSame(['customer_id' => [$old->id => $name, $new->id => $new->name]], array_map(function ($list) use ($old, $new) {
            return [$old->id => $list[$old->id], $new->id => $list[$new->id]];
        }, $names));
    }

    public function test_a_record_without_stored_names_gets_names_of_its_own_company_only(): void
    {
        $own = User::where('created_by', self::COMPANY)->firstOrFail();
        $foreign = User::where('created_by', self::OTHER)->firstOrFail();
        $log = $this->log(['old_values' => ['customer_id' => $foreign->id], 'new_values' => ['customer_id' => $own->id, 'approved_by' => self::COMPANY]]);

        $this->assertEquals(['customer_id' => [$own->id => $own->name], 'approved_by' => [self::COMPANY => Auth::user()->name]],
            (new AuditReportQuery(Auth::user()))->names($log->fresh()));
    }

    public function test_an_account_number_is_stored_with_its_last_digits_only(): void
    {
        $account = BankAccount::where('created_by', self::COMPANY)->firstOrFail();
        DB::table('bank_accounts')->where('id', $account->id)->update(['account_number' => '111122223333', 'iban' => 'QA99']);
        $account->refresh();
        // The last 4 digits stay the same: the record must still say that the number changed.
        $this->audit->record($account, 'changed', fn () => $account->update(['account_number' => '999988883333', 'iban' => null]));

        $log = $this->logs()[0];
        $this->assertEquals(['account_number' => '****3333', 'iban' => '****'], $log->old_values);
        $this->assertEquals(['account_number' => '****3333', 'iban' => null], $log->new_values);
        $this->assertStringNotContainsString('99998888', json_encode(DB::table('audit_logs')->find($log->id)));
    }

    public function test_a_password_change_is_recorded_without_the_password(): void
    {
        $user = $this->staff(['view-audit-trail']);
        $this->audit->record($user, 'changed', fn () => $user->forceFill(['password' => 'a-new-secret', 'name' => 'New name'])->save());

        $log = $this->logs()[0];
        $this->assertSame(['name' => 'New name', 'password' => AuditTrail::HIDDEN], $log->new_values);
        $this->assertStringNotContainsString($user->fresh()->password, json_encode(DB::table('audit_logs')->find($log->id), JSON_UNESCAPED_SLASHES));
        $this->assertSame(self::COMPANY, (int) $log->company_id);
    }

    public function test_the_owner_belongs_to_the_own_company(): void
    {
        $owner = User::findOrFail(self::COMPANY);
        $this->assertNotSame(self::COMPANY, (int) $owner->created_by);
        $this->audit->record($owner, 'changed', fn () => $owner->update(['mobile_no' => '+97400000001']));

        $this->assertSame(self::COMPANY, (int) $this->logs()[0]->company_id);
    }

    public function test_only_listed_settings_are_recorded(): void
    {
        setSetting('tax_number', 'TAX-1');
        setSetting('tax_number', 'TAX-1');
        setSetting('tax_number', 'TAX-2');
        setSetting('ai_api_key', 'never-in-the-trail');
        setSetting('audit_test_new_setting', 'x');

        $logs = $this->logs();
        $this->assertSame(['setting', 'tax_number', 'TAX-2'], [$logs->last()->document_type, $logs->last()->document_number, $logs->last()->new_values['value']]);
        $this->assertSame(['value' => 'TAX-1'], $logs->last()->old_values);
        $this->assertCount(2, $logs);
        $this->assertSame('never-in-the-trail', Setting::where('key', 'ai_api_key')->where('created_by', self::COMPANY)->value('value'));

        $this->expectException(\LogicException::class);
        $this->audit->record(Setting::where('key', 'ai_api_key')->firstOrFail(), 'changed', fn () => null);
    }

    public function test_a_listed_setting_is_not_saved_without_its_record(): void
    {
        setSetting('tax_number', 'TAX-1');
        AuditLog::creating(fn () => throw new \RuntimeException('audit broken'));
        try {
            setSetting('tax_number', 'TAX-2');
            $this->fail('The failure must reach the caller.');
        } catch (\RuntimeException) {
        }
        $this->assertSame('TAX-1', Setting::where('key', 'tax_number')->where('created_by', self::COMPANY)->value('value'));
    }

    public function test_no_listed_field_or_setting_looks_like_a_secret(): void
    {
        $definitions = (new \ReflectionMethod(AuditDocuments::class, 'definitions'))->invoke(null, new SalesInvoice())
            + AuditMasterRecords::definitions(new Setting(['key' => AuditSettings::KEYS[0]])) + AuditMasterRecords::definitions(new User());
        $names = AuditSettings::KEYS;
        foreach ($definitions as $definition) {
            // A field in "hidden" never stores its value.
            $names = array_merge($names, $definition['fields'], $definition['masked'] ?? [], ...array_values($definition['lines'] ?? []), ...[array_keys($definition['sets'] ?? [])]);
        }
        $this->assertContains('account_number', $names);
        $this->assertSame([], array_values(preg_grep('/passw|pwd|secret|token|credential|api|(^|_)(key|pin|otp)(_|$)|Key$/i', $names)));
    }

    public function test_the_trail_needs_its_permission(): void
    {
        $this->assertTrue(Auth::user()->can('view-audit-trail'));
        $this->expectException(AuthorizationException::class);
        new AuditReportQuery($this->staff(['view-any-payrolls']));
    }

    public function test_another_company_is_never_visible(): void
    {
        $own = $this->log();
        $foreign = $this->log(['company_id' => self::OTHER, 'user_id' => self::OTHER, 'user_name' => 'Foreign', 'document_type' => 'foreign_type']);
        $query = new AuditReportQuery(Auth::user());

        $this->assertNull($query->find($foreign->id));
        $this->assertSame($own->id, $query->find($own->id)->id);
        $this->assertSame([$own->id], $this->ids($query->page(['batch_id' => $foreign->batch_id])));
        $this->assertSame([], $this->ids($query->page(['type' => 'foreign_type', 'document_id' => 900001])));
        $this->assertSame([], $this->ids($query->page(['user_id' => self::OTHER])));
        $this->assertSame([$own->id], $this->ids($query->page(['number' => 'QUERY-1'])));
        $this->assertSame([$own->id], $this->ids($query->export(['number' => 'QUERY-1'])));
        $this->assertNotContains('Foreign', $query->users()->all());
        $this->assertNotContains('foreign_type', $query->types()->all());

        // Staff see the company they work for.
        $this->assertSame([$own->id], $this->ids((new AuditReportQuery($this->staff(['view-audit-trail'])))->page(['number' => 'QUERY-1'])));
    }

    public function test_salary_records_need_the_payroll_permission(): void
    {
        $salary = $this->log(['document_type' => 'payroll_entry', 'is_restricted' => true, 'user_id' => 900009, 'user_name' => 'Payroll clerk']);
        $query = new AuditReportQuery($this->staff(['view-audit-trail']));

        $this->assertFalse($query->seesSalaries());
        $this->assertNull($query->find($salary->id));
        $this->assertSame([], $this->ids($query->page(['number' => 'QUERY-1'])));
        $this->assertSame([], $this->ids($query->export(['number' => 'QUERY-1'])));
        $this->assertSame([], $this->ids($query->page(['type' => 'payroll_entry', 'document_id' => 900001])));
        $this->assertSame([], $this->ids($query->page(['batch_id' => $salary->batch_id])));
        $this->assertNotContains('payroll_entry', $query->types()->all());
        $this->assertNotContains('Payroll clerk', $query->users()->all());

        $both = new AuditReportQuery($this->staff(['view-audit-trail', 'view-any-payrolls']));
        $this->assertSame([$salary->id], $this->ids($both->page(['number' => 'QUERY-1'])));
    }

    public function test_filters_order_and_history_of_a_deleted_document(): void
    {
        $first = $this->log();
        $second = $this->log(['action' => 'deleted', 'document_number' => 'QUERY_%2']);
        $later = $this->log(['document_id' => 900002, 'source' => 'import', 'created_at' => '2031-01-11 00:00:00']);
        $query = new AuditReportQuery(Auth::user());

        $this->assertSame([$second->id, $first->id], $this->ids($query->page(['type' => 'sales_invoice', 'document_id' => 900001])));
        $this->assertSame([$later->id, $second->id, $first->id], $this->ids($query->page(['from' => '2031-01-10', 'to' => '2031-01-11'])));
        $this->assertSame([$second->id, $first->id], $this->ids($query->page(['from' => '2031-01-10', 'to' => '2031-01-10'])));
        $this->assertSame([$second->id], $this->ids($query->page(['number' => '_%'])));
        $this->assertSame([$second->id], $this->ids($query->page(['action' => 'deleted', 'from' => '2031-01-01'])));
        $this->assertSame([$later->id], $this->ids($query->page(['source' => 'import', 'type' => 'sales_invoice', 'from' => '2031-01-01'])));
    }

    public function test_an_export_reads_every_record_once_and_stops_at_the_limit(): void
    {
        $row = ['company_id' => self::COMPANY, 'document_type' => 'sales_invoice', 'document_id' => 1, 'document_number' => 'EXPORT', 'action' => 'changed',
            'source' => 'screen', 'batch_id' => '00000000-0000-4000-8000-000000000002', 'created_at' => '2031-02-01 00:00:00'];
        foreach (array_chunk(array_fill(0, AuditReportQuery::EXPORT_LIMIT, $row), 1000) as $rows) {
            DB::table('audit_logs')->insert($rows);
        }
        $query = new AuditReportQuery(Auth::user());
        $ids = $this->ids($query->export(['number' => 'EXPORT'])->collect());
        $this->assertCount(AuditReportQuery::EXPORT_LIMIT, array_unique($ids));
        $this->assertFalse($query->exceedsExportLimit(['number' => 'EXPORT']));

        DB::table('audit_logs')->insert($row);
        $this->assertTrue($query->exceedsExportLimit(['number' => 'EXPORT']));
        $this->assertCount(AuditReportQuery::EXPORT_LIMIT, $query->export(['number' => 'EXPORT'])->collect());
    }
}
