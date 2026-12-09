<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Smart Reports: every report and its data only with that report's permission, amounts in the company currency. */
class SmartReportsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const REPORTS = ['attendance' => 'manage-attendance-reports', 'payroll' => 'manage-payroll-reports', 'leave' => 'manage-leave-reports',
        'sales-invoice' => 'manage-sales-invoice-reports', 'purchase-invoice' => 'manage-purchase-invoice-reports', 'deal-pipeline' => 'manage-deal-pipeline-reports',
        'product-stock' => 'manage-product-stock-reports', 'project-progress' => 'manage-project-progress-reports'];

    protected function setUp(): void
    {
        parent::setUp();
        if (!Module_is_active('SmartReports', self::COMPANY)) {
            $this->markTestSkipped('Needs SmartReports active for company 4.');
        }
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(array $permissions): User
    {
        $user = User::forceCreate(['name' => 'Report staff', 'email' => 'reports-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $user->givePermissionTo(Permission::whereIn('name', $permissions)->get());

        return $user;
    }

    private function generate(string $report, array $more = [])
    {
        return $this->postJson(route('smart-reports.' . $report . '.generate'), $more + ['export_type' => 'view', 'start_date' => '2020-01-01', 'end_date' => '2030-12-31']);
    }

    public function test_company_opens_every_report(): void
    {
        $this->get(route('smart-reports.index'))->assertOk()
            ->assertInertia(fn(AssertableInertia $page) => $page->has('reports', count(self::REPORTS)));
        foreach (array_keys(self::REPORTS) as $report) {
            $this->get(route('smart-reports.' . $report . '.report'))->assertOk();
            $this->getJson(route('smart-reports.' . $report . '.filter-options'))->assertOk()->assertJsonPath('success', true);
            $this->generate($report)->assertOk()->assertJsonPath('success', true);
        }
    }

    public function test_data_needs_the_report_permission(): void
    {
        $this->signIn($this->staff([]));
        foreach (array_keys(self::REPORTS) as $report) {
            $this->from('/dashboard')->get(route('smart-reports.' . $report . '.report'))->assertRedirect();
            $this->getJson(route('smart-reports.' . $report . '.filter-options'))->assertForbidden();
            $this->generate($report)->assertForbidden();
        }

        $this->signIn($this->staff(['manage-smart-reports', 'manage-sales-invoice-reports']));
        $this->generate('sales-invoice')->assertOk();
        $this->generate('payroll')->assertForbidden();
        $this->get(route('smart-reports.index'))->assertOk()->assertInertia(fn(AssertableInertia $page) => $page
            ->has('reports', 1)->where('reports.0.type', 'sales_invoice_report'));
    }

    public function test_bad_input_is_refused_without_details(): void
    {
        $this->generate('product-stock', ['type' => ['x'], 'stock_status' => 'x'])->assertUnprocessable();
        $this->generate('sales-invoice', ['status' => [['x']]])->assertUnprocessable();
    }

    public function test_amounts_are_in_the_company_currency(): void
    {
        $invoice = DB::table('purchase_invoices')->where('created_by', self::COMPANY)->first();
        if (!$invoice) {
            $this->markTestSkipped('Needs a purchase invoice of company 4.');
        }
        DB::table('purchase_invoices')->where('id', $invoice->id)->update(['currency_code' => 'USD', 'exchange_rate' => 3.64, 'total_amount' => 100, 'paid_amount' => 40, 'balance_amount' => 60,
            'invoice_date' => '2031-06-15']);

        $response = $this->generate('purchase-invoice', ['start_date' => '2031-06-01', 'end_date' => '2031-06-30'])->assertOk();
        $this->assertEquals(364, $response->json('data.summary.total_amount'));
        $this->assertEquals(218.4, $response->json('data.summary.total_balance'));
        $this->assertEquals(100, $response->json('data.data.0.original_total_amount'));
    }
}
