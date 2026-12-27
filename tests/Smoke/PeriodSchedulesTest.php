<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\DoubleEntry\Models\PeriodSchedule;
use Workdo\DoubleEntry\Services\PeriodSchedules;

/**
 * Shakir Step 5 stage S2 (PROVISIONAL): accrual, prepayment and deferred-revenue schedules, preview only.
 * Checks: off by default; months add up exactly (rounding, partial months); journal shapes; every flag
 * (missing account, closed period, source edit, cancellation, overlap); company isolation; permissions;
 * screen/print/Excel parity; audit; and no journal is ever created or changed.
 */
class PeriodSchedulesTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const PERIOD = ['from_date' => '2031-01-01', 'to_date' => '2031-12-31'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(User::findOrFail(self::COMPANY));
    }

    protected function tearDown(): void
    {
        foreach ([self::COMPANY, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
            Cache::forget('company_settings_'.$company.'_public');
        }
        parent::tearDown();
    }

    private function login(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function switchOn(int $company = self::COMPANY): void
    {
        setSetting(PeriodSchedules::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function account(string $code, int $company = self::COMPANY): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', $code)->value('id');
    }

    /** A posted bill of 1 line: 12 x 100 less 0 discount = 1,200.00, posted to 1200 (as if a prepaid asset). */
    private function bill(int $company = self::COMPANY, string $status = 'posted'): array
    {
        $vendor = (int) DB::table('users')->where('created_by', $company)->where('type', 'vendor')->value('id') ?: $company;
        $id = DB::table('purchase_invoices')->insertGetId([
            'invoice_number' => 'QA-S2-'.uniqid(), 'invoice_date' => '2031-01-10', 'due_date' => '2031-02-10', 'vendor_id' => $vendor,
            'subtotal' => 1200, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 1200, 'paid_amount' => 0, 'balance_amount' => 1200,
            'status' => $status, 'exchange_rate' => 1, 'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $line = DB::table('purchase_invoice_items')->insertGetId([
            'invoice_id' => $id, 'item_name' => 'QA annual licence', 'account_id' => $this->account('1200', $company), 'quantity' => 12, 'unit_price' => 100,
            'discount_amount' => 0, 'tax_percentage' => 0, 'tax_amount' => 0, 'total_amount' => 1200, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'line' => $line, 'number' => DB::table('purchase_invoices')->where('id', $id)->value('invoice_number')];
    }

    private function store(array $bill, array $values = []): PeriodSchedule
    {
        $this->post(route('double-entry.period-schedules.store'), $values + [
            'type' => 'prepayment', 'source_line_id' => $bill['line'], 'amount' => 1200, 'start_date' => '2031-01-01', 'end_date' => '2031-12-31',
            'method' => 'equal_months', 'balance_account_id' => $this->account('1200'), 'pl_account_id' => $this->account('5100'),
        ])->assertSessionHasNoErrors();

        return PeriodSchedule::where('created_by', self::COMPANY)->where('source_line_id', $bill['line'])->latest('id')->firstOrFail();
    }

    private function flags(PeriodSchedule $schedule): array
    {
        return collect(app(PeriodSchedules::class)->detail($schedule->fresh())['flags'])->pluck(0)->unique()->values()->all();
    }

    private function journals(): array
    {
        return [DB::table('journal_entries')->count(), DB::table('journal_entry_items')->count(), DB::table('journal_entry_items')->max('updated_at')];
    }

    public function test_months_add_up_exactly_with_rounding_and_partial_months(): void
    {
        $service = app(PeriodSchedules::class);
        $equal = $service->periods(100, '2031-01-01', '2031-03-31', 'equal_months');
        $this->assertSame([33.34, 33.33, 33.33], array_column($equal, 'amount'));

        // 15 Jan to 14 Mar: 17 + 28 + 14 = 59 days.
        $daily = $service->periods(590, '2031-01-15', '2031-03-14', 'daily');
        $this->assertSame([17, 28, 14], array_column($daily, 'days'));
        $this->assertSame([170.0, 280.0, 140.0], array_map('floatval', array_column($daily, 'amount')));
        $this->assertSame('2031-01-15', $daily[0]['from']);
        $this->assertSame('2031-03-14', $daily[2]['to']);

        // A few cents over many months: never negative, still exact.
        $tiny = $service->periods(0.10, '2031-01-01', '2031-12-31', 'equal_months');
        $this->assertCount(12, $tiny);
        $this->assertEqualsWithDelta(0.10, array_sum(array_column($tiny, 'amount')), 0.0000001);
        $this->assertGreaterThanOrEqual(0, min(array_column($tiny, 'amount')));
        foreach ([[1234.57, '2031-02-07', '2032-05-19', 'daily'], [999.99, '2031-01-31', '2031-07-01', 'equal_months'], [0.01, '2031-01-01', '2031-01-31', 'daily'], [7, '2031-03-05', '2031-03-05', 'daily']] as [$amount, $from, $to, $method]) {
            $months = $service->periods($amount, $from, $to, $method);
            $this->assertSame((int) round($amount * 100), (int) round(array_sum(array_column($months, 'amount')) * 100), "{$amount} {$from} {$to} {$method}");
        }
    }

    public function test_off_by_default_nothing_can_change_and_the_report_is_empty(): void
    {
        $this->assertFalse(PeriodSchedules::enabled(self::COMPANY));
        $this->get(route('double-entry.period-schedules.index'))->assertOk();
        $bill = $this->bill();
        $this->post(route('double-entry.period-schedules.store'), ['type' => 'prepayment', 'source_line_id' => $bill['line'], 'amount' => 1, 'start_date' => '2031-01-01', 'end_date' => '2031-01-31', 'method' => 'daily'])
            ->assertForbidden();
        $data = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'period-schedules'] + self::PERIOD))->assertOk()->json();
        $this->assertSame([], $data['rows']);
        $this->assertStringContainsString('switched off', $data['notes'][0]);
    }

    public function test_a_prepayment_previews_its_journals_and_posts_nothing(): void
    {
        $this->switchOn();
        $bill = $this->bill();
        $before = $this->journals();
        $schedule = $this->store($bill);

        $this->assertSame('PS-2031-001', $schedule->number);
        $this->assertSame('purchase_invoice', $schedule->source_type);
        $this->assertSame($bill['id'], (int) $schedule->source_id);
        $this->assertEquals(1200, (float) $schedule->source_amount);
        $detail = app(PeriodSchedules::class)->detail($schedule);
        $this->assertCount(12, $detail['periods']);
        $this->assertEquals(1200, $detail['total']);
        $this->assertSame([], $detail['flags'], 'a clean schedule has no flags');
        $this->assertStringContainsString((string) $bill['id'], (string) $detail['source']['url'], 'the schedule links to its bill');
        $january = $detail['periods'][0]['journal'];
        $this->assertSame([$this->account('5100'), $this->account('1200')], array_column($january, 'account_id'));
        $this->assertEquals([100, 0], array_column($january, 'debit'));
        $this->assertEquals([0, 100], array_column($january, 'credit'));

        // Deferred revenue reverses the shape: Dr deferred revenue, Cr revenue.
        $lines = app(PeriodSchedules::class)->journalLines('deferred_revenue', 11, 22, 50);
        $this->assertSame([[11, 50.0, 0.0], [22, 0.0, 50.0]], array_map(fn ($l) => [$l['account_id'], $l['debit'], $l['credit']], $lines));

        $this->get(route('double-entry.period-schedules.show', $schedule->id))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('detail.total', 1200));
        $this->assertSame($before, $this->journals(), 'no journal created or changed');
        $this->assertSame(['period_schedule created'], DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'period_schedule')
            ->get(['document_type', 'action'])->map(fn ($r) => $r->document_type.' '.$r->action)->all());
    }

    public function test_every_flag_shows_and_wrong_values_are_refused(): void
    {
        $this->switchOn();
        $bill = $this->bill();

        // Wrong kind of account, amount above the line, end before start, another company's line: refused.
        $base = ['type' => 'prepayment', 'source_line_id' => $bill['line'], 'amount' => 1200, 'start_date' => '2031-01-01', 'end_date' => '2031-12-31', 'method' => 'daily'];
        $this->post(route('double-entry.period-schedules.store'), ['balance_account_id' => $this->account('5100')] + $base)->assertSessionHasErrors('balance_account_id');
        $this->post(route('double-entry.period-schedules.store'), ['pl_account_id' => $this->account('4100')] + $base)->assertSessionHasErrors('pl_account_id');
        $this->post(route('double-entry.period-schedules.store'), ['amount' => 1200.01] + $base)->assertSessionHasErrors('amount');
        $this->post(route('double-entry.period-schedules.store'), ['end_date' => '2030-12-31'] + $base)->assertSessionHasErrors('end_date');
        $this->assertSame(0, PeriodSchedule::where('created_by', self::COMPANY)->count());

        // Missing accounts are allowed but flagged.
        $missing = $this->store($bill, ['balance_account_id' => '', 'pl_account_id' => '', 'amount' => 600, 'end_date' => '2031-06-30']);
        $this->assertContains('missing_account', $this->flags($missing));

        // Overlap: a second schedule on the same line and months.
        $second = $this->store($bill, ['amount' => 700, 'start_date' => '2031-06-01']);
        $this->assertContains('overlap', $this->flags($second));
        $this->assertContains('overlap', $this->flags($missing));

        // Closed period.
        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY], ['closed_from' => '2031-01-01', 'closed_through' => '2031-06-30', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertContains('closed_period', $this->flags($second));

        // Source edit, draft and cancellation.
        DB::table('purchase_invoice_items')->where('id', $bill['line'])->update(['unit_price' => 90]);
        $this->assertContains('source_changed', $this->flags($second));
        DB::table('purchase_invoices')->where('id', $bill['id'])->update(['status' => 'draft']);
        $this->assertContains('source_not_final', $this->flags($second));
        DB::table('invoice_status_histories')->insert(['document_type' => 'purchase_invoice', 'document_id' => $bill['id'], 'from_status' => 'posted', 'to_status' => 'paid',
            'action' => 'cancelled', 'reason' => 'QA', 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertContains('source_cancelled', $this->flags($second));
        DB::table('purchase_invoice_items')->where('id', $bill['line'])->delete();
        $this->assertContains('source_missing', $this->flags($second));

        // A source line posted to neither of the schedule's accounts would be counted twice (finance phase 2 D2c:
        // a line posted to the P&L account is fine, the posting moves it with a deferral entry).
        $other = $this->bill();
        $third = (int) DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', 'like', '5%')
            ->whereNotIn('account_code', ['5100'])->orderBy('account_code')->value('id');
        DB::table('purchase_invoice_items')->where('id', $other['line'])->update(['account_id' => $third]);
        $this->assertContains('source_account', $this->flags($this->store($other)));
    }

    public function test_edit_and_cancel_are_audited_and_cancelled_schedules_leave_the_report(): void
    {
        $this->switchOn();
        $bill = $this->bill();
        $schedule = $this->store($bill);
        $this->put(route('double-entry.period-schedules.update', $schedule->id), ['amount' => 600, 'start_date' => '2031-01-01', 'end_date' => '2031-06-30', 'method' => 'daily',
            'balance_account_id' => $this->account('1200'), 'pl_account_id' => $this->account('5100')])->assertSessionHasNoErrors();
        $this->assertEquals(600, (float) $schedule->fresh()->amount);

        // The source changes; the user accepts the new amount, which clears the flag.
        DB::table('purchase_invoice_items')->where('id', $bill['line'])->update(['unit_price' => 90]);
        $this->assertContains('source_changed', $this->flags($schedule));
        $this->put(route('double-entry.period-schedules.update', $schedule->id), ['amount' => 600, 'start_date' => '2031-01-01', 'end_date' => '2031-06-30', 'method' => 'daily',
            'balance_account_id' => $this->account('1200'), 'pl_account_id' => $this->account('5100'), 'refresh_source' => true])->assertSessionHasNoErrors();
        $this->assertEquals(1080, (float) $schedule->fresh()->source_amount);
        $this->assertNotContains('source_changed', $this->flags($schedule));

        $this->post(route('double-entry.period-schedules.cancel', $schedule->id), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('double-entry.period-schedules.cancel', $schedule->id), ['reason' => 'QA wrong line'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $schedule->fresh()->status);
        $this->put(route('double-entry.period-schedules.update', $schedule->id), ['amount' => 1, 'start_date' => '2031-01-01', 'end_date' => '2031-01-31', 'method' => 'daily'])
            ->assertSessionHasErrors('schedule');
        $this->assertContains('cancelled', $this->flags($schedule));

        $data = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'period-schedules'] + self::PERIOD))->assertOk()->json();
        $this->assertFalse(collect($data['rows'])->contains(fn ($r) => ($r['number'] ?? null) === $schedule->number));
        $this->assertEquals(1, collect($data['summary'])->firstWhere('label', 'Cancelled schedules (not shown)')['value']);

        $actions = DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'period_schedule')->orderBy('id')->pluck('action')->all();
        $this->assertSame(['created', 'changed', 'changed', 'cancelled'], $actions);
    }

    public function test_report_screen_print_and_excel_agree(): void
    {
        $this->switchOn();
        $schedule = $this->store($this->bill(), ['amount' => 1000, 'method' => 'daily']);
        $before = $this->journals();
        $data = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'period-schedules'] + self::PERIOD))->assertOk()->json();
        $rows = collect($data['rows'])->where('number', $schedule->number);
        $this->assertCount(12, $rows);
        $this->assertEquals(1000, round($rows->sum('amount'), 2));
        $this->assertEquals(1000, collect($data['summary'])->firstWhere('label', 'Amount in the period')['value']);
        $this->assertNotEmpty($rows->first()['_link']['source'] ?? null, 'each row links to its source document');
        $this->assertNotEmpty($rows->first()['_link']['number'] ?? null, 'and to its schedule');

        $this->get(route('double-entry.reports.finance.print', ['report' => 'period-schedules'] + self::PERIOD))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('report.summary', fn ($s) => collect($s)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all()));
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'period-schedules'] + self::PERIOD))->assertOk();
        $sheet = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false));
        $excelRows = $sheet->filter(fn ($r) => ($r[0] ?? null) === $schedule->number);
        $this->assertCount(12, $excelRows);
        $this->assertEquals($rows->pluck('amount')->map(fn ($v) => round($v, 2))->values()->all(), $excelRows->pluck(6)->map(fn ($v) => round((float) $v, 2))->values()->all());

        // A period filter shows only its months.
        $q1 = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'period-schedules', 'from_date' => '2031-01-01', 'to_date' => '2031-03-31']))->json();
        $this->assertCount(3, collect($q1['rows'])->where('number', $schedule->number));
        $this->assertSame($before, $this->journals());
    }

    public function test_other_companies_and_users_without_the_right_are_kept_out(): void
    {
        $this->switchOn();
        $bill = $this->bill();
        $schedule = $this->store($bill);

        $this->switchOn(self::OTHER);
        $this->login(User::findOrFail(self::OTHER));
        $this->get(route('double-entry.period-schedules.show', $schedule->id))->assertNotFound();
        $this->put(route('double-entry.period-schedules.update', $schedule->id), ['amount' => 1, 'start_date' => '2031-01-01', 'end_date' => '2031-01-31', 'method' => 'daily'])->assertNotFound();
        $this->post(route('double-entry.period-schedules.cancel', $schedule->id), ['reason' => 'x'])->assertNotFound();
        $this->post(route('double-entry.period-schedules.store'), ['type' => 'prepayment', 'source_line_id' => $bill['line'], 'amount' => 1, 'start_date' => '2031-01-01', 'end_date' => '2031-01-31', 'method' => 'daily'])
            ->assertSessionHasErrors('source_line_id');
        $this->get(route('double-entry.period-schedules.index', ['lookup_type' => 'prepayment', 'lookup_number' => $bill['number']]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('schedules', [])->where('lookup.lines', []));
        $data = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'period-schedules'] + self::PERIOD))->json();
        $this->assertStringNotContainsString($schedule->number, json_encode($data));
        $this->assertSame('active', $schedule->fresh()->status);

        $staff = User::forceCreate(['name' => 'Schedule staff', 'email' => 'ps-staff-'.uniqid().'@example.test', 'password' => bcrypt(str()->random(32)),
            'type' => 'staff', 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'email_verified_at' => now()]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff);
        $this->get(route('double-entry.period-schedules.index'))->assertForbidden();
        $this->get(route('double-entry.period-schedules.show', $schedule->id))->assertForbidden();
        $this->put(route('double-entry.period-schedules.switch'), ['enabled' => false])->assertForbidden();
        $this->post(route('double-entry.period-schedules.cancel', $schedule->id), ['reason' => 'x'])->assertForbidden();
    }
}
