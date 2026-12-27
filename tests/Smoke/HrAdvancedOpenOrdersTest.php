<?php

namespace Tests\Smoke;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Workdo\HrAdvanced\Services\Exit\OpenCustomerOrdersService;
use Workdo\HrAdvanced\Services\Forms\FormLookupService;

require_once __DIR__ . '/HrAdvancedExitTestHelpers.php';

/** HR Advanced Release 4: "customers with open orders" on the exit case and the clearance form lookup. Scratch database only. */
class HrAdvancedOpenOrdersTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedExitTestHelpers;

    private function invoice(int $companyId, int $customerId, array $extra = []): int
    {
        static $n = 0;
        $n++;

        return DB::table('sales_invoices')->insertGetId($extra + [
            'invoice_number' => 'T-OO-' . uniqid() . $n, 'invoice_date' => '2026-11-01', 'due_date' => '2026-11-30', 'customer_id' => $customerId,
            'total_amount' => 1000, 'paid_amount' => 400, 'balance_amount' => 600, 'status' => 'partial', 'created_by' => $companyId, 'creator_id' => $companyId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(string $name): int
    {
        return DB::table('users')->insertGetId(['name' => $name, 'email' => uniqid('cu-') . '@example.test', 'password' => bcrypt('x'), 'type' => 'client', 'created_by' => $this->company->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function service(): OpenCustomerOrdersService
    {
        return app(OpenCustomerOrdersService::class);
    }

    public function test_unpaid_invoices_are_found_by_salesperson_email_and_only_for_this_company(): void
    {
        if (!Schema::hasTable('sales_invoices') || !Schema::hasTable('quotation_salespersons')) {
            $this->markTestSkipped('Sales tables are missing.');
        }
        $e = $this->emp();
        $email = DB::table('users')->where('id', $e->user_id)->value('email');
        $sp = DB::table('quotation_salespersons')->insertGetId(['name' => 'Rep', 'email' => strtoupper($email), 'is_active' => 1, 'created_by' => $this->company->id, 'created_at' => now(), 'updated_at' => now()]);
        $c1 = $this->customer('Alpha Trading');
        $c2 = $this->customer('Beta Stores');
        $this->invoice($this->company->id, $c1, ['salesperson_id' => $sp]);
        $this->invoice($this->company->id, $c1, ['salesperson_id' => $sp, 'status' => 'overdue', 'balance_amount' => 300]);
        $this->invoice($this->company->id, $c2, ['salesperson_id' => $sp, 'status' => 'paid', 'balance_amount' => 0, 'paid_amount' => 1000]);
        $this->invoice($this->company->id, $c2, ['salesperson_id' => $sp, 'status' => 'draft']);
        $this->invoice($this->company->id, $c2);                         // another person's (no salesperson, created by the company user)
        $this->invoice($this->other->id, $c2, ['salesperson_id' => $sp]); // another company

        $r = $this->service()->forEmployee($this->company->id, $e);

        $this->assertTrue($r['available']);
        $this->assertSame('salesperson', $r['matched_by']);
        $this->assertSame(2, $r['count']);
        $this->assertSame(1, $r['customers']);
        $this->assertEquals(900.0, $r['total_balance']);
        $this->assertSame('Alpha Trading', $r['rows'][0]['customer']);
        $this->assertTrue(collect($r['rows'])->contains('overdue', true));
    }

    public function test_without_a_salesperson_row_the_invoices_the_employee_created_count(): void
    {
        $e = $this->emp();
        $c = $this->customer('Gamma Ltd');
        $this->invoice($this->company->id, $c, ['creator_id' => $e->user_id]);
        $this->invoice($this->company->id, $c, ['creator_id' => $this->company->id]);

        $r = $this->service()->forEmployee($this->company->id, $e);

        $this->assertSame('creator', $r['matched_by']);
        $this->assertSame(1, $r['count']);
        $this->assertSame([], $this->service()->forEmployee($this->other->id, $e)['rows'], 'another company never sees these invoices');
    }

    public function test_the_clearance_lookup_carries_the_customers_and_the_exit_page_shows_them(): void
    {
        $e = $this->emp();
        $c = $this->customer('Delta Co');
        $this->invoice($this->company->id, $c, ['creator_id' => $e->user_id]);

        $lookup = app(FormLookupService::class)->forEmployee($this->company->id, $e);
        $this->assertSame(1, $lookup['open_orders_count']);
        $this->assertEquals(600.0, $lookup['open_orders_balance']);
        $this->assertStringContainsString('Delta Co (600.00)', $lookup['open_orders_list']);

        $case = $this->newCase($e);
        $props = $this->props(route('hra.exits.show', $case->id));
        $this->assertSame(1, $props['open_orders']['count']);
        $this->assertSame('Delta Co', $props['open_orders']['rows'][0]['customer']);
    }

    public function test_an_employee_with_no_login_or_no_invoices_gets_an_empty_result(): void
    {
        $e = $this->emp();
        $r = $this->service()->forEmployee($this->company->id, $e);
        $this->assertSame(0, $r['count']);
        $this->assertSame([], $r['rows']);
        $this->assertNull(app(FormLookupService::class)->forEmployee($this->company->id, $e)['open_orders_list']);
    }
}
