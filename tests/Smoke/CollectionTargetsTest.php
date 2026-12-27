<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Finance phase 2 stage C4 (Shakir #25): Responsible user per customer and monthly collection targets.
 * See docs/plans/finance-phase-2-controls-plan.md.
 */
class CollectionTargetsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    private const PERIOD = ['from_date' => '2031-03-01', 'to_date' => '2031-04-30'];

    private function company(): User
    {
        $company = User::findOrFail(self::COMPANY);
        $this->actingAs($company)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($company->security_version ?? 1))]);

        return $company;
    }

    private function staff(int $company = self::COMPANY, array $permissions = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'C4 Staff '.uniqid(), 'email' => 'c4-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        if ($permissions) {
            $user->givePermissionTo($permissions);
        }

        return $user->fresh();
    }

    /** [customers.id, users.id] */
    private function customer(string $name, int $company = self::COMPANY): array
    {
        $userId = DB::table('users')->insertGetId([
            'name' => $name, 'email' => 'c4c-'.uniqid().'@example.test', 'password' => bcrypt(uniqid()), 'type' => 'client',
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = DB::table('customers')->insertGetId([
            'user_id' => $userId, 'customer_code' => 'C4-'.uniqid(), 'company_name' => $name, 'contact_person_name' => $name,
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$id, $userId];
    }

    private function payment(int $customerUserId, string $date, float $amount, string $status = 'cleared'): void
    {
        DB::table('customer_payments')->insert([
            'payment_number' => 'C4P-'.uniqid(), 'payment_date' => $date, 'customer_id' => $customerUserId, 'bank_account_id' => 25,
            'payment_amount' => $amount, 'status' => $status, 'currency_code' => 'QAR', 'base_currency_code' => 'QAR', 'exchange_rate' => 1,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function collections(): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'collections'] + self::PERIOD))->assertOk()->json();
    }

    public function test_responsible_user_and_targets_feed_the_collections_report(): void
    {
        $this->company();
        $alice = $this->staff();
        $bob = $this->staff();
        [$c1, $u1] = $this->customer('C4 Alpha');
        [$c2, $u2] = $this->customer('C4 Beta');
        [, $u3] = $this->customer('C4 Gamma');

        $this->put(route('double-entry.collection-targets.responsible', $c1), ['responsible_user_id' => $alice->id])->assertSessionHasNoErrors();
        $this->put(route('double-entry.collection-targets.responsible', $c2), ['responsible_user_id' => $alice->id])->assertSessionHasNoErrors();
        $this->put(route('double-entry.collection-targets.target'), ['user_id' => $alice->id, 'month' => '2031-03', 'amount' => '500'])->assertSessionHasNoErrors();
        $this->put(route('double-entry.collection-targets.target'), ['user_id' => $alice->id, 'month' => '2031-04', 'amount' => '300'])->assertSessionHasNoErrors();
        $this->put(route('double-entry.collection-targets.target'), ['user_id' => $alice->id, 'month' => '2031-05', 'amount' => '999'])->assertSessionHasNoErrors();
        $this->put(route('double-entry.collection-targets.target'), ['user_id' => $bob->id, 'month' => '2031-03', 'amount' => '100'])->assertSessionHasNoErrors();

        $this->payment($u1, '2031-03-10', 400);
        $this->payment($u2, '2031-04-05', 200);
        $this->payment($u2, '2031-04-06', 50, 'pending');
        $this->payment($u3, '2031-03-20', 75);

        $report = $this->collections();
        $byName = collect($report['rows'])->keyBy('customer');
        $this->assertSame($alice->name, $byName['C4 Alpha']['responsible']);
        $this->assertSame('', $byName['C4 Gamma']['responsible']);

        $section = collect($report['rows'])->search(fn ($r) => ($r['_style'] ?? null) === 'section');
        $this->assertNotFalse($section);
        $after = collect($report['rows'])->slice($section + 1)->keyBy('customer');
        $this->assertEquals(600.0, $after[$alice->name]['total']);
        $this->assertEquals(800.0, $after[$alice->name]['target']); // March + April, not May
        $this->assertEquals(75.0, $after[$alice->name]['achieved']);
        $this->assertEquals(0.0, $after[$bob->name]['total']);
        $this->assertEquals(100.0, $after[$bob->name]['target']);
        $this->assertEquals(75.0, $after['No responsible user']['total']);
        $summary = collect($report['summary'])->keyBy('label');
        $this->assertEquals(900.0, $summary['Total Target']['value']);

        // Print and Excel open with the new columns.
        $this->get(route('double-entry.reports.finance.print', ['report' => 'collections'] + self::PERIOD))->assertOk();
        $this->get(route('double-entry.reports.finance.excel', ['report' => 'collections'] + self::PERIOD))->assertOk();
    }

    public function test_empty_target_clears_it_and_changes_are_audited(): void
    {
        $this->company();
        $alice = $this->staff();
        [$c1] = $this->customer('C4 Audit');
        $this->put(route('double-entry.collection-targets.target'), ['user_id' => $alice->id, 'month' => '2031-03', 'amount' => '500']);
        $this->put(route('double-entry.collection-targets.target'), ['user_id' => $alice->id, 'month' => '2031-03', 'amount' => '650.5']);
        $this->assertEquals(650.5, (float) DB::table('collection_targets')->where('user_id', $alice->id)->value('amount'));
        $this->put(route('double-entry.collection-targets.target'), ['user_id' => $alice->id, 'month' => '2031-03', 'amount' => '']);
        $this->assertSame(0, DB::table('collection_targets')->where('user_id', $alice->id)->count());
        $this->put(route('double-entry.collection-targets.responsible', $c1), ['responsible_user_id' => $alice->id]);
        $this->put(route('double-entry.collection-targets.responsible', $c1), ['responsible_user_id' => null]);
        $this->assertNull(DB::table('customers')->where('id', $c1)->value('responsible_user_id'));

        $actions = DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'collection_target')->orderBy('id')->pluck('action')->all();
        $this->assertSame(['created', 'changed', 'deleted'], $actions);
        $this->assertSame(2, DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'customer')->where('document_id', $c1)->where('action', 'changed')->count());
    }

    public function test_validation_and_company_isolation(): void
    {
        $this->company();
        $other = (int) DB::table('users')->where('type', 'company')->where('id', '!=', self::COMPANY)->value('id');
        $foreignStaff = $this->staff($other);
        $client = (int) DB::table('users')->where('created_by', self::COMPANY)->where('type', 'client')->value('id');
        [$c1] = $this->customer('C4 Mine');
        [$foreignCustomer] = $this->customer('C4 Theirs', $other);
        $alice = $this->staff();

        $this->put(route('double-entry.collection-targets.responsible', $c1), ['responsible_user_id' => $foreignStaff->id])->assertSessionHasErrors('responsible_user_id');
        $this->put(route('double-entry.collection-targets.responsible', $c1), ['responsible_user_id' => $client])->assertSessionHasErrors('responsible_user_id');
        $this->put(route('double-entry.collection-targets.responsible', $foreignCustomer), ['responsible_user_id' => $alice->id])->assertNotFound();
        $this->put(route('double-entry.collection-targets.target'), ['user_id' => $foreignStaff->id, 'month' => '2031-03', 'amount' => '5'])->assertSessionHasErrors('user_id');
        $this->put(route('double-entry.collection-targets.target'), ['user_id' => $alice->id, 'month' => '2031-13', 'amount' => '5'])->assertSessionHasErrors('month');
        $this->put(route('double-entry.collection-targets.target'), ['user_id' => $alice->id, 'month' => '2031-03', 'amount' => '-1'])->assertSessionHasErrors('amount');
        $this->assertSame(0, DB::table('collection_targets')->where('user_id', $alice->id)->count());

        $page = $this->get(route('double-entry.collection-targets.index'))->assertOk()->viewData('page')['props'];
        $ids = array_column($page['collectors'], 'id');
        $this->assertContains(self::COMPANY, $ids);
        $this->assertContains($alice->id, $ids);
        $this->assertNotContains($foreignStaff->id, $ids);
        $this->assertNotContains($client, $ids);
    }

    public function test_permission_is_required(): void
    {
        [$c1] = $this->customer('C4 Perm');
        $staff = $this->staff(self::COMPANY, ['manage-double-entry-reports']);
        $this->actingAs($staff)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($staff->security_version ?? 1))]);
        $this->get(route('double-entry.collection-targets.index'))->assertForbidden();
        $this->put(route('double-entry.collection-targets.responsible', $c1), ['responsible_user_id' => null])->assertForbidden();
        $this->put(route('double-entry.collection-targets.target'), ['user_id' => $staff->id, 'month' => '2031-03', 'amount' => '5'])->assertForbidden();
    }
}
