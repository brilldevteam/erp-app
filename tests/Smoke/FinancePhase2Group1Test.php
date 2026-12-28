<?php

namespace Tests\Smoke;

use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Services\ReportService;

/**
 * Finance phase 2, group 1 (small fixes). See docs/plans/finance-phase-2-group-1-2-plan.md.
 */
class FinancePhase2Group1Test extends TestCase
{
    use DatabaseTransactions;

    /** Brill, the company the finance report tests use. */
    private const COMPANY = 664;

    /** A future year with no real documents, so each test sees only its own data. */
    private const PERIOD = ['from_date' => '2031-01-01', 'to_date' => '2031-12-31', 'as_of_date' => '2031-12-31'];

    private function report(string $key, array $filters = self::PERIOD): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => $key] + $filters))->assertOk()->json();
    }

    /** A posted invoice dated in self::PERIOD, with lines [product_id, quantity, unit price, tax]. */
    private function invoiceWithLines(User $company, User $customer, string $currency, float $rate, array $lines, ?int $costCentreId = null): SalesInvoice
    {
        $subtotal = array_sum(array_map(fn ($l) => $l[1] * $l[2], $lines));
        $tax = array_sum(array_column($lines, 3));
        $invoice = SalesInvoice::create([
            'invoice_number' => 'P2S-' . uniqid(), 'invoice_date' => '2031-03-01', 'due_date' => '2031-03-31',
            'customer_id' => $customer->id, 'subtotal' => $subtotal, 'tax_amount' => $tax, 'discount_amount' => 0,
            'total_amount' => $subtotal + $tax, 'paid_amount' => 0, 'balance_amount' => $subtotal + $tax,
            'currency_code' => $currency, 'base_currency_code' => 'QAR', 'exchange_rate' => $rate,
            'base_amount' => round(($subtotal + $tax) * $rate, 2), 'cost_centre_id' => $costCentreId,
            'status' => 'posted', 'type' => 'product', 'creator_id' => $company->id, 'created_by' => $company->id,
        ]);
        foreach ($lines as [$productId, $quantity, $price, $lineTax]) {
            SalesInvoiceItem::create([
                'invoice_id' => $invoice->id, 'product_id' => $productId, 'item_name' => 'Line', 'quantity' => $quantity,
                'unit_price' => $price, 'discount_percentage' => 0, 'tax_percentage' => $lineTax / ($quantity * $price) * 100,
                'total_amount' => $quantity * $price + $lineTax, 'creator_id' => $company->id, 'created_by' => $company->id,
            ]);
        }

        return $invoice;
    }

    /** A posted journal dated $date with [account code, debit, credit] lines. */
    private function journal(User $company, string $date, string $entryType, string $referenceType, ?int $referenceId, array $lines): int
    {
        $id = DB::table('journal_entries')->insertGetId([
            'journal_number' => 'P2J-' . uniqid(), 'journal_date' => $date, 'entry_type' => $entryType,
            'reference_type' => $referenceType, 'reference_id' => $referenceId, 'description' => 'P2 test',
            'total_debit' => array_sum(array_column($lines, 1)), 'total_credit' => array_sum(array_column($lines, 2)),
            'status' => 'posted', 'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($lines as [$code, $debit, $credit]) {
            DB::table('journal_entry_items')->insert([
                'journal_entry_id' => $id, 'account_id' => $this->accountId($company, $code), 'description' => 'P2 test',
                'debit_amount' => $debit, 'credit_amount' => $credit, 'creator_id' => $company->id, 'created_by' => $company->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    private function accountId(User $company, string $code): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', $company->id)->where('account_code', $code)->value('id');
    }

    private function staff(array $permissions): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'P2 Staff', 'email' => 'p2s-' . uniqid() . '@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo($permissions);

        return $staff->fresh();
    }

    private function product(User $company, string $name, float $purchasePrice): int
    {
        return DB::table('product_service_items')->insertGetId([
            'name' => $name, 'sku' => 'P2-' . uniqid(), 'type' => 'product', 'sale_price' => 0, 'purchase_price' => $purchasePrice,
            'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function company(): User
    {
        $company = User::findOrFail(self::COMPANY);
        $this->actingAs($company)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($company->security_version ?? 1)),
        ]);

        return $company;
    }

    private function customer(User $company, string $name, ?float $creditLimit): User
    {
        $user = User::create([
            'name' => $name, 'email' => 'p2-' . uniqid() . '@example.test',
            'password' => bcrypt(str()->random(32)), 'type' => 'client',
            'created_by' => $company->id, 'creator_id' => $company->id,
        ]);
        DB::table('customers')->insert([
            'user_id' => $user->id, 'customer_code' => 'P2-' . uniqid(), 'company_name' => $name,
            'contact_person_name' => $name, 'credit_limit' => $creditLimit,
            'creator_id' => $company->id, 'created_by' => $company->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_invoice_aging_shows_credit_limit_salesperson_and_document_currency(): void
    {
        $company = $this->company();
        $withLimit = $this->customer($company, 'P2 Aging Limit', 5000);
        $noLimit = $this->customer($company, 'P2 Aging No Limit', null);
        $salespersonId = DB::table('quotation_salespersons')->insertGetId([
            'name' => 'P2 Seller ' . uniqid(), 'is_active' => true, 'created_by' => $company->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $invoice = fn (User $customer, array $values) => SalesInvoice::create(array_merge([
            'invoice_number' => 'P2A-' . uniqid(), 'invoice_date' => '2026-11-01', 'due_date' => '2026-11-10',
            'customer_id' => $customer->id, 'subtotal' => 100, 'tax_amount' => 0, 'discount_amount' => 0,
            'status' => 'posted', 'type' => 'service', 'creator_id' => $company->id, 'created_by' => $company->id,
        ], $values));

        $invoice($withLimit, ['currency_code' => 'USD', 'base_currency_code' => 'QAR', 'exchange_rate' => 3.64,
            'total_amount' => 100, 'paid_amount' => 0, 'balance_amount' => 100, 'base_amount' => 364,
            'salesperson_id' => $salespersonId]);
        $invoice($noLimit, ['currency_code' => 'QAR', 'base_currency_code' => 'QAR', 'exchange_rate' => 1,
            'total_amount' => 200, 'paid_amount' => 0, 'balance_amount' => 200, 'base_amount' => 200]);

        $aging = app(ReportService::class)->getInvoiceAging(['as_of_date' => '2026-12-31']);
        $customers = collect($aging['customers']);

        $limited = $customers->firstWhere('customer_name', 'P2 Aging Limit');
        $this->assertSame(5000.0, $limited['credit_limit']);
        $row = $limited['invoices'][0];
        $this->assertStringStartsWith('P2 Seller', $row['salesperson']);
        $this->assertSame('USD', $row['currency_code']);
        $this->assertEqualsWithDelta(100.0, $row['document_balance'], 0.001);
        $this->assertEqualsWithDelta(364.0, $row['total'], 0.001);

        // No limit set stays null; it is never shown as a limit of 0.
        $unlimited = $customers->firstWhere('customer_name', 'P2 Aging No Limit');
        $this->assertNull($unlimited['credit_limit']);
        $this->assertNull($unlimited['invoices'][0]['salesperson']);
    }

    public function test_invoice_aging_print_accepts_the_new_columns(): void
    {
        $this->company();
        $response = $this->get(route('account.reports.invoice-aging.print', [
            'as_of_date' => '2026-12-31', 'columns' => 'customer,salesperson,credit_limit,document_amount,total,bogus',
        ]));
        $response->assertOk();
        $page = $response->viewData('page');
        $this->assertSame(['customer', 'salesperson', 'credit_limit', 'document_amount', 'total'], $page['props']['columns']);
    }

    public function test_sales_register_and_product_lines_show_company_currency(): void
    {
        $company = $this->company();
        $customer = $this->customer($company, 'P2 Lines Customer', null);
        $widget = $this->product($company, 'P2 Widget', 2);
        // USD 2 x 10 + 5 tax at 3.64, and QAR 1 x 50.
        $this->invoiceWithLines($company, $customer, 'USD', 3.64, [[$widget, 2, 10, 5]]);
        $this->invoiceWithLines($company, $customer, 'QAR', 1, [[$widget, 1, 50, 0]]);

        $register = $this->report('sales-register');
        $total = collect($register['rows'])->firstWhere('_style', 'total');
        // Two currencies: own-currency totals are left blank, company-currency totals add up.
        $this->assertNull($total['total']);
        $this->assertEqualsWithDelta(25 * 3.64 + 50, $total['total_base'], 0.001);

        $lines = $this->report('sales-by-product-line');
        $rows = collect($lines['rows'])->where('item', 'P2 Widget')->values();
        $this->assertCount(2, $rows);
        $usd = $rows->firstWhere('currency', 'USD');
        $this->assertEqualsWithDelta(20.0, $usd['net'], 0.001);
        $this->assertEqualsWithDelta(72.8, $usd['net_base'], 0.001);
        $this->assertEqualsWithDelta(91.0, $usd['total_base'], 0.001);
        $this->assertEqualsWithDelta(72.8 + 50, collect($lines['rows'])->firstWhere('_style', 'total')['net_base'], 0.001);
    }

    public function test_gross_margin_by_customer_and_cost_centre(): void
    {
        $company = $this->company();
        $a = $this->customer($company, 'P2 Margin A', null);
        $b = $this->customer($company, 'P2 Margin B', null);
        $widget = $this->product($company, 'P2 Margin Widget', 4);
        $centre = DB::table('cost_centres')->insertGetId([
            'code' => 'P2CC' . random_int(100, 999), 'name' => 'P2 Branch', 'is_active' => true,
            'created_by' => $company->id, 'creator_id' => $company->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->invoiceWithLines($company, $a, 'USD', 3.64, [[$widget, 2, 10, 0]], $centre); // revenue 72.80, cost 8
        $this->invoiceWithLines($company, $b, 'QAR', 1, [[$widget, 1, 50, 0]]);              // revenue 50, cost 4

        $byCustomer = collect($this->report('gross-margin-by-customer')['rows']);
        $rowA = $byCustomer->firstWhere('name', 'P2 Margin A');
        $this->assertEqualsWithDelta(72.8, $rowA['revenue'], 0.001);
        $this->assertEqualsWithDelta(8.0, $rowA['cost'], 0.001);
        $this->assertEqualsWithDelta(64.8, $rowA['margin'], 0.001);

        $byCentre = collect($this->report('gross-margin-by-cost-centre')['rows']);
        $this->assertEqualsWithDelta(72.8, $byCentre->first(fn ($r) => str_contains($r['name'], 'P2 Branch'))['revenue'], 0.001);
        $this->assertEqualsWithDelta(50.0, $byCentre->firstWhere('name', 'No cost centre')['revenue'], 0.001);
        $this->assertEqualsWithDelta(122.8, $byCentre->firstWhere('_style', 'total')['revenue'], 0.001);

        // Product view now also converts foreign revenue.
        $byProduct = collect($this->report('gross-margin-by-product')['rows'])->firstWhere('item', 'P2 Margin Widget');
        $this->assertEqualsWithDelta(122.8, $byProduct['revenue'], 0.001);
    }

    public function test_expenses_by_supplier_and_trend(): void
    {
        $company = $this->company();
        $vendor = User::create([
            'name' => 'P2 Expense Vendor', 'email' => 'p2v-' . uniqid() . '@example.test',
            'password' => bcrypt(str()->random(32)), 'type' => 'vendor',
            'created_by' => $company->id, 'creator_id' => $company->id,
        ]);
        $bill = DB::table('purchase_invoices')->insertGetId([
            'invoice_number' => 'P2B-' . uniqid(), 'invoice_date' => '2031-02-10', 'due_date' => '2031-03-10',
            'vendor_id' => $vendor->id, 'subtotal' => 300, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 300,
            'paid_amount' => 0, 'balance_amount' => 300, 'status' => 'posted',
            'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->journal($company, '2031-02-10', 'automatic', 'purchase_invoice', $bill, [['5104', 300, 0], ['2000', 0, 300]]);
        $this->journal($company, '2031-04-05', 'manual', 'Manual Journal', null, [['5104', 120, 0], ['1010', 0, 120]]);

        $bySupplier = collect($this->report('expenses-by-supplier')['rows']);
        $this->assertEqualsWithDelta(300.0, $bySupplier->firstWhere('supplier', 'P2 Expense Vendor')['amount'], 0.001);
        $this->assertEqualsWithDelta(420.0, $bySupplier->firstWhere('_style', 'total')['amount'], 0.001);
        $this->assertEqualsWithDelta(120.0, $bySupplier->first(fn ($r) => str_starts_with($r['supplier'], 'No supplier'))['amount'], 0.001);

        $trend = $this->report('expense-trend', ['as_of_date' => '2031-06-15']);
        $this->assertCount(14, $trend['columns']); // account + 12 months + total
        $this->assertSame('m203007', $trend['columns'][1]['key']);
        $row = collect($trend['rows'])->first(fn ($r) => str_starts_with($r['account'], '5104'));
        $this->assertEqualsWithDelta(300.0, $row['m203102'], 0.001);
        $this->assertEqualsWithDelta(120.0, $row['m203104'], 0.001);
        $this->assertEqualsWithDelta(420.0, $row['total'], 0.001);
        $this->assertNotNull($row['_drill']['m203102']);
    }

    public function test_payroll_cost_by_department_subtotals_and_permission(): void
    {
        $company = $this->company();
        $department = DB::table('departments')->insertGetId([
            'department_name' => 'P2 Sales Dept', 'creator_id' => $company->id, 'created_by' => $company->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $people = [];
        foreach (['P2 Emp One' => $department, 'P2 Emp Two' => $department, 'P2 Emp Three' => null] as $name => $dept) {
            $user = User::create(['name' => $name, 'email' => 'p2e-' . uniqid() . '@example.test', 'password' => bcrypt(str()->random(32)),
                'type' => 'staff', 'created_by' => $company->id, 'creator_id' => $company->id]);
            DB::table('employees')->insert(['employee_id' => 'P2-' . uniqid(), 'user_id' => $user->id, 'department_id' => $dept,
                'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now()]);
            $people[] = $user->id;
        }
        $payroll = fn (string $status) => DB::table('payrolls')->insertGetId([
            'title' => 'P2 run ' . $status, 'pay_period_start' => '2031-05-01', 'pay_period_end' => '2031-05-31', 'pay_date' => '2031-06-01',
            'status' => $status, 'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $entry = fn (int $run, int $employee, float $basic, float $allowances, float $deductions) => DB::table('payroll_entries')->insert([
            'payroll_id' => $run, 'employee_id' => $employee, 'basic_salary' => $basic, 'total_allowances' => $allowances,
            'gross_pay' => $basic + $allowances, 'total_deductions' => $deductions, 'net_pay' => $basic + $allowances - $deductions,
            'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $done = $payroll('completed');
        $entry($done, $people[0], 4000, 1000, 200);
        $entry($done, $people[1], 3000, 500, 0);
        $entry($done, $people[2], 2000, 0, 0);
        $entry($payroll('draft'), $people[0], 9999, 0, 0); // drafts never count

        $rows = collect($this->report('payroll-cost-by-department')['rows']);
        $subtotal = $rows->firstWhere('name', 'P2 Sales Dept Subtotal');
        $this->assertEqualsWithDelta(8500.0, $subtotal['gross'], 0.001);
        $this->assertEqualsWithDelta(8300.0, $subtotal['net'], 0.001);
        $this->assertSame(2, (int) $subtotal['payslips']);
        $this->assertEqualsWithDelta(10500.0, $rows->firstWhere('_style', 'total')['gross'], 0.001);
        $this->assertNotNull($rows->firstWhere('name', 'No department'));

        // A staff user without the payroll right sees no salary figures.
        $staff = $this->staff(['manage-double-entry-reports']);
        $this->actingAs($staff)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($staff->security_version ?? 1))]);
        $limited = $this->report('payroll-cost-by-department');
        $this->assertSame([], $limited['rows']);
    }

    public function test_depreciation_by_cost_centre_matches_the_schedule(): void
    {
        $company = $this->company();
        $centre = DB::table('cost_centres')->insertGetId([
            'code' => 'P2D' . random_int(100, 999), 'name' => 'P2 Depreciation Centre', 'is_active' => true,
            'created_by' => $company->id, 'creator_id' => $company->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $assetId = (int) DB::table('asset_depreciations')->where('created_by', $company->id)->orderBy('asset_id')->value('asset_id');
        $this->assertGreaterThan(0, $assetId, 'Brill needs an asset with depreciation for this test.');
        DB::table('assets')->where('id', $assetId)->update(['cost_centre_id' => $centre]);

        $period = ['from_date' => '2026-01-01', 'to_date' => '2026-12-31'];
        $schedule = collect($this->report('depreciation-schedule', $period)['rows']);
        $byCentre = collect($this->report('depreciation-by-cost-centre', $period)['rows']);

        // Same assets, same figures, only grouped differently.
        foreach (['cost', 'charge', 'closing', 'nbv'] as $key) {
            $this->assertEqualsWithDelta($schedule->firstWhere('_style', 'total')[$key], $byCentre->firstWhere('_style', 'total')[$key], 0.01);
        }
        $this->assertNotNull($byCentre->first(fn ($r) => ($r['_style'] ?? '') === 'section' && str_contains($r['asset'], 'P2 Depreciation Centre')));
        $this->assertNotNull($byCentre->first(fn ($r) => ($r['_style'] ?? '') === 'section' && $r['asset'] === 'No cost centre'));
    }

    public function test_asset_cost_centre_must_belong_to_the_company(): void
    {
        $this->company();
        $foreign = DB::table('cost_centres')->insertGetId([
            'code' => 'P2X' . random_int(100, 999), 'name' => 'Other company centre', 'is_active' => true,
            'created_by' => 4, 'creator_id' => 4, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        \Workdo\Account\Services\CostCentres::resolve((string) $foreign);
    }

    public function test_dso_by_customer_group(): void
    {
        $company = $this->company();
        $group = 'P2 Group ' . uniqid();
        $customer = $this->customer($company, 'P2 DSO Customer', null);
        DB::table('customers')->where('user_id', $customer->id)->update(['customer_group' => $group]);
        $widget = $this->product($company, 'P2 DSO Widget', 0);
        // USD 100 at 3.64 = QAR 364 invoiced in the last 90 days, all still open.
        $this->invoiceWithLines($company, $customer, 'USD', 3.64, [[$widget, 1, 100, 0]]);

        $rows = collect($this->report('dso-by-customer-group', ['as_of_date' => '2031-03-31'])['rows']);
        $row = $rows->firstWhere('group', $group);
        $this->assertEqualsWithDelta(364.0, $row['sales'], 0.001);
        $this->assertEqualsWithDelta(364.0, $row['receivable'], 0.001);
        $this->assertEqualsWithDelta(90.0, $row['dso'], 0.001);
    }

    public function test_customer_group_saves_from_the_customer_form_rules(): void
    {
        $rules = (new \Workdo\Account\Http\Requests\StoreCustomerRequest())->rules();
        $this->assertSame('nullable|string|max:100', $rules['customer_group']);
        $this->assertContains('customer_group', (new \Workdo\Account\Models\Customer())->getFillable());
    }

    public function test_payment_run_shows_approval_and_masked_usual_bank(): void
    {
        $company = $this->company();
        $vendor = User::create(['name' => 'P2 Run Vendor', 'email' => 'p2rv-' . uniqid() . '@example.test', 'password' => bcrypt(str()->random(32)),
            'type' => 'vendor', 'created_by' => $company->id, 'creator_id' => $company->id]);
        $bank = DB::table('bank_accounts')->insertGetId([
            'account_number' => '9988776655443', 'account_name' => 'P2 Ops 9988776655443', 'bank_name' => 'P2 Bank',
            'opening_balance' => 0, 'current_balance' => 0, 'is_active' => 1,
            'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('vendor_payments')->insert(['payment_number' => 'P2VP-' . uniqid(), 'payment_date' => '2031-01-05', 'vendor_id' => $vendor->id,
            'bank_account_id' => $bank, 'payment_amount' => 10, 'status' => 'cleared',
            'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('purchase_invoices')->insert(['invoice_number' => 'P2RB-' . uniqid(), 'invoice_date' => '2031-01-10', 'due_date' => '2031-02-10',
            'vendor_id' => $vendor->id, 'subtotal' => 50, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 50,
            'paid_amount' => 0, 'balance_amount' => 50, 'status' => 'posted',
            'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now()]);

        $row = collect($this->report('payment-run', [])['rows'])->firstWhere('vendor', 'P2 Run Vendor');
        $this->assertSame('Approved (posted)', $row['approval']);
        $this->assertSame('P2 Bank - P2 Ops 9988776655443', $row['bank']);

        // A report-only user sees the bank, but not its number.
        $this->actingAs($staff = $this->staff(['manage-double-entry-reports']))
            ->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($staff->security_version ?? 1))]);
        $masked = collect($this->report('payment-run', [])['rows'])->firstWhere('vendor', 'P2 Run Vendor');
        $this->assertSame('P2 Bank - P2 Ops ••••5443', $masked['bank']);
    }

    public function test_payment_run_pay_from_shows_balance_and_shortfall(): void
    {
        $this->company();
        $catalogue = $this->getJson(route('double-entry.reports.finance.catalogue'))->assertOk()->json();
        $this->assertTrue(collect($catalogue['reports'])->firstWhere('key', 'payment-run')['pay_from']);
        $accounts = $catalogue['pay_from_accounts'];
        $this->assertNotEmpty($accounts);
        $account = $accounts[0];

        $all = $this->report('payment-run', []);
        $toPay = (float) (collect($all['rows'])->firstWhere('number', 'Total to Pay')['amount'] ?? 0);
        $chosen = $this->report('payment-run', ['pay_from' => $account['id']]);
        $rows = collect($chosen['rows']);
        $this->assertNotNull($rows->firstWhere('number', 'Pay from: ' . $account['label']));
        $balance = (float) $rows->firstWhere('number', 'Balance today')['amount'];
        $expected = round(app(\Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper::class)->balancesAsOf(now()->toDateString())[$account['id']] ?? 0, 2);
        $this->assertEquals($expected, $balance);
        if ($balance < $toPay) {
            $this->assertEquals(round($toPay - $balance, 2), $rows->firstWhere('number', 'Shortfall')['amount']);
        } else {
            $this->assertEquals(round($balance - $toPay, 2), $rows->firstWhere('number', 'Left in this account after paying all bills')['amount']);
        }
        $this->assertNull($rows->firstWhere('number', 'Cash and Bank Available'));

        // A non-cash account (AP control) is refused with a note; all cash accounts are shown instead.
        $ap = DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', '2000')->value('id');
        $refused = $this->report('payment-run', ['pay_from' => $ap]);
        $this->assertContains('The chosen "Pay from" account is not a cash or bank account of this company, so all cash and bank accounts are shown.', $refused['notes']);
        $this->assertNotNull(collect($refused['rows'])->firstWhere('number', 'Cash and Bank Available'));
        // Text is ignored.
        $this->assertSame(['pay_from' => null], $this->report('payment-run', ['pay_from' => 'abc'])['filters']);
    }

    public function test_supplier_statement_running_balance_and_access(): void
    {
        $company = $this->company();
        $vendor = User::create(['name' => 'P2 Statement Vendor', 'email' => 'p2sv-' . uniqid() . '@example.test', 'password' => bcrypt(str()->random(32)),
            'type' => 'vendor', 'created_by' => $company->id, 'creator_id' => $company->id]);
        $bill = fn (string $date, float $total, float $rate, string $status) => DB::table('purchase_invoices')->insert([
            'invoice_number' => 'P2SB-' . uniqid(), 'invoice_date' => $date, 'due_date' => $date, 'vendor_id' => $vendor->id,
            'subtotal' => $total, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => $total, 'exchange_rate' => $rate,
            'paid_amount' => 0, 'balance_amount' => $total, 'status' => $status,
            'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now()]);
        $bank = DB::table('bank_accounts')->insertGetId(['account_number' => 'P2S1', 'account_name' => 'P2 Statement Bank', 'bank_name' => 'P2',
            'opening_balance' => 0, 'current_balance' => 0, 'is_active' => 1,
            'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now()]);
        $payment = fn (string $date, float $amount, string $status) => DB::table('vendor_payments')->insert([
            'payment_number' => 'P2SP-' . uniqid(), 'payment_date' => $date, 'vendor_id' => $vendor->id, 'bank_account_id' => $bank,
            'payment_amount' => $amount, 'status' => $status,
            'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now()]);
        $bill('2030-12-20', 40, 1, 'posted');          // before the period: opening 40
        $bill('2031-01-05', 100, 3.64, 'posted');      // USD 100 at 3.64 = 364
        $bill('2031-01-06', 999, 1, 'draft');          // drafts are not on a statement
        $payment('2031-01-10', 150, 'cleared');
        $payment('2031-01-11', 777, 'pending');        // not cleared yet
        $payment('2031-01-12', 0, 'cleared');          // only applies a debit note: no row
        foreach ([['2031-01-12', 'applied'], ['2031-01-13', 'draft']] as [$date, $status]) {
            DB::table('debit_notes')->insert(['debit_note_number' => 'P2SD-' . uniqid(), 'debit_note_date' => $date, 'vendor_id' => $vendor->id,
                'subtotal' => 4, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 4, 'applied_amount' => 0, 'balance_amount' => 4,
                'reason' => 'P2 test', 'status' => $status, 'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        $statement = app(ReportService::class)->getVendorStatement($vendor->id, '2031-01-01', '2031-01-31');
        $this->assertSame(40.0, $statement['opening_balance']);
        $this->assertSame(['bill', 'payment', 'debit_note'], array_column($statement['data'], 'type'));
        $this->assertSame([404.0, 254.0, 250.0], array_column($statement['data'], 'running_balance'));
        $this->assertSame(364.0, $statement['data'][0]['credit']);
        $this->assertSame(250.0, $statement['closing_balance']);

        $page = $this->get(route('account.reports.vendor-statement', $vendor->id) . '?start_date=2031-01-01&end_date=2031-01-31');
        $page->assertOk()->assertInertia(fn ($p) => $p->component('Account/Reports/Print/VendorStatement', false)
            ->where('templateDocument.customer.name', 'P2 Statement Vendor')
            ->where('templateDocument.statement.closing_balance', 250)
            ->where('templateDocument.title', 'Supplier Statement'));

        // Vendor Detail lists approved, partly applied and applied debit notes, not drafts.
        $detail = app(ReportService::class)->getVendorDetail($vendor->id, ['start_date' => '2031-01-01', 'end_date' => '2031-01-31']);
        $this->assertCount(1, $detail['debit_notes']);
        $this->assertSame('applied', $detail['debit_notes'][0]->status);
        $this->assertSame(4.0, $detail['summary']['total_debit_notes']);

        // Another company's supplier is not found; a user without the vendor report right is refused.
        $other = User::where('type', 'vendor')->where('created_by', '!=', $company->id)->value('id');
        if ($other) {
            $this->get(route('account.reports.vendor-statement', $other))->assertNotFound();
        }
        $this->actingAs($staff = $this->staff(['manage-double-entry-reports']))
            ->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($staff->security_version ?? 1))]);
        $this->get(route('account.reports.vendor-statement', $vendor->id))->assertForbidden();
    }

    public function test_currency_columns_on_payables_and_receivables_registers(): void
    {
        $company = $this->company();
        $base = app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency($company->id);
        $this->assertNotSame('USD', $base);
        $stamp = ['creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now()];
        $vendor = User::create(['name' => 'P2 FX Vendor', 'email' => 'p2fv-' . uniqid() . '@example.test', 'password' => bcrypt(str()->random(32)),
            'type' => 'vendor', 'created_by' => $company->id, 'creator_id' => $company->id]);
        $bank = DB::table('bank_accounts')->insertGetId(['account_number' => 'P2FX', 'account_name' => 'P2 FX Bank', 'bank_name' => 'P2',
            'opening_balance' => 0, 'current_balance' => 0, 'is_active' => 1] + $stamp);
        DB::table('purchase_invoices')->insert(['invoice_number' => 'P2FB-' . uniqid(), 'invoice_date' => '2031-01-05', 'due_date' => '2031-02-05',
            'vendor_id' => $vendor->id, 'subtotal' => 100, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 100, 'currency_code' => 'USD',
            'exchange_rate' => 3.64, 'paid_amount' => 0, 'balance_amount' => 100, 'status' => 'posted'] + $stamp);
        foreach ([['USD', 3.64, 10], [$base, 1, 20]] as [$currency, $rate, $amount]) {
            DB::table('vendor_payments')->insert(['payment_number' => 'P2FP-' . uniqid(), 'payment_date' => '2031-01-08', 'vendor_id' => $vendor->id,
                'bank_account_id' => $bank, 'payment_amount' => $amount, 'currency_code' => $currency, 'exchange_rate' => $rate, 'status' => 'cleared'] + $stamp);
        }

        $made = collect($this->report('payments-made')['rows'])->where('vendor', 'P2 FX Vendor')->sortBy('amount')->values();
        $this->assertEquals([['USD', 10.0, 36.4], [$base, 20.0, 20.0]], $made->map(fn ($r) => [$r['currency'], $r['amount'], $r['amount_base']])->all());
        $madeTotal = collect($this->report('payments-made')['rows'])->last();
        $this->assertNull($madeTotal['amount']);   // mixed currencies: no own-currency total

        $aging = collect($this->report('ap-aging', ['as_of_date' => '2031-01-31'])['rows'])->firstWhere('vendor', 'P2 FX Vendor');
        $this->assertSame('USD 100.00', $aging['foreign']);

        $customer = $this->customer($company, 'P2 FX Customer', null);
        $invoice = $this->invoiceWithLines($company, $customer, 'USD', 3.64, [[$this->product($company, 'P2 FX Item', 0), 1, 100, 0]]);
        DB::table('customer_payments')->insert(['payment_number' => 'P2FC-' . uniqid(), 'payment_date' => '2031-01-09', 'customer_id' => $customer->id,
            'bank_account_id' => $bank, 'payment_amount' => 50, 'currency_code' => 'USD', 'exchange_rate' => 3.64, 'status' => 'cleared'] + $stamp);
        DB::table('credit_notes')->insert(['credit_note_number' => 'P2FN-' . uniqid(), 'credit_note_date' => '2031-01-10', 'customer_id' => $customer->id,
            'invoice_id' => $invoice->id, 'reason' => 'P2 test', 'subtotal' => 5, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 5,
            'applied_amount' => 0, 'balance_amount' => 5, 'currency_code' => 'USD', 'exchange_rate' => 3.64, 'status' => 'approved'] + $stamp);

        $collected = collect($this->report('collections')['rows'])->firstWhere('customer', 'P2 FX Customer');
        $this->assertEquals([182.0, 'USD 50.00'], [$collected['total'], $collected['foreign']]);
        $note = collect($this->report('credit-notes-register')['rows'])->firstWhere('customer', 'P2 FX Customer');
        $this->assertEquals(['USD', 5.0, 18.2, 18.2], [$note['currency'], $note['total'], $note['total_base'], $note['balance_base']]);
    }

    public function test_classic_profit_loss_and_cash_flow_match_the_finance_ledger(): void
    {
        $this->company();
        $ledger = app(\Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper::class);
        $cashIds = collect($ledger->accounts())->where('is_cash', true)->keys()->all();
        $cashAt = fn (string $date) => round(array_sum(array_intersect_key(app(\Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper::class)->balancesAsOf($date), array_flip($cashIds))), 2);

        // Real company history, including the imported years before the opening-balance date.
        foreach ([['2021-01-01', '2026-12-31'], ['2026-01-01', '2026-12-31'], ['2026-12-01', '2026-12-31']] as [$from, $to]) {
            $classic = app(\Workdo\DoubleEntry\Services\ProfitLossService::class)->generateProfitLoss($from, $to);
            $this->assertEqualsWithDelta($ledger->profit($from, $to), $classic['net_profit'], 0.01, "P&L $from..$to");

            $flow = app(\Workdo\DoubleEntry\Services\ReportService::class)->getCashFlow(['from_date' => $from, 'to_date' => $to]);
            $this->assertEqualsWithDelta($cashAt(date('Y-m-d', strtotime("$from -1 day"))), $flow['beginning_cash'], 0.01, "Beginning cash $from");
            $this->assertEqualsWithDelta($cashAt($to), $flow['ending_cash'], 0.01, "Ending cash $to");
        }
    }

    public function test_classic_profit_loss_counts_long_zoho_style_account_codes(): void
    {
        // Company 950 uses long codes (e.g. 1010101). The classic P&L used to count only codes 4000-5999.
        $company = User::find(950);
        if (!$company) {
            $this->markTestSkipped('Company 950 is not in this database.');
        }
        $this->actingAs($company)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($company->security_version ?? 1))]);
        $ledger = app(\Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper::class);
        $this->assertGreaterThan(0, collect($ledger->accounts())->filter(fn ($a) => strlen((string) $a['code']) > 4 && $ledger->incomeGroup($a) !== null)->count());

        foreach ([['2021-01-01', '2026-12-31'], ['2026-01-01', '2026-12-31']] as [$from, $to]) {
            $classic = app(\Workdo\DoubleEntry\Services\ProfitLossService::class)->generateProfitLoss($from, $to);
            $this->assertEqualsWithDelta($ledger->profit($from, $to), $classic['net_profit'], 0.01, "P&L $from..$to");
            $this->assertEqualsWithDelta($classic['total_revenue'] - $classic['total_expenses'], $classic['net_profit'], 0.01);
        }
    }
}
