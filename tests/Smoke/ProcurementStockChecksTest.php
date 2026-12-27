<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Shakir Part C, the safe read-only part: PO vs Bill Differences (Two-Way) and Stock Count Variance.
 * Fixture rows are made inside the test transaction and rolled back.
 */
class ProcurementStockChecksTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER_COMPANY = 4;
    private const PERIOD = ['from_date' => '2030-01-01', 'to_date' => '2030-12-31'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function report(string $key, array $filters = self::PERIOD): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => $key] + $filters))->assertOk()->json();
    }

    private function summary(array $data, string $label)
    {
        return collect($data['summary'])->firstWhere('label', $label)['value'] ?? null;
    }

    private function vendor(int $company): int
    {
        return (int) DB::table('purchase_invoices')->where('created_by', $company)->value('vendor_id')
            ?: (int) DB::table('users')->where('created_by', $company)->where('type', 'vendor')->value('id');
    }

    /** One order line and one bill line linked to it. */
    private function orderAndBill(int $company, string $number, float $ordered, float $orderPrice, float $billed, float $billPrice,
        string $orderCurrency = 'QAR', string $billCurrency = 'QAR', string $status = 'posted'): array
    {
        $vendor = $this->vendor($company);
        $po = DB::table('purchase_orders')->insertGetId([
            'purchase_order_number' => 'PO-TW-'.$number, 'order_date' => '2030-03-01', 'vendor_id' => $vendor,
            'currency_code' => $orderCurrency, 'order_status' => 'approved', 'billing_status' => 'billed',
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $poItem = DB::table('purchase_order_items')->insertGetId([
            'purchase_order_id' => $po, 'item_name' => 'Two-way item '.$number, 'quantity' => $ordered, 'unit_price' => $orderPrice,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $bill = DB::table('purchase_invoices')->insertGetId([
            'invoice_number' => 'BILL-TW-'.$number, 'invoice_date' => '2030-03-05', 'due_date' => '2030-04-05', 'vendor_id' => $vendor,
            'purchase_order_reference' => 'PO-TW-'.$number, 'currency_code' => $billCurrency, 'status' => $status,
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $billItem = DB::table('purchase_invoice_items')->insertGetId([
            'invoice_id' => $bill, 'item_name' => 'Two-way item '.$number, 'quantity' => $billed, 'unit_price' => $billPrice,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('purchase_order_invoice_links')->insert(['purchase_order_id' => $po, 'purchase_invoice_id' => $bill, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('purchase_order_invoice_items')->insert([
            'purchase_order_item_id' => $poItem, 'purchase_invoice_id' => $bill, 'purchase_invoice_item_id' => $billItem,
            'quantity' => $billed, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['po' => $po, 'bill' => $bill];
    }

    public function test_two_way_report_lists_quantity_and_price_differences_only(): void
    {
        $this->orderAndBill(self::COMPANY, 'MATCH', 5, 10, 5, 10);
        $this->orderAndBill(self::COMPANY, 'OVERQTY', 5, 10, 7, 10);
        $this->orderAndBill(self::COMPANY, 'PRICE', 4, 10, 4, 12.5);
        $this->orderAndBill(self::COMPANY, 'FX', 2, 10, 2, 3, 'QAR', 'USD');
        $this->orderAndBill(self::COMPANY, 'DRAFT', 1, 10, 3, 10, 'QAR', 'QAR', 'draft');

        $data = $this->report('po-bill-two-way');
        $rows = collect($data['rows'])->keyBy('po');

        $this->assertStringContainsString('Two-Way', $data['title']);
        $this->assertStringContainsString('not a three-way match', implode(' ', $data['notes']));
        $this->assertFalse($rows->has('PO-TW-MATCH'), 'matching lines are not listed');
        $this->assertSame('Draft', $rows['PO-TW-DRAFT']['status'], 'draft bills are checked and marked');
        $this->assertSame('Billed more than ordered', $rows['PO-TW-OVERQTY']['issue']);
        $this->assertEquals(2, $rows['PO-TW-OVERQTY']['over']);
        $this->assertEquals(2.5, $rows['PO-TW-PRICE']['price_gap']);
        $this->assertSame('Bill price higher than order', $rows['PO-TW-PRICE']['issue']);
        $this->assertStringContainsString('Currency differs', $rows['PO-TW-FX']['issue']);
        $this->assertNull($rows['PO-TW-FX']['price_gap']);
        $this->assertEquals(5, $this->summary($data, 'Bill Lines Checked'));
        $this->assertEquals(2, $this->summary($data, 'Lines Billed Over Order'));
        $this->assertEquals(1, $this->summary($data, 'Lines with a Price Difference'));
        $this->assertEquals(10.0, $this->summary($data, 'Price Difference x Billed Qty'));
        $this->assertNotEmpty($rows['PO-TW-PRICE']['_link']['bill'] ?? null);
    }

    public function test_two_way_report_says_whether_lines_were_checked(): void
    {
        // Nothing linked in the period: nothing to check.
        $empty = $this->report('po-bill-two-way');
        $this->assertSame('Nothing to check: no bill line of the period is linked to a purchase order', $this->summary($empty, 'Result'));
        $this->assertCount(1, $empty['rows']);
        $this->assertSame($this->summary($empty, 'Result'), $empty['rows'][0]['po']);

        // Linked lines that match: checked, no differences.
        $this->orderAndBill(self::COMPANY, 'OK1', 5, 10, 5, 10);
        $this->orderAndBill(self::COMPANY, 'OK2', 2, 7, 1, 7);
        $clean = $this->report('po-bill-two-way');
        $this->assertSame('Checked 2 linked line(s): no differences found', $this->summary($clean, 'Result'));
        $this->assertCount(1, $clean['rows']);
        $this->assertSame('Checked 2 linked line(s): no differences found', $clean['rows'][0]['po']);

        // One difference: the rows are the differences and the result counts them.
        $this->orderAndBill(self::COMPANY, 'BAD', 1, 10, 1, 11);
        $found = $this->report('po-bill-two-way');
        $this->assertSame('Checked 3 linked line(s): 1 with differences', $this->summary($found, 'Result'));
        $this->assertSame(['PO-TW-BAD'], collect($found['rows'])->pluck('po')->all());

        // Excel says the same as the screen.
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'po-bill-two-way'] + self::PERIOD))->assertOk();
        $cells = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray())->flatten()->filter();
        $this->assertTrue($cells->contains('Checked 3 linked line(s): 1 with differences'));
    }

    public function test_quantity_billed_counts_every_bill_of_the_order_line(): void
    {
        $first = $this->orderAndBill(self::COMPANY, 'SPLIT', 10, 5, 6, 5);
        $poItem = DB::table('purchase_order_items')->where('purchase_order_id', $first['po'])->value('id');
        $vendor = $this->vendor(self::COMPANY);
        $bill = DB::table('purchase_invoices')->insertGetId([
            'invoice_number' => 'BILL-TW-SPLIT-2', 'invoice_date' => '2030-03-20', 'due_date' => '2030-04-20', 'vendor_id' => $vendor,
            'status' => 'posted', 'currency_code' => 'QAR', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $billItem = DB::table('purchase_invoice_items')->insertGetId(['invoice_id' => $bill, 'item_name' => 'Two-way item SPLIT', 'quantity' => 6, 'unit_price' => 5, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('purchase_order_invoice_items')->insert(['purchase_order_item_id' => $poItem, 'purchase_invoice_id' => $bill, 'purchase_invoice_item_id' => $billItem, 'quantity' => 6, 'created_at' => now(), 'updated_at' => now()]);

        // Partial bills of 6 + 6 on an order of 10: both lines show 12 billed to date, 2 over.
        $rows = collect($this->report('po-bill-two-way')['rows'])->where('po', 'PO-TW-SPLIT');
        $this->assertCount(2, $rows);
        $this->assertEquals([12, 12], $rows->pluck('billed')->map(fn ($v) => (float) $v)->values()->all());
        $this->assertEquals([2, 2], $rows->pluck('over')->map(fn ($v) => (float) $v)->values()->all());
    }

    public function test_bill_naming_a_po_without_linked_lines_is_reported_as_a_data_gap(): void
    {
        DB::table('purchase_invoices')->insert([
            'invoice_number' => 'BILL-TW-GAP', 'invoice_date' => '2030-05-01', 'due_date' => '2030-06-01', 'vendor_id' => $this->vendor(self::COMPANY),
            'purchase_order_reference' => 'PO-ELSEWHERE', 'status' => 'posted', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $data = $this->report('po-bill-two-way');
        $this->assertEquals(1, $this->summary($data, 'Bills Naming a PO but Not Linked'));
        $this->assertStringContainsString('could not be checked', implode(' ', $data['notes']));
    }

    public function test_another_company_does_not_see_the_differences(): void
    {
        $this->orderAndBill(self::COMPANY, 'PRIVATE', 1, 10, 3, 20);

        $this->signIn(User::findOrFail(self::OTHER_COMPANY));
        $data = $this->report('po-bill-two-way');
        $this->assertEmpty(collect($data['rows'])->where('po', 'PO-TW-PRIVATE'));
        $this->assertEquals(0, $this->summary($data, 'Bill Lines Checked'));
    }

    private function adjustment(int $company, float $quantity, float $unitCost, string $reason, string $date = '2030-02-10'): int
    {
        $product = DB::table('product_service_items')->where('created_by', $company)->value('id');
        $warehouse = DB::table('warehouses')->where('created_by', $company)->value('id');
        $this->assertNotNull($product, 'company has a product');
        $this->assertNotNull($warehouse, 'company has a warehouse');

        return DB::table('stock_movements')->insertGetId([
            'product_id' => $product, 'warehouse_id' => $warehouse, 'quantity' => $quantity, 'unit_cost' => $unitCost,
            'total_cost' => abs($quantity * $unitCost), 'movement_type' => 'adjustment', 'reason' => $reason,
            'movement_date' => $date, 'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_stock_count_variance_values_gains_and_losses_at_the_saved_cost(): void
    {
        $this->adjustment(self::COMPANY, -3, 12.5, 'Stock count correction');
        $this->adjustment(self::COMPANY, 2, 10, 'Stock count correction');
        $this->adjustment(self::COMPANY, -1, 4, 'Damaged');
        $this->adjustment(self::COMPANY, -9, 100, 'Damaged', '2029-12-31'); // outside the period

        $data = $this->report('stock-count-variance');
        $lines = collect($data['rows'])->filter(fn ($row) => ($row['_style'] ?? null) !== 'total');

        $this->assertCount(3, $lines);
        $this->assertEquals(3, $this->summary($data, 'Adjustments'));
        $this->assertEquals(20.0, $this->summary($data, 'Value of Gains'));
        $this->assertEquals(41.5, $this->summary($data, 'Value of Losses'));
        $this->assertEquals(-21.5, $this->summary($data, 'Net Value'));
        $this->assertEquals(-17.5, $this->summary($data, 'Net Value: Stock count correction'));
        $this->assertEquals(0, $this->summary($data, 'Adjustments of Unknown Value'));
        $total = collect($data['rows'])->firstWhere('_style', 'total');
        $this->assertSame('Total', $total['item']);
        $this->assertEquals(-21.5, $total['value']);
        $this->assertEquals(-2, $total['quantity']);
        $this->assertStringContainsString('post no journal', implode(' ', $data['notes']));
        $this->assertStringNotContainsString('Unknown', implode(' ', $data['notes']));
    }

    public function test_stock_count_variance_shows_unknown_value_and_labels_incomplete_totals(): void
    {
        $this->adjustment(self::COMPANY, -3, 12.5, 'Stock count correction');
        $this->adjustment(self::COMPANY, 5, 0, 'Stock count correction');
        $this->adjustment(self::COMPANY, -1, 4, 'Damaged');

        $data = $this->report('stock-count-variance');
        $unknown = collect($data['rows'])->firstWhere('unit_cost', 'Unknown');

        // The row keeps its quantity; its money cells say Unknown instead of 0.
        $this->assertNotNull($unknown);
        $this->assertEquals(5, $unknown['quantity']);
        $this->assertSame('Unknown', $unknown['value']);
        $this->assertSame('warning', $unknown['_style']);

        // Money totals leave the unknown row out and say so; the unknown row is counted apart.
        $this->assertEquals(0.0, $this->summary($data, 'Value of Gains (known values only)'));
        $this->assertEquals(41.5, $this->summary($data, 'Value of Losses (known values only)'));
        $this->assertEquals(-41.5, $this->summary($data, 'Net Value (known values only)'));
        $this->assertNull($this->summary($data, 'Net Value'), 'no plain total while a value is unknown');
        $this->assertEquals(-37.5, $this->summary($data, 'Net Value: Stock count correction (known values only)'));
        $this->assertEquals(-4.0, $this->summary($data, 'Net Value: Damaged'), 'a reason without unknown rows keeps its plain label');
        $this->assertEquals(1, $this->summary($data, 'Adjustments of Unknown Value'));
        $this->assertEquals(5, $this->summary($data, 'Quantity of Unknown Value'));
        $total = collect($data['rows'])->firstWhere('_style', 'total');
        $this->assertSame('Total of known values (1 adjustment(s) of unknown value left out)', $total['item']);
        $this->assertEquals(-41.5, $total['value']);
        $this->assertEquals(1, $total['quantity'], 'the quantity total keeps every row');
        $this->assertStringContainsString('they are not counted as 0', implode(' ', $data['notes']));

        // Excel writes the same words: Unknown in the cells and the labelled totals.
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'stock-count-variance'] + self::PERIOD))->assertOk();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
        $cells = collect($sheet)->flatten()->filter()->map(fn ($v) => (string) $v);
        $this->assertTrue($cells->contains('Unknown'));
        $this->assertTrue($cells->contains('Net Value (known values only)'));
        $this->assertTrue($cells->contains('Total of known values (1 adjustment(s) of unknown value left out)'));
    }

    public function test_excel_writes_a_zero_total_as_zero_not_blank(): void
    {
        // A gain and a loss of the same value: the money total is 0 and must not be left blank in Excel.
        $this->adjustment(self::COMPANY, 2, 5, 'Stock count correction');
        $this->adjustment(self::COMPANY, -2, 5, 'Damaged');

        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'stock-count-variance'] + self::PERIOD))->assertOk();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false);
        $total = collect($sheet)->first(fn ($row) => in_array('Total', $row, true));
        $this->assertNotNull($total, 'the total row is written');
        $this->assertNotNull($total[6], 'quantity total is not blank');
        $this->assertEquals(0, $total[6], 'quantity total 2 - 2 is written as 0');
        $this->assertEquals(0, $total[8], 'value total is written as 0');
        $this->assertNotNull($total[8], 'value total is not blank');
    }

    public function test_stock_count_variance_is_read_only_and_company_scoped(): void
    {
        $id = $this->adjustment(self::COMPANY, -2, 7, 'Stock count correction');
        $journals = DB::table('journal_entries')->count();
        $stock = DB::table('warehouse_stocks')->sum('quantity');

        $this->report('stock-count-variance');
        $this->get(route('double-entry.reports.finance.excel', ['report' => 'stock-count-variance'] + self::PERIOD))->assertOk();
        $this->get(route('double-entry.reports.finance.print', ['report' => 'stock-count-variance'] + self::PERIOD))->assertOk();
        $this->assertSame($journals, DB::table('journal_entries')->count(), 'no journal is posted');
        $this->assertEquals($stock, DB::table('warehouse_stocks')->sum('quantity'), 'no stock is changed');

        $this->signIn(User::findOrFail(self::OTHER_COMPANY));
        $data = $this->report('stock-count-variance');
        $this->assertEquals(0, $this->summary($data, 'Adjustments'));
        $this->assertDatabaseHas('stock_movements', ['id' => $id]);
    }

    public function test_both_reports_need_the_report_permission(): void
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Two-way Staff', 'email' => 'twoway-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->signIn(User::findOrFail($id));
        foreach (['po-bill-two-way', 'stock-count-variance'] as $key) {
            $response = $this->getJson(route('double-entry.reports.finance.show', ['report' => $key] + self::PERIOD));
            $this->assertNotSame(200, $response->status(), $key.' is closed without permission');
        }
    }
}
