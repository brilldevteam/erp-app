<?php

namespace Tests\Smoke;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditPresenter;
use App\Services\Audit\AuditTrail;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The audit trail screen: permission, company, salaries, filters, values in words, PDF and Excel. */
class AuditTrailReportTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private const OTHER = 664;

    private const BATCH = '00000000-0000-4000-8000-0000000000a1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        app()->setLocale('en');
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    /** A staff user of the company whose role has only these permissions. */
    private function staff(array $permissions): User
    {
        $role = (new Role())->forceFill(['name' => 'audit-report-'.uniqid(), 'guard_name' => 'web', 'label' => 'Audit test', 'created_by' => self::COMPANY]);
        $role->save();
        $role->givePermissionTo($permissions);
        $user = User::factory()->make()->forceFill(['type' => $role->name, 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'email_verified_at' => now()]);
        $user->save();
        $user->assignRole($role);

        return $user;
    }

    private function log(array $values = []): AuditLog
    {
        return AuditLog::create($values + [
            'company_id' => self::COMPANY, 'user_id' => self::COMPANY, 'user_name' => 'Owner', 'document_type' => 'sales_invoice', 'document_id' => 900001,
            'document_number' => 'REPORT-1', 'action' => 'changed', 'old_values' => ['status' => 'draft'], 'new_values' => ['status' => 'partially_paid'],
            'source' => 'screen', 'batch_id' => self::BATCH, 'created_at' => '2031-01-10 10:00:00',
        ]);
    }

    private function listed(array $filters): array
    {
        return array_column($this->getJson(route('double-entry.audit-trail.list', $filters))->assertOk()->json('rows'), 'id');
    }

    private function change(AuditLog $log, string $field): array
    {
        $changes = $this->getJson(route('double-entry.audit-trail.show', $log->id))->assertOk()->json('changes');

        return collect($changes)->firstWhere('field', $field);
    }

    public function test_every_address_needs_the_permission_and_there_is_no_address_that_changes_a_record(): void
    {
        $log = $this->log();
        $this->signIn($this->staff(['manage-double-entry', 'manage-double-entry-reports', 'view-any-payrolls']));
        $last = DB::table('audit_logs')->max('id');

        foreach (['index', 'list', 'print', 'excel'] as $name) {
            $this->getJson(route("double-entry.audit-trail.{$name}"))->assertForbidden();
        }
        $this->getJson(route('double-entry.audit-trail.show', $log->id))->assertForbidden();
        $this->assertSame([], $this->getJson(route('double-entry.reports.finance.catalogue'))->assertOk()->json('pages'));
        // A refused request leaves no record.
        $this->assertSame($last, DB::table('audit_logs')->max('id'));

        $routes = collect(app('router')->getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'audit-trail'));
        $this->assertCount(5, $routes);
        $this->assertSame(['GET', 'HEAD'], $routes->flatMap->methods()->unique()->values()->all());
    }

    public function test_the_screen_and_the_report_list_open(): void
    {
        $this->log();
        $this->get(route('double-entry.audit-trail.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('DoubleEntry/AuditTrail/Index', false)
            ->where('seesSalaries', true)
            ->where('users', fn ($users) => collect($users)->contains(fn ($user) => $user['value'] === (string) self::COMPANY))
            ->where('types', fn ($types) => collect($types)->contains(['value' => 'sales_invoice', 'label' => 'Sales Invoice'])));
        $this->assertSame('Audit Trail', $this->getJson(route('double-entry.reports.finance.catalogue'))->assertOk()->json('pages.0.title'));
    }

    public function test_another_company_cannot_be_reached_in_any_way(): void
    {
        $own = $this->log();
        $foreign = $this->log(['company_id' => self::OTHER, 'user_id' => self::OTHER, 'user_name' => 'Foreign user', 'document_number' => 'FOREIGN-1', 'document_type' => 'foreign_type']);

        $this->getJson(route('double-entry.audit-trail.show', $foreign->id))->assertNotFound();
        $this->assertSame([$own->id], $this->listed(['batch_id' => self::BATCH]));
        $this->assertSame([], $this->listed(['user_id' => self::OTHER]));
        $this->assertSame([], $this->listed(['type' => 'foreign_type', 'document_id' => 900001]));
        $this->assertSame(1, $this->getJson(route('double-entry.audit-trail.show', $own->id))->json('batch_count'));
        $screen = $this->get(route('double-entry.audit-trail.index'))->getContent();
        $print = $this->get(route('double-entry.audit-trail.print', ['batch_id' => self::BATCH, 'user_id' => self::OTHER]))->assertOk()->getContent();
        foreach ([$screen, $print] as $content) {
            $this->assertStringNotContainsString('Foreign user', $content);
            $this->assertStringNotContainsString('FOREIGN-1', $content);
            $this->assertStringNotContainsString('foreign_type', $content);
        }

        // A name is read only from the own company.
        $customer = User::where('created_by', self::OTHER)->firstOrFail();
        $change = $this->change($this->log(['new_values' => ['customer_id' => $customer->id]]), 'customer_id');
        $this->assertSame('#'.$customer->id, $change['new']);
    }

    public function test_salary_records_stay_hidden_without_a_count_and_opening_one_is_recorded(): void
    {
        $salary = $this->log(['document_type' => 'payroll_entry', 'document_number' => 'SALARY-1', 'is_restricted' => true, 'new_values' => ['net_pay' => '9876.00']]);

        $this->getJson(route('double-entry.audit-trail.show', $salary->id))->assertOk();
        $opened = AuditLog::withRestricted()->orderByDesc('id')->first();
        $this->assertSame(['audit_trail', 'opened', $salary->id, true], [$opened->document_type, $opened->action, $opened->document_id, $opened->is_restricted]);
        // Opening that record causes no further one, and neither does an ordinary record or the list.
        $this->getJson(route('double-entry.audit-trail.show', $opened->id))->assertOk();
        $this->getJson(route('double-entry.audit-trail.show', $this->log()->id))->assertOk();
        $this->assertContains($salary->id, $this->listed(['batch_id' => self::BATCH]));
        $this->assertSame(1, AuditLog::withRestricted()->where('document_type', 'audit_trail')->where('id', '>=', $opened->id)->count());

        $this->signIn($this->staff(['view-audit-trail']));
        $this->getJson(route('double-entry.audit-trail.show', $salary->id))->assertNotFound();
        $this->getJson(route('double-entry.audit-trail.show', $opened->id))->assertNotFound();
        $list = $this->getJson(route('double-entry.audit-trail.list', ['number' => 'SALARY-1']))->assertOk();
        $this->assertSame([[], 0], [$list->json('rows'), $list->json('pagination.total')]);
        $this->get(route('double-entry.audit-trail.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('seesSalaries', false));
        $this->get(route('double-entry.audit-trail.print', ['number' => 'SALARY-1']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rows', [])
            ->where('notes.0', 'Salary and payroll records are not shown, because you do not have the permission for payroll.'));
    }

    public function test_filters_pages_and_the_timezone_of_the_user(): void
    {
        $first = $this->log(['created_at' => '2031-01-10 02:00:00']);
        $second = $this->log(['action' => 'deleted', 'source' => 'import', 'impersonator_id' => 1]);

        $period = ['from' => '2031-01-10', 'to' => '2031-01-10'];
        $this->assertSame([$second->id, $first->id], $this->listed($period));
        // 02:00 in Colombo is still the evening of the day before in Doha.
        $this->assertSame([$second->id], $this->listed($period + ['timezone' => 'Asia/Qatar', 'source' => 'import']));
        $this->assertNotContains($first->id, $this->listed($period + ['timezone' => 'Asia/Qatar']));
        $this->assertSame([$second->id], $this->listed($period + ['action' => 'deleted']));
        $this->assertSame([$second->id, $first->id], $this->listed(['type' => 'sales_invoice', 'document_id' => 900001]));

        $row = $this->getJson(route('double-entry.audit-trail.list', $period))->json('rows.0');
        $this->assertSame('Logged in by '.User::findOrFail(1)->name, $row['acting']);
        $this->assertSame(['Deleted', 'Import', 'Sales Invoice'], [$row['action'], $row['source'], $row['type']]);

        foreach ([['from' => '2031-02-01', 'to' => '2031-01-01'], ['from' => 'x'], ['batch_id' => '1'], ['source' => 'x'], ['document_id' => 1], ['timezone' => 'x'], ['page' => 0]] as $wrong) {
            $this->getJson(route('double-entry.audit-trail.list', $wrong))->assertUnprocessable();
        }

        DB::table('audit_logs')->insert(array_fill(0, 60, ['company_id' => self::COMPANY, 'document_type' => 'tax', 'document_id' => 1, 'document_number' => 'PAGES',
            'action' => 'changed', 'source' => 'screen', 'batch_id' => self::BATCH, 'created_at' => '2031-02-01 00:00:00']));
        $this->assertCount(50, $this->listed(['number' => 'PAGES']));
        $this->assertCount(10, $this->listed(['number' => 'PAGES', 'page' => 2]));
    }

    public function test_values_are_shown_in_words(): void
    {
        $log = $this->log([
            'old_values' => ['status' => 'draft', 'customer_id' => 77, 'currency_code' => AuditTrail::HIDDEN, 'items' => [
                ['product_id' => 5, 'quantity' => '1.00', 'unit_price' => '10.00', 'description' => null], ['product_id' => 5, 'quantity' => '1.00', 'unit_price' => '10.00', 'description' => null],
            ]],
            'new_values' => ['notes' => '<p>First</p><p>Second &amp; third</p>', 'status' => 'partially_paid', 'customer_id' => 78, 'currency_code' => AuditTrail::HIDDEN, 'items' => [
                ['quantity' => '1.00', 'product_id' => 5, 'unit_price' => '10.00', 'description' => null], ['product_id' => 6, 'quantity' => '2.00', 'unit_price' => '10.00', 'description' => null],
            ], 'invoice_date' => '2031-01-10 00:00:00'],
            'labels' => ['customer_id' => [77 => 'Old customer', 78 => 'New customer'], 'product_id' => [5 => 'Coffee']],
        ]);

        $this->assertSame(['Draft', 'Partially Paid'], array_values(array_intersect_key($this->change($log, 'status'), ['old' => 1, 'new' => 1])));
        $this->assertSame(['Customer', 'Old customer', 'New customer'], [$this->change($log, 'customer_id')['label'], $this->change($log, 'customer_id')['old'], $this->change($log, 'customer_id')['new']]);
        $this->assertSame('Not shown', $this->change($log, 'currency_code')['new']);
        $this->assertSame("First\nSecond & third", $this->change($log, 'notes')['new']);
        $this->assertSame('2031-01-10', $this->change($log, 'invoice_date')['new']);

        // Of two equal lines one stayed and one was replaced. An empty column is left out.
        $lines = $this->change($log, 'items');
        $this->assertSame(['Product', 'Quantity', 'Unit Price'], $lines['columns']);
        $this->assertSame(['same', 'removed', 'added'], array_column($lines['rows'], 'state'));
        $this->assertSame(['Coffee', '1.00', '10.00'], $lines['rows'][1]['cells']);
        $this->assertSame(['#6', '2.00', '10.00'], $lines['rows'][2]['cells']);

        $role = $this->log(['document_type' => 'role', 'old_values' => ['permissions' => ['edit-users']], 'new_values' => ['permissions' => ['view-users', 'create-users']]]);
        $this->assertSame(['removed' => ['Edit Users'], 'added' => ['View Users', 'Create Users']], array_intersect_key($this->change($role, 'permissions'), ['removed' => 1, 'added' => 1]));
        $petty = $this->log(['document_type' => 'petty_cash_request', 'old_values' => ['status' => '3'], 'new_values' => ['status' => '1']]);
        $this->assertSame(['Draft', 'Approved'], [$this->change($petty, 'status')['old'], $this->change($petty, 'status')['new']]);
        $user = $this->log(['document_type' => 'user', 'old_values' => ['is_disable' => 0], 'new_values' => ['is_disable' => 1]]);
        $this->assertSame(['No', 'Yes'], [$this->change($user, 'is_disable')['old'], $this->change($user, 'is_disable')['new']]);
    }

    public function test_excel_has_the_filtered_records_as_text_and_the_export_is_recorded(): void
    {
        $this->log(['document_number' => '=1+1', 'new_values' => ['notes' => '+cmd', 'status' => 'posted']]);
        $this->log(['document_number' => 'OTHER', 'document_type' => 'tax']);
        $response = $this->get(route('double-entry.audit-trail.excel', ['type' => 'sales_invoice', 'from' => '2031-01-01', 'timezone' => 'Asia/Qatar']))->assertOk();
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();

        $cells = collect($sheet->toArray(null, false, false, false));
        $head = $cells->search(fn ($row) => $row[0] === 'Date and Time');
        $this->assertSame(['2031-01-10 07:30:00', 'Owner', 'Sales Invoice', '=1+1', 'Changed', 'Screen'], array_slice($cells[$head + 1], 0, 6));
        $this->assertSame('Status: Draft', $cells[$head + 1][6]);
        $this->assertStringContainsString('Notes: +cmd', $cells[$head + 1][7]);
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('D'.($head + 2))->getDataType());
        $this->assertCount($head + 2, $cells);
        $this->assertTrue($cells->contains(fn ($row) => $row[0] === 'Record Type' && $row[1] === 'Sales Invoice'));

        $export = AuditLog::orderByDesc('id')->first();
        $this->assertSame(['audit_trail', 'exported', 0], [$export->document_type, $export->action, $export->document_id]);
        $this->assertEquals(['format' => 'excel', 'records' => 1, 'type' => 'sales_invoice', 'from' => '2031-01-01', 'timezone' => 'Asia/Qatar'], $export->new_values);
    }

    public function test_a_file_says_so_when_it_stops_at_the_limit(): void
    {
        $row = ['company_id' => self::COMPANY, 'document_type' => 'tax', 'document_id' => 1, 'document_number' => 'LIMIT', 'action' => 'changed',
            'source' => 'screen', 'batch_id' => self::BATCH, 'created_at' => '2031-02-01 00:00:00'];
        foreach (array_chunk(array_fill(0, 1001, $row), 500) as $rows) {
            DB::table('audit_logs')->insert($rows);
        }
        $this->get(route('double-entry.audit-trail.print', ['number' => 'LIMIT']))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('DoubleEntry/AuditTrail/Print', false)->has('rows', 1000)->where('notes.0', fn ($note) => str_contains($note, '1,000')));
    }

    public function test_the_screen_speaks_arabic(): void
    {
        app()->setLocale('ar');
        $english = json_decode(json_encode([AuditPresenter::types(), AuditPresenter::actions(), AuditPresenter::sources()]), true);
        foreach ($english as $words) {
            $this->assertSame([], preg_grep('/\p{Arabic}/u', $words, PREG_GREP_INVERT));
        }
        $words = new AuditPresenter();
        foreach (['status', 'customer_id', 'total_amount', 'purchase_order_number', 'categorie_id', 'qid_number'] as $field) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $words->field($field), $field);
        }
    }
}
