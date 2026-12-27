<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Services\CurrencyConversionService;
use Workdo\DoubleEntry\Models\GlBudget;
use Workdo\DoubleEntry\Models\GlBudgetLine;

/**
 * Finance phase 2, Planning B1b stage 4 (Shakir #53): outstanding PO commitments in Budget vs Actual.
 * Rules: docs/plans/finance-phase-2-planning-plan.md section 8. Uses 2031 so no real documents fall in the period.
 */
class GlBudgetCommitmentsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER_COMPANY = 4;
    private const STOCK = 1287;      // product of 664
    private const SERVICE = 584;     // service of 664
    private const OTHER_STOCK = 5;   // product of company 4
    private const PERIOD = ['from_date' => '2031-01-01', 'to_date' => '2031-12-31'];

    private string $base;
    private string $foreign;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::findOrFail(self::COMPANY))->withSession([AuthSessionService::SESSION_KEY => max(1, (int) (User::find(self::COMPANY)->security_version ?? 1))]);
        $this->base = app(CurrencyConversionService::class)->baseCurrency(self::COMPANY);
        $this->foreign = $this->base === 'USD' ? 'EUR' : 'USD';
    }

    private function vendor(int $company = self::COMPANY): int
    {
        return (int) DB::table('vendors')->where('created_by', $company)->whereNotNull('user_id')->orderBy('user_id')->value('user_id');
    }

    /** @param array $lines [product_id, item name, qty, unit price, line discount] */
    private function po(string $status, array $lines, array $header = [], int $company = self::COMPANY): array
    {
        $id = DB::table('purchase_orders')->insertGetId($header + [
            'purchase_order_number' => 'B1B-'.uniqid(), 'vendor_id' => $this->vendor($company), 'order_date' => '2031-03-01',
            'expected_delivery_date' => '2031-03-10', 'currency_code' => $this->base, 'exchange_rate' => 1,
            'order_status' => $status, 'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $items = [];
        foreach ($lines as $index => [$product, $name, $qty, $price, $discount]) {
            $items[] = DB::table('purchase_order_items')->insertGetId([
                'purchase_order_id' => $id, 'product_id' => $product, 'item_name' => $name, 'quantity' => $qty, 'unit_price' => $price,
                'discount_type' => 'fixed', 'discount_value' => $discount, 'discount_amount' => $discount, 'subtotal' => round($qty * $price, 2),
                'tax_amount' => 0, 'total_amount' => round($qty * $price - $discount, 2), 'line_order' => $index, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return ['id' => $id, 'items' => $items];
    }

    private function bill(string $status, array $links = [], array $extra = []): int
    {
        $id = DB::table('purchase_invoices')->insertGetId($extra + [
            'invoice_number' => 'B1B-'.uniqid(), 'invoice_date' => '2031-03-15', 'due_date' => '2031-04-15', 'vendor_id' => $this->vendor(),
            'subtotal' => 0, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 0, 'balance_amount' => 0,
            'status' => $status, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($links as [$item, $qty]) {
            DB::table('purchase_order_invoice_items')->insert(['purchase_order_item_id' => $item, 'purchase_invoice_id' => $id,
                'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function account(string $code): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $code)->value('id');
    }

    private function budget(): GlBudget
    {
        $budget = GlBudget::create(['created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'name' => 'B1b budget', 'kind' => 'budget',
            'fiscal_year_start' => '2031-01-01', 'status' => 'approved', 'approved_at' => now()]);
        GlBudgetLine::create(['gl_budget_id' => $budget->id, 'account_id' => $this->account('1200'), 'month' => '2031-03', 'cost_centre_id' => null, 'amount' => 1000]);
        GlBudgetLine::create(['gl_budget_id' => $budget->id, 'account_id' => $this->account('4010'), 'month' => '2031-03', 'cost_centre_id' => null, 'amount' => 500]);

        return $budget;
    }

    private function report(array $params = []): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'budget-vs-actual'] + self::PERIOD + $params))->assertOk()->json();
    }

    private function rowStarting(array $report, string $prefix): array
    {
        foreach ($report['rows'] as $row) {
            if (str_starts_with((string) ($row['account'] ?? ''), $prefix)) {
                return $row;
            }
        }
        $this->fail("No row starting with {$prefix}");
    }

    private function drill(string $bucket): array
    {
        return $this->getJson(route('double-entry.reports.drill', ['kind' => 'po_commitments', 'from' => self::PERIOD['from_date'], 'to' => self::PERIOD['to_date'], 'bucket' => $bucket]))->assertOk()->json();
    }

    /** One scene used by the tests below. */
    private function scene(): void
    {
        // A: issued, stock 10 x 100 - 50 = 950 net; a draft bill for 4 releases nothing, a posted bill for 3 releases 3/10.
        //    Service line 2 x 200 = 400, paid bill for 1 releases half. Shipping 20 is a header amount, not committed.
        $a = $this->po('issued', [[self::STOCK, 'Stock A', 10, 100, 50], [self::SERVICE, 'Service A', 2, 200, 0]], ['shipping_amount' => 20]);
        $this->bill('draft', [[$a['items'][0], 4]]);
        $this->bill('posted', [[$a['items'][0], 3]]);
        $this->bill('paid', [[$a['items'][1], 1]]);
        // B: approved, foreign at 3.64, no delivery date (order date in May): 100 x 3.64 = 364, no account.
        $this->po('approved', [[self::SERVICE, 'Service B', 1, 100, 0]], ['currency_code' => $this->foreign, 'exchange_rate' => 3.64, 'expected_delivery_date' => null, 'order_date' => '2031-05-01']);
        // Not committed: draft, cancelled, closed, delivery outside the period, deleted.
        $this->po('draft', [[self::STOCK, 'Draft', 1, 1000, 0]]);
        $this->po('cancelled', [[self::STOCK, 'Cancelled', 1, 1000, 0]]);
        $this->po('closed', [[self::STOCK, 'Closed', 1, 1000, 0]]);
        $this->po('issued', [[self::STOCK, 'Next year', 1, 1000, 0]], ['expected_delivery_date' => '2032-01-05']);
        $this->po('issued', [[self::STOCK, 'Deleted', 1, 1000, 0]], ['deleted_at' => now()]);
        // F: foreign with no rate: unknown, not 0.
        $this->po('issued', [[self::SERVICE, 'No rate', 1, 70, 0]], ['currency_code' => $this->foreign, 'exchange_rate' => 0]);
        // G: foreign at rate 1: counted (50) but flagged.
        $this->po('issued', [[self::SERVICE, 'Rate one', 1, 50, 0]], ['currency_code' => $this->foreign, 'exchange_rate' => 1]);
        // H: over-billed stock line: 0 outstanding, flagged.
        $h = $this->po('issued', [[self::STOCK, 'Over billed', 2, 10, 0]]);
        $this->bill('posted', [[$h['items'][0], 3]]);
        // Another company's issued PO is never counted.
        $this->po('issued', [[self::OTHER_STOCK, 'Other company', 1, 999, 0]], [], self::OTHER_COMPANY);
        // A posted bill with no PO link that names a PO in its reference.
        $this->bill('posted', [], ['purchase_order_reference' => 'PO-REF']);
    }

    public function test_outstanding_commitment_rules(): void
    {
        $this->budget();
        $this->scene();
        $report = $this->report();

        $inventory = $this->rowStarting($report, '1200 - ');
        $this->assertSame(665.0, (float) $inventory['commitment']);                 // 7/10 x 950
        $this->assertSame(1000.0, (float) $inventory['budget']);
        $this->assertSame(665.0, (float) $inventory['actual_commitment']);
        $this->assertSame(335.0, (float) $inventory['remaining']);
        $this->assertStringContainsString('provisional stock mapping', $inventory['account']);

        $none = $this->rowStarting($report, 'Committed, no account');
        $this->assertSame(614.0, (float) $none['commitment']);                      // 200 + 364 + 50

        $revenue = $this->rowStarting($report, '4010 - ');
        $this->assertSame(0.0, (float) $revenue['commitment']);

        $unknown = $this->rowStarting($report, 'PO lines of unknown value');
        $this->assertSame('Unknown', $unknown['commitment']);

        $summary = collect($report['summary'])->firstWhere('label', 'Outstanding commitment (known values only)');
        $this->assertNotNull($summary);
        $this->assertSame(1279.0, (float) $summary['value']);

        $notes = implode(' | ', $report['notes']);
        $this->assertStringContainsString('Draft bills and goods receipts do not release a commitment', $notes);
        $this->assertStringContainsString('not included: 20.00 net', $notes);
        $this->assertStringContainsString('1 purchase order line(s) have no exchange rate', $notes);
        $this->assertStringContainsString('2 purchase order line(s) are flagged', $notes);
        $this->assertStringContainsString('1 of them name a purchase order', $notes);

        $stock = $this->drill('stock');
        $this->assertSame(2, $stock['count']);                                       // A stock line, and H (over-billed, 0)
        $this->assertSame(665.0, (float) $stock['total']);
        $lineA = collect($stock['rows'])->first(fn ($row) => str_contains($row['status'], 'posted billed 3, outstanding 7'));
        $this->assertNotNull($lineA);
        $this->assertNotNull($lineA['url']);

        $noAccount = $this->drill('none');
        $this->assertSame(3, $noAccount['count']);
        $this->assertSame(614.0, (float) $noAccount['total']);
        $this->assertTrue(collect($noAccount['rows'])->contains(fn ($row) => str_contains($row['status'], 'needs review')));

        $this->assertSame(1, $this->drill('unknown')['count']);
        $all = $this->drill('all');
        $this->assertSame(6, $all['count']);                                         // A x2, B, F, G, H
        $this->assertTrue(collect($all['rows'])->contains(fn ($row) => str_contains($row['status'], 'Billed more than ordered')));
        $this->assertFalse(collect($all['rows'])->contains(fn ($row) => str_contains($row['number'], 'Other company')));
    }

    public function test_cost_centre_filter_excludes_commitments(): void
    {
        $this->budget();
        $this->scene();
        $report = $this->report(['cost_centre' => 'none']);

        $inventory = $this->rowStarting($report, '1200 - ');
        $this->assertSame('Excluded', $inventory['commitment']);
        $this->assertSame('Excluded', $inventory['remaining']);
        $this->assertSame('Excluded (cost centre filter)', collect($report['summary'])->firstWhere('label', 'Outstanding commitment')['value']);
        $this->assertStringContainsString('purchase order lines have no cost centre', implode(' | ', $report['notes']));
        $this->assertFalse(collect($report['rows'])->contains(fn ($row) => str_starts_with((string) ($row['account'] ?? ''), 'Committed, no account')));
    }

    public function test_print_excel_and_other_company(): void
    {
        $this->budget();
        $this->scene();
        $params = ['report' => 'budget-vs-actual'] + self::PERIOD;
        $print = $this->get(route('double-entry.reports.finance.print', $params))->assertOk()->assertSee('Outstanding commitment');
        $this->assertStringContainsString('&quot;commitment&quot;:665', $print->getContent());
        $excel = $this->get(route('double-entry.reports.finance.excel', $params))->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $excel->headers->get('content-type'));

        // Company 4 sees none of 664's commitments, and its own issued PO only.
        $other = User::findOrFail(self::OTHER_COMPANY);
        $this->actingAs($other)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($other->security_version ?? 1))]);
        $rows = $this->drill('all')['rows'];
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('Other company', $rows[0]['number']);
    }

    public function test_full_billing_releases_and_cancelled_link_removed(): void
    {
        $po = $this->po('issued', [[self::STOCK, 'Full', 4, 25, 0]]);
        $bill = $this->bill('posted', [[$po['items'][0], 4]]);
        $this->assertSame(0, $this->drill('all')['count']);

        // Cancelling keeps the bill's status, records a cancellation and deletes its PO links
        // (InvoiceCancellationService::releasePurchaseOrders); the commitment comes back.
        DB::table('purchase_order_invoice_items')->where('purchase_invoice_id', $bill)->delete();
        DB::table('invoice_status_histories')->insert(['document_type' => 'purchase_invoice', 'document_id' => $bill, 'from_status' => 'posted',
            'to_status' => 'cancelled', 'action' => 'cancelled', 'reason' => 'B1b test', 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $drill = $this->drill('stock');
        $this->assertSame(1, $drill['count']);
        $this->assertSame(100.0, (float) $drill['total']);
        // The cancelled bill is not reported as a bill without a PO.
        $this->budget();
        $this->assertStringNotContainsString('not linked to a purchase order line', implode(' | ', $this->report()['notes']));
    }
}
