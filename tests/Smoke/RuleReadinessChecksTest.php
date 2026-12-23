<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Data Gaps Before Pending Rules: read-only lists of missing fields that the rules waiting for
 * Shakir's answers will need. Fixture rows are made inside the test transaction and rolled back.
 */
class RuleReadinessChecksTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER_COMPANY = 4;
    private const KEY = 'data-gaps-pending-rules';

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function report(): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => self::KEY]))->assertOk()->json();
    }

    private function row(array $data, string $record): ?array
    {
        return collect($data['rows'])->firstWhere('record', $record);
    }

    private function summary(array $data, string $label)
    {
        return collect($data['summary'])->firstWhere('label', $label)['value'] ?? null;
    }

    private function item(int $company, string $name, ?float $price): int
    {
        return DB::table('product_service_items')->insertGetId([
            'name' => $name, 'sku' => 'GAP-'.uniqid(), 'type' => 'product', 'purchase_price' => $price, 'sale_price' => 10,
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function employee(int $company, string $code, array $values): int
    {
        return DB::table('employees')->insertGetId($values + [
            'employee_id' => $code, 'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_lists_missing_fields_without_showing_values(): void
    {
        $this->item(self::COMPANY, 'GAP item without cost', null);
        $this->item(self::COMPANY, 'GAP item with cost', 12.5);
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
        DB::table('purchase_invoices')->insert([
            'invoice_number' => 'GAP-BILL-1', 'invoice_date' => '2030-01-05', 'due_date' => '2030-02-05', 'vendor_id' => $vendor,
            'purchase_order_reference' => 'PO-GAP-77', 'currency_code' => 'QAR', 'status' => 'draft',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->employee(self::COMPANY, 'GAPEMP1', [
            'date_of_joining' => '2024-01-01', 'basic_salary' => 0, 'employment_type' => 'Full Time',
            'qid_number' => '29999999999', 'bank_name' => 'Secret Bank', 'account_number' => '',
        ]);

        $data = $this->report();

        $item = collect($data['rows'])->first(fn ($r) => str_starts_with((string) ($r['record'] ?? ''), 'GAP item without cost'));
        $this->assertNotNull($item, 'an item without a purchase price is listed');
        $this->assertSame('Purchase price', $item['missing']);
        $this->assertSame('Questions 4 and 5', $item['waits_for']);
        $this->assertNotEmpty($item['_link']['record'] ?? null, 'the item links to its edit page');
        $this->assertNull(collect($data['rows'])->first(fn ($r) => str_starts_with((string) ($r['record'] ?? ''), 'GAP item with cost')), 'an item with a cost is not listed');

        $bill = $this->row($data, 'GAP-BILL-1 (2030-01-05)');
        $this->assertNotNull($bill, 'a bill naming a PO without linked lines is listed');
        $this->assertStringContainsString('PO-GAP-77', $bill['missing']);
        $this->assertSame('Questions 1, 2 and 3', $bill['waits_for']);

        $employee = collect($data['rows'])->first(fn ($r) => str_contains((string) ($r['record'] ?? ''), 'GAPEMP1'));
        $this->assertNotNull($employee);
        $this->assertSame('Basic salary, Nationality, Bank account number, Bank identifier code', $employee['missing'], 'zero salary and empty fields count as missing');
        $this->assertSame('Questions 6, 7 and 8', $employee['waits_for']);

        // Only which field is missing is shown, never a value of the record.
        $json = json_encode($data);
        $this->assertStringNotContainsString('29999999999', $json);
        $this->assertStringNotContainsString('Secret Bank', $json);
        $this->assertGreaterThanOrEqual(1, $this->summary($data, 'Employees with Fields Missing'));
        $this->assertStringContainsString('never taken from the address', implode(' ', $data['notes']));
    }

    public function test_nationality_missing_is_listed_in_every_output_and_never_shows_the_value(): void
    {
        $complete = ['date_of_joining' => '2024-01-01', 'basic_salary' => 1000, 'employment_type' => 'Full Time',
            'qid_number' => '28800000001', 'bank_name' => 'Bank', 'account_number' => '1', 'bank_identifier_code' => 'B'];
        $this->employee(self::COMPANY, 'GAPNATNO', $complete);
        $this->employee(self::COMPANY, 'GAPNATYES', $complete + ['nationality_code' => 'NP']);
        $data = $this->report();
        $no = collect($data['rows'])->first(fn ($r) => str_contains((string) ($r['record'] ?? ''), 'GAPNATNO'));
        $this->assertSame('Nationality', $no['missing'] ?? null);
        $this->assertSame('Question 7', $no['waits_for']);
        $this->assertNull(collect($data['rows'])->first(fn ($r) => str_contains((string) ($r['record'] ?? ''), 'GAPNATYES')), 'a complete employee is not listed');
        $this->assertStringNotContainsString('"NP"', json_encode($data), 'the nationality value is never shown');
        foreach ($this->outputs() as $output => $text) {
            $this->assertStringContainsString('GAPNATNO', $text, $output.' lists the employee missing a nationality');
            $this->assertStringNotContainsString('GAPNATYES', $text, $output.' does not list the complete employee');
        }

        // Another company does not see these employees.
        $this->signIn(User::findOrFail(self::OTHER_COMPANY));
        foreach ($this->outputs() as $output => $text) {
            $this->assertStringNotContainsString('GAPNATNO', $text, $output.' is company-scoped');
        }
    }

    /** The report as JSON, print HTML and Excel text, so each check covers all three outputs. */
    private function outputs(): array
    {
        $json = json_encode($this->report());
        $print = $this->get(route('double-entry.reports.finance.print', ['report' => self::KEY]))->assertOk()->getContent();
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => self::KEY]))->assertOk();
        $excel = json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray());

        return ['screen' => $json, 'print' => $print, 'excel' => $excel];
    }

    private function staff(array $permissions): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Gap Staff', 'email' => 'gap-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $staff = User::findOrFail($id);
        if ($permissions !== []) {
            $staff->givePermissionTo($permissions);
        }

        return $staff->fresh();
    }

    public function test_report_is_read_only_and_company_scoped_in_every_output(): void
    {
        $this->item(self::COMPANY, 'GAP scoped item', 0);
        $this->employee(self::COMPANY, 'GAPSCOPE', []);
        $this->employee(self::OTHER_COMPANY, 'GAPOTHERCO', []);
        $journals = DB::table('journal_entries')->count();

        foreach ($this->outputs() as $output => $text) {
            $this->assertStringContainsString('GAPSCOPE', $text, $output.' shows the own company employee');
            $this->assertStringNotContainsString('GAPOTHERCO', $text, $output.' hides the other company employee');
        }
        $this->assertSame($journals, DB::table('journal_entries')->count(), 'no journal is posted');

        $this->signIn(User::findOrFail(self::OTHER_COMPANY));
        foreach ($this->outputs() as $output => $text) {
            $this->assertStringNotContainsString('GAP scoped item', $text, $output);
            $this->assertStringNotContainsString('GAPSCOPE', $text, $output);
            $this->assertStringContainsString('GAPOTHERCO', $text, $output.' shows its own employee');
        }
    }

    public function test_employee_rows_follow_employee_permissions_in_every_output(): void
    {
        $this->employee(self::COMPANY, 'GAPHIDDEN', []);

        // No report permission: every output is closed.
        $this->signIn($this->staff([]));
        foreach (['show', 'print', 'excel'] as $route) {
            $this->assertNotSame(200, $this->getJson(route('double-entry.reports.finance.'.$route, ['report' => self::KEY]))->status(), $route.' is closed');
        }

        // Report permission only: no employee rows anywhere, and the note says why.
        $this->signIn($this->staff(['manage-double-entry-reports']));
        foreach ($this->outputs() as $output => $text) {
            $this->assertStringNotContainsString('GAPHIDDEN', $text, $output.' has no employee rows');
            $this->assertStringContainsString('Employee checks are not shown', $text, $output.' explains why');
        }

        // Own employees only: the staff member sees the employee they created, not the others.
        $own = $this->staff(['manage-double-entry-reports', 'manage-employees', 'manage-own-employees']);
        $this->employee(self::COMPANY, 'GAPOWN', ['creator_id' => $own->id]);
        $this->signIn($own);
        foreach ($this->outputs() as $output => $text) {
            $this->assertStringContainsString('GAPOWN', $text, $output.' shows the own employee');
            $this->assertStringNotContainsString('GAPHIDDEN', $text, $output.' hides employees of others');
        }

        // All employees of the company.
        $this->signIn($this->staff(['manage-double-entry-reports', 'manage-employees', 'manage-any-employees']));
        foreach ($this->outputs() as $output => $text) {
            $this->assertStringContainsString('GAPHIDDEN', $text, $output);
            $this->assertStringContainsString('GAPOWN', $text, $output);
        }
    }

    private function bill(int $company, string $number, string $currency, float $rate, float $balance, string $status = 'posted'): int
    {
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', $company)->value('vendor_id');

        return DB::table('purchase_invoices')->insertGetId([
            'invoice_number' => $number, 'invoice_date' => '2030-01-05', 'due_date' => '2030-02-05', 'vendor_id' => $vendor,
            'currency_code' => $currency, 'base_currency_code' => 'QAR', 'exchange_rate' => $rate,
            'total_amount' => $balance, 'paid_amount' => 0, 'balance_amount' => $balance, 'status' => $status,
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_foreign_currency_open_balances_use_the_saved_rate_and_revalue_nothing(): void
    {
        $this->bill(self::COMPANY, 'FX-BILL-RATED', 'EUR', 3.98765432, 200);
        $this->bill(self::COMPANY, 'FX-BILL-ONE', 'EUR', 1, 50);
        $this->bill(self::COMPANY, 'FX-BILL-DRAFT', 'EUR', 4, 70, 'draft');
        $this->bill(self::COMPANY, 'FX-BILL-PAID', 'EUR', 4, 0, 'paid');
        $this->bill(self::COMPANY, 'FX-BILL-QAR', 'QAR', 1, 90);
        $this->bill(self::OTHER_COMPANY, 'FX-BILL-OTHER', 'EUR', 4, 10);
        $journals = DB::table('journal_entries')->count();
        $balances = DB::table('purchase_invoices')->sum('balance_amount');

        $data = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'foreign-currency-open-balances']))->assertOk()->json();
        $rows = collect($data['rows']);

        $rated = $rows->firstWhere('number', 'FX-BILL-RATED');
        $this->assertEquals(200, $rated['open']);
        $this->assertSame('3.987654', $rated['rate'], 'the saved rate is shown, not a current one');
        $this->assertEquals(797.53, $rated['base']);
        $this->assertSame('', $rated['check']);

        $one = $rows->firstWhere('number', 'FX-BILL-ONE');
        $this->assertSame('warning', $one['_style']);
        $this->assertStringContainsString('Rate is 1', $one['check']);

        foreach (['FX-BILL-DRAFT', 'FX-BILL-PAID', 'FX-BILL-QAR', 'FX-BILL-OTHER'] as $number) {
            $this->assertNull($rows->firstWhere('number', $number), $number.' is not an open foreign-currency document of this company');
        }
        $this->assertSame('250.00', collect($data['summary'])->firstWhere('label', 'Open in EUR')['value']);
        $this->assertGreaterThanOrEqual(1, collect($data['summary'])->firstWhere('label', 'Documents with Rate 1')['value']);
        $this->assertStringContainsString('nothing is revalued', implode(' ', $data['notes']));

        $this->get(route('double-entry.reports.finance.excel', ['report' => 'foreign-currency-open-balances']))->assertOk();
        $this->get(route('double-entry.reports.finance.print', ['report' => 'foreign-currency-open-balances']))->assertOk();
        $this->assertSame($journals, DB::table('journal_entries')->count(), 'no journal is posted');
        $this->assertEquals($balances, DB::table('purchase_invoices')->sum('balance_amount'), 'no balance is changed');
    }
}
