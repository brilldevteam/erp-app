<?php

namespace Tests\Smoke;

use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use App\Services\Workspace\WorkspaceInsights;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Workdo\ProductService\Models\ProductServiceItem;

/**
 * Workspace Phase 2: the live Home numbers and the Sales, Purchases and Inventory dashboards.
 * Every figure must belong to the signed-in company only and must need the permission of the page it links to.
 * Runs inside a transaction that is rolled back, so no data is kept.
 */
class WorkspacePhase2Test extends TestCase
{
    use DatabaseTransactions;

    private const OTHER_COMPANY = 1215;

    private User $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = User::findOrFail(950);
        $this->signIn($this->company);
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1)),
        ]);
    }

    private function inertia(string $url)
    {
        $version = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

        return $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $version]);
    }

    /** A user of the test company who holds no role, so no permission. */
    private function powerless(): User
    {
        return User::forceCreate(['name' => 'No Access Test', 'email' => 'no-access-' . uniqid() . '@example.test', 'password' => bcrypt('x'),
            'type' => 'staff', 'created_by' => 950, 'is_enable_login' => 1]);
    }

    private function invoice(int $tenant, string $number, string $status, float $balance, ?string $due = null): SalesInvoice
    {
        return SalesInvoice::forceCreate(['invoice_number' => $number, 'invoice_date' => now()->subDays(40)->toDateString(),
            'due_date' => $due ?? now()->subDays(10)->toDateString(), 'customer_id' => $tenant, 'subtotal' => $balance, 'total_amount' => $balance,
            'balance_amount' => $balance, 'status' => $status, 'type' => 'service', 'creator_id' => $tenant, 'created_by' => $tenant]);
    }

    private function attentionCount(array $items, string $key): int
    {
        return (int) (collect($items)->firstWhere('key', $key)['count'] ?? 0);
    }

    public function test_overdue_invoices_are_counted_for_this_company_only(): void
    {
        if (!$this->company->can('manage-sales-invoices')) {
            $this->markTestSkipped('Test company cannot manage sales invoices.');
        }
        $before = $this->attentionCount(WorkspaceInsights::for($this->company)->attention(), 'overdue-invoices');

        $this->invoice(950, 'WS-TEST-OWN-1', 'posted', 100);
        $this->invoice(950, 'WS-TEST-OWN-2', 'overdue', 50);
        $this->invoice(950, 'WS-TEST-PAID', 'paid', 0);                                                  // paid: not overdue
        $this->invoice(950, 'WS-TEST-FUTURE', 'posted', 70, now()->addDays(5)->toDateString());         // not due yet
        $this->invoice(self::OTHER_COMPANY, 'WS-TEST-OTHER', 'posted', 999);                             // another company

        $this->assertSame($before + 2, $this->attentionCount(WorkspaceInsights::for($this->company)->attention(), 'overdue-invoices'));
    }

    public function test_out_of_stock_items_are_counted_for_this_company_only(): void
    {
        if (!$this->company->can('manage-stock')) {
            $this->markTestSkipped('Test company cannot manage stock.');
        }
        $before = $this->attentionCount(WorkspaceInsights::for($this->company)->attention(), 'out-of-stock');

        foreach ([950, 950, self::OTHER_COMPANY] as $i => $tenant) {
            ProductServiceItem::create(['name' => "WS out of stock {$i}", 'sku' => uniqid('ws'), 'sale_price' => 1, 'purchase_price' => 1,
                'type' => 'product', 'is_active' => true, 'creator_id' => $tenant, 'created_by' => $tenant]);
        }

        $this->assertSame($before + 2, $this->attentionCount(WorkspaceInsights::for($this->company)->attention(), 'out-of-stock'));
    }

    public function test_a_user_without_permissions_gets_no_figures_and_no_attention_items(): void
    {
        $this->invoice(950, 'WS-TEST-NOPERM', 'posted', 100);
        $user = $this->powerless();

        $insights = WorkspaceInsights::for($user);
        $this->assertSame([], $insights->attention());
        $this->assertSame([], $insights->figures());
    }

    public function test_money_figures_never_include_another_companys_invoices(): void
    {
        if (!$this->company->can('manage-sales-invoices')) {
            $this->markTestSkipped('Test company cannot manage sales invoices.');
        }
        $owed = fn () => collect(WorkspaceInsights::for($this->company)->figures())->firstWhere('key', 'owed-to-us')['value'];
        $before = $owed();

        $this->invoice(950, 'WS-TEST-MONEY-OWN', 'posted', 125.50);
        $this->invoice(self::OTHER_COMPANY, 'WS-TEST-MONEY-OTHER', 'posted', 777777);

        $this->assertEqualsWithDelta($before + 125.5, $owed(), 0.01);
        $this->assertLessThanOrEqual(4, count(WorkspaceInsights::for($this->company)->figures()));
    }

    public function test_home_page_receives_the_live_numbers(): void
    {
        $response = $this->inertia(route('workspace.home'))->assertOk();

        $this->assertSame('workspace/home', $response->json('component'));
        $this->assertIsArray($response->json('props.attention'));
        $this->assertIsArray($response->json('props.figures'));
    }

    public function test_the_three_dashboards_open_and_show_only_this_companys_documents(): void
    {
        if (!$this->company->can('manage-sales-invoices') || !$this->company->can('manage-stock')) {
            $this->markTestSkipped('Test company lacks sales or stock permissions.');
        }
        $this->invoice(950, 'WS-TEST-DASH-OWN', 'posted', 10);
        $this->invoice(self::OTHER_COMPANY, 'WS-TEST-DASH-OTHER', 'posted', 10);

        foreach (['sales.dashboard' => 'Sales', 'purchases.dashboard' => 'Purchases', 'product-service.dashboard' => 'Inventory'] as $name => $title) {
            $response = $this->inertia(route($name));
            if ($response->status() === 403) {
                continue; // company does not hold this app's permissions
            }
            $response->assertOk();
            $this->assertSame('workspace/app-dashboard', $response->json('component'), $name);
            $this->assertSame($title, $response->json('props.app.title'));
            $this->assertNotEmpty($response->json('props.dashboard.cards'));
            $this->assertArrayHasKey('lists', $response->json('props.dashboard'));
        }

        $sales = json_encode($this->inertia(route('sales.dashboard'))->assertOk()->json('props.dashboard'));
        $this->assertStringContainsString('WS-TEST-DASH-OWN', $sales);
        $this->assertStringNotContainsString('WS-TEST-DASH-OTHER', $sales);
    }

    public function test_dashboards_are_closed_to_users_without_permission(): void
    {
        $this->signIn($this->powerless());

        foreach (['sales.dashboard', 'purchases.dashboard', 'product-service.dashboard'] as $name) {
            $this->assertNotSame(200, $this->inertia(route($name))->status(), "{$name} must not open without permission.");
        }
    }

    public function test_guests_cannot_open_the_dashboards(): void
    {
        auth()->logout();
        foreach (['sales.dashboard', 'purchases.dashboard', 'product-service.dashboard'] as $name) {
            $this->get(route($name))->assertRedirect();
        }
    }
}
