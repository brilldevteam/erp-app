<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\DoubleEntry\Services\CashFlowForecast;

/**
 * Shakir Step 5 stage S12 (PROVISIONAL): cash-flow forecast. Read-only.
 * Checks: off by default; due-date buckets from the as-of date; overdue, no due date and unapplied credit/debit
 * notes kept out of the dated totals; partial payments use the open balance; a foreign-currency item at a saved rate
 * is converted, at rate 1 it is Unknown and not added; payments that do not explain the balance are flagged; drafts,
 * cancelled and later documents are left out; nothing changes; company isolation and permissions; parity.
 */
class CashFlowForecastTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 5928;   // few documents, no currency set (QAR by default)
    private const OTHER = 664;
    private const AS_OF = '2031-01-01';

    protected function tearDown(): void
    {
        foreach ([self::COMPANY, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
        }
        parent::tearDown();
    }

    private function login(User|int $user): void
    {
        $user = $user instanceof User ? $user : User::findOrFail($user);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function switchOn(int $company = self::COMPANY): void
    {
        setSetting(CashFlowForecast::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function clone(string $table, array $values): int
    {
        $row = (array) DB::table($table)->where('created_by', self::OTHER)->orderBy('id')->first();
        unset($row['id']);

        return DB::table($table)->insertGetId(array_merge($row, ['created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'currency_code' => 'QAR', 'base_currency_code' => 'QAR', 'exchange_rate' => 1,
            'created_at' => now(), 'updated_at' => now()], $values));
    }

    private function invoice(string $number, ?string $due, float $total, float $paid, array $extra = []): int
    {
        return $this->clone('sales_invoices', $extra + ['invoice_number' => $number, 'invoice_date' => '2030-12-01', 'due_date' => $due, 'status' => 'posted', 'quotation_id' => null,
            'total_amount' => $total, 'paid_amount' => $paid, 'balance_amount' => round($total - $paid, 2)]);
    }

    private function bill(string $number, ?string $due, float $total, float $paid, array $extra = []): int
    {
        return $this->clone('purchase_invoices', $extra + ['invoice_number' => $number, 'invoice_date' => '2030-12-01', 'due_date' => $due, 'status' => 'posted',
            'total_amount' => $total, 'paid_amount' => $paid, 'debit_note_applied' => 0, 'balance_amount' => round($total - $paid, 2)]);
    }

    private function report(string $asOf = self::AS_OF): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'cash-flow-forecast', 'as_of_date' => $asOf]))->assertOk()->json();
    }

    private function summary(array $report): array
    {
        return collect($report['summary'])->pluck('value', 'label')->all();
    }

    private function row(array $report, string $number): ?array
    {
        return collect($report['rows'])->first(fn ($r) => str_ends_with((string) ($r['label'] ?? ''), ' '.$number));
    }

    private function bucket(array $report, string $prefix): ?array
    {
        return collect($report['rows'])->first(fn ($r) => empty($r['level']) && str_starts_with((string) $r['label'], $prefix));
    }

    public function test_off_by_default(): void
    {
        $this->login(self::COMPANY);
        $this->assertFalse(CashFlowForecast::enabled(self::COMPANY));
        $this->assertSame([], $this->report()['rows']);
    }

    public function test_buckets_partial_payments_notes_currencies_and_flags(): void
    {
        $this->login(self::COMPANY);
        $this->switchOn();
        $before = $this->summary($this->report());
        $journals = DB::table('journal_entries')->count();

        $this->invoice('CF-OVERDUE', '2030-12-20', 300, 0);                       // overdue receivable 300
        $this->invoice('CF-D7', '2031-01-05', 1000, 400);                         // partial: 600 in, next 7 days
        $this->invoice('CF-D30', '2031-01-20', 250.55, 0);                        // 8 to 30 days
        $this->invoice('CF-MISMATCH', '2031-01-03', 500, 100, ['balance_amount' => 300]);   // payments do not explain 300
        $this->invoice('CF-DRAFT', '2031-01-03', 999, 0, ['status' => 'draft']);
        $cancel = $this->invoice('CF-CANCEL', '2031-01-03', 999, 0);              // cancelled: history row, left out even with a balance
        DB::table('invoice_status_histories')->insert(['document_type' => 'sales_invoice', 'document_id' => $cancel, 'from_status' => 'posted', 'to_status' => 'paid',
            'action' => 'cancelled', 'reason' => 'S12 test', 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->invoice('CF-LATER-DOC', '2031-01-03', 999, 0, ['invoice_date' => '2031-02-01']);
        $this->invoice('CF-PAID', '2031-01-03', 999, 999);
        $this->bill('CF-BILL-D60', '2031-02-15', 700, 0);                         // out 700 in 31 to 60 days
        $this->bill('CF-USD', '2031-01-25', 100, 0, ['currency_code' => 'USD', 'exchange_rate' => 3.64]);   // out 364.00
        $this->bill('CF-USD1', '2031-01-25', 50, 0, ['currency_code' => 'USD', 'exchange_rate' => 1]);      // unknown
        $this->clone('credit_notes', ['credit_note_number' => 'CF-CN', 'credit_note_date' => '2030-12-15', 'status' => 'approved', 'invoice_id' => null, 'return_id' => null,
            'total_amount' => 100, 'applied_amount' => 0, 'balance_amount' => 100]);

        $report = $this->report();
        foreach (['CF-DRAFT', 'CF-CANCEL', 'CF-LATER-DOC', 'CF-PAID'] as $left) {
            $this->assertNull($this->row($report, $left), $left);
        }
        $this->assertSame(600.0, (float) $this->row($report, 'CF-D7')['in']);
        $this->assertSame('4', $this->row($report, 'CF-D7')['days']);
        $this->assertSame(-364.0, (float) $this->row($report, 'CF-USD')['net']);
        $this->assertStringContainsString('100.00 USD @ 3.64', $this->row($report, 'CF-USD')['open']);
        $usd1 = $this->row($report, 'CF-USD1');
        $this->assertNull($usd1['out']);
        $this->assertStringContainsString('Unknown value, not added.', $usd1['flags']);
        $this->assertStringContainsString('do not explain the open balance', $this->row($report, 'CF-MISMATCH')['flags']);
        $this->assertSame(-100.0, (float) $this->row($report, 'CF-CN')['in']);
        $this->assertNull($this->bucket($report, 'Company-currency value unknown')['net'], 'unknown bucket is never added');

        $after = $this->summary($report);
        $delta = fn ($label) => round((float) $after[$label] - (float) $before[$label], 2);
        $this->assertSame(round(600 + 300 + 250.55, 2), $delta('Dated receipts expected (not yet due)'));     // D7 + MISMATCH + D30
        $this->assertSame(round(700 + 364, 2), $delta('Dated payments expected (not yet due)'));
        $this->assertSame(300.0, $delta('Overdue receivables'));
        // Invoices and bills always have a due date (the columns are NOT NULL); only unapplied notes are undated.
        $this->assertSame(-100.0, $delta('Not dated (no due date, unapplied credit and debit notes), net'));
        $this->assertSame(1.0, $delta('Items with unknown company-currency value (not added)'));
        $this->assertSame([999.0, 999.0], [(float) DB::table('sales_invoices')->where('id', $cancel)->value('balance_amount'), (float) DB::table('sales_invoices')->where('id', $cancel)->value('total_amount')], 'source document unchanged');
        $this->assertContains('This is NOT a cash balance', array_map(fn ($n) => substr($n, strpos($n, 'This is NOT'), 26), $report['notes']));
        $this->assertSame($journals, DB::table('journal_entries')->count(), 'nothing is posted');
    }

    public function test_screen_print_and_excel_agree(): void
    {
        $this->login(self::COMPANY);
        $this->switchOn();
        $this->invoice('CF-PARITY', '2031-01-10', 1234.56, 0);
        $this->bill('CF-PARITY-B', '2031-01-12', 111.11, 0);
        $data = $this->report();
        $this->get(route('double-entry.reports.finance.print', ['report' => 'cash-flow-forecast', 'as_of_date' => self::AS_OF]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('report.summary', fn ($s) => collect($s)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all())
                ->where('report.rows', fn ($rows) => collect($rows)->map(fn ($r) => [$r['label'], $r['in'] ?? null, $r['out'] ?? null])->all()
                    == collect($data['rows'])->map(fn ($r) => [$r['label'], $r['in'] ?? null, $r['out'] ?? null])->all()));
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'cash-flow-forecast', 'as_of_date' => self::AS_OF]))->assertOk();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false);
        $line = collect($sheet)->first(fn ($r) => str_contains((string) $r[0], 'CF-PARITY') && !str_contains((string) $r[0], 'CF-PARITY-B'));
        $this->assertNotNull($line);
        $this->assertContains(1234.56, array_map(fn ($v) => is_numeric($v) ? round((float) $v, 2) : $v, $line));
        $this->assertStringContainsString('NOT a cash balance', json_encode($sheet));
    }

    public function test_company_isolation_and_permissions(): void
    {
        $this->login(self::COMPANY);
        $this->switchOn();
        $this->invoice('CF-ISOLATED', '2031-01-10', 555, 0);
        $this->login(self::OTHER);
        $this->switchOn(self::OTHER);
        $this->assertStringNotContainsString('CF-ISOLATED', json_encode($this->report()));

        $staff = User::where('created_by', self::COMPANY)->where('type', 'staff')->firstOrFail();
        $staff->syncRoles([]);
        $staff->syncPermissions([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff->fresh());
        $this->getJson(route('double-entry.reports.finance.show', ['report' => 'cash-flow-forecast', 'as_of_date' => self::AS_OF]))->assertForbidden();
        $this->get(route('double-entry.report-schedules.index'))->assertForbidden();
        $this->put(route('double-entry.report-schedules.forecast-switch'), ['enabled' => false])->assertForbidden();
        $staff->syncPermissions(Permission::whereIn('name', ['manage-double-entry-reports'])->get());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff->fresh());
        $this->assertNotNull($this->row($this->report(), 'CF-ISOLATED'));
    }
}
