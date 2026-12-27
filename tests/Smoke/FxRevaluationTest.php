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
use Workdo\DoubleEntry\Services\FxRevaluation;

/**
 * Shakir Step 5 stage S3 (PROVISIONAL): FX revaluation preview. Checks: off by default; open amounts after
 * partial payments; gains and losses on receivables and payables; cent rounding; the journal and its
 * next-day reversal balance; rate-1 documents flagged and not changed; missing rates; closed periods;
 * company isolation; permissions; screen/print/Excel parity; no journal or balance changes.
 *
 * Fixtures use EUR so the company's real documents (USD) do not enter the journal.
 */
class FxRevaluationTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const DATE = '2031-01-31';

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
        setSetting(FxRevaluation::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function account(string $code, int $company = self::COMPANY): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', $code)->value('id');
    }

    private function document(string $table, float $total, float $rate, string $date, string $currency = 'EUR'): array
    {
        $party = $table === 'sales_invoices' ? 'customer_id' : 'vendor_id';
        $number = 'QA-FX-'.uniqid();
        $id = DB::table($table)->insertGetId([
            'invoice_number' => $number, 'invoice_date' => $date, 'due_date' => $date, $party => self::COMPANY,
            'subtotal' => $total, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => $total, 'paid_amount' => 0, 'balance_amount' => $total,
            'status' => 'posted', 'currency_code' => $currency, 'base_currency_code' => 'QAR', 'exchange_rate' => $rate,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'number' => $number, 'table' => $table];
    }

    private function pay(array $document, float $amount, string $date): void
    {
        [$payments, $allocations, $party] = $document['table'] === 'sales_invoices'
            ? ['customer_payments', 'customer_payment_allocations', 'customer_id'] : ['vendor_payments', 'vendor_payment_allocations', 'vendor_id'];
        $payment = DB::table($payments)->insertGetId(['payment_number' => 'QA-FXP-'.uniqid(), 'payment_date' => $date, $party => self::COMPANY, 'bank_account_id' => 1,
            'payment_amount' => $amount, 'status' => 'cleared', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        DB::table($allocations)->insert(['payment_id' => $payment, 'invoice_id' => $document['id'], 'allocated_amount' => $amount, 'created_at' => now(), 'updated_at' => now()]);
        DB::table($document['table'])->where('id', $document['id'])->update(['paid_amount' => DB::raw("paid_amount + {$amount}"), 'balance_amount' => DB::raw("balance_amount - {$amount}")]);
    }

    private function setUpCase(): array
    {
        $this->switchOn();
        $this->put(route('double-entry.fx-revaluation.accounts'), ['gain_account_id' => $this->account('4300'), 'loss_account_id' => $this->account('5810')])->assertSessionHasNoErrors();
        $this->post(route('double-entry.fx-revaluation.rates.store'), ['rate_date' => self::DATE, 'currency_code' => 'eur', 'rate' => 4.05])->assertSessionHasNoErrors();
        $bill = $this->document('purchase_invoices', 1000, 4.00, '2031-01-10');
        $this->pay($bill, 400, '2031-01-20');
        $this->pay($bill, 100, '2031-02-05');           // after the date: still open on 31 Jan
        $gain = $this->document('sales_invoices', 500, 4.00, '2031-01-05');
        $loss = $this->document('sales_invoices', 333.33, 4.1234, '2031-01-06');

        return compact('bill', 'gain', 'loss');
    }

    private function report(string $date = self::DATE): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'fx-revaluation-preview', 'as_of_date' => $date]))->assertOk()->json();
    }

    private function row(array $data, string $number): array
    {
        return collect($data['rows'])->first(fn ($r) => ($r['number'] ?? null) === $number) ?? [];
    }

    /** Journal lines of one section: [account label => [debit, credit]]. */
    private function journal(array $data, string $startsWith): array
    {
        $rows = $data['rows'];
        $start = collect($rows)->search(fn ($r) => str_starts_with($r['type'] ?? '', $startsWith));
        $lines = [];
        for ($i = $start + 1; $i < count($rows) && ($rows[$i]['_style'] ?? null) !== 'subtotal'; $i++) {
            if (in_array($rows[$i]['type'] ?? '', ['Dr', 'Cr'], true)) {
                $lines[$rows[$i]['party']] = [round((float) ($rows[$i]['debit'] ?? 0), 2), round((float) ($rows[$i]['credit'] ?? 0), 2)];
            }
        }

        return $lines;
    }

    private function summary(array $data, string $label)
    {
        return collect($data['summary'])->firstWhere('label', $label)['value'];
    }

    private function label(string $code): string
    {
        $a = DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $code)->first();

        return $a->account_code.' - '.$a->account_name;
    }

    public function test_off_by_default_nothing_can_change_and_the_preview_is_empty(): void
    {
        $this->assertFalse(FxRevaluation::enabled(self::COMPANY));
        $this->get(route('double-entry.fx-revaluation.index'))->assertOk();
        $this->post(route('double-entry.fx-revaluation.rates.store'), ['rate_date' => self::DATE, 'currency_code' => 'EUR', 'rate' => 4])->assertForbidden();
        $this->put(route('double-entry.fx-revaluation.accounts'), ['gain_account_id' => $this->account('4300')])->assertForbidden();
        $data = $this->report();
        $this->assertSame([], $data['rows']);
        $this->assertStringContainsString('switched off', $data['notes'][0]);
    }

    public function test_partial_payments_gains_losses_rounding_and_the_reversal(): void
    {
        ['bill' => $bill, 'gain' => $gain, 'loss' => $loss] = $this->setUpCase();
        $before = [DB::table('journal_entries')->count(), DB::table('journal_entry_items')->count(),
            DB::table('purchase_invoices')->where('id', $bill['id'])->value('balance_amount'), DB::table('sales_invoices')->where('id', $loss['id'])->value('exchange_rate')];
        $data = $this->report();

        // Bill: 1,000 less 400 paid by 31 Jan (the 100 paid on 5 Feb is later) = 600 open.
        $b = $this->row($data, $bill['number']);
        $this->assertEquals([600, 2400, 2430, 30], [$b['open'], $b['booked'], $b['revalued'], $b['difference']], 'payable worth 30 more: a loss');
        $g = $this->row($data, $gain['number']);
        $this->assertEquals([500, 2000, 2025, 25], [$g['open'], $g['booked'], $g['revalued'], $g['difference']], 'receivable worth 25 more: a gain');
        // 333.33 x 4.1234 = 1,374.4529 -> 1,374.45; x 4.05 = 1,349.9865 -> 1,349.99; difference -24.46.
        $l = $this->row($data, $loss['number']);
        $this->assertEquals([1374.45, 1349.99, -24.46], [$l['booked'], $l['revalued'], $l['difference']]);
        $this->assertNotEmpty($b['_link']['number'] ?? null, 'each document links to its source');

        $this->assertEquals(25, $this->summary($data, 'Unrealised gain in the proposed journal'));
        $this->assertEquals(54.46, $this->summary($data, 'Unrealised loss in the proposed journal'));
        $this->assertEquals(-29.46, $this->summary($data, 'Net gain (loss) in the proposed journal'));
        $this->assertEquals(0, $this->summary($data, 'Net gain (loss) left out'));
        $this->assertEquals(-29.46, $this->summary($data, 'Total potential net gain (loss)'));
        $this->assertSame('In', $b['journal']);

        // Each account is netted to one side: AR +25 -24.46 = Dr 0.54; AP Cr 30; gain Cr 25; loss Dr 54.46.
        $journal = $this->journal($data, 'Proposed revaluation journal on 2031-01-31');
        $this->assertEquals([0.54, 0], $journal[$this->label('1100')]);
        $this->assertEquals([0, 30], $journal[$this->label('2000')]);
        $this->assertEquals([0, 25], $journal[$this->label('4300')]);
        $this->assertEquals([54.46, 0], $journal[$this->label('5810')]);
        $this->assertEquals(round(array_sum(array_column($journal, 0)), 2), round(array_sum(array_column($journal, 1)), 2), 'balanced');
        $reversal = $this->journal($data, 'Proposed reversal on 2031-02-01');
        foreach ($journal as $account => [$debit, $credit]) {
            $this->assertEquals([$credit, $debit], $reversal[$account], "reversal of {$account}");
        }

        // A month later the second payment is in: 500 open.
        $this->post(route('double-entry.fx-revaluation.rates.store'), ['rate_date' => '2031-02-28', 'currency_code' => 'EUR', 'rate' => 4.0])->assertSessionHasNoErrors();
        $this->assertEquals(500, $this->row($this->report('2031-02-28'), $bill['number'])['open']);

        $this->assertSame($before, [DB::table('journal_entries')->count(), DB::table('journal_entry_items')->count(),
            DB::table('purchase_invoices')->where('id', $bill['id'])->value('balance_amount'), DB::table('sales_invoices')->where('id', $loss['id'])->value('exchange_rate')], 'nothing posted or changed');
    }

    public function test_rate_one_missing_rate_and_closed_period_are_flagged(): void
    {
        $this->setUpCase();
        $rateOne = $this->document('purchase_invoices', 100, 1, '2031-01-15');
        $noRate = $this->document('sales_invoices', 50, 3.9, '2031-01-15', 'GBP');
        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY], ['closed_from' => '2031-01-01', 'closed_through' => self::DATE, 'created_at' => now(), 'updated_at' => now()]);
        $data = $this->report();

        $this->assertStringContainsString('rate 1', $this->row($data, $rateOne['number'])['check']);
        $this->assertEquals(1, (float) DB::table('purchase_invoices')->where('id', $rateOne['id'])->value('exchange_rate'), 'not corrected');
        $this->assertStringContainsString('No closing rate for GBP', $this->row($data, $noRate['number'])['check']);
        $this->assertNull($this->row($data, $noRate['number'])['difference']);
        $this->assertGreaterThanOrEqual(1, $this->summary($data, 'Documents saved at rate 1'));
        $this->assertGreaterThanOrEqual(1, $this->summary($data, 'Currencies without a closing rate'));
        $this->assertEquals(1, $this->summary($data, 'Journal dates in closed periods'), 'the revaluation date is closed; the reversal date is open');
        $this->assertTrue(collect($data['rows'])->contains(fn ($r) => ($r['type'] ?? null) === 'Closed period'));
    }

    public function test_the_two_brill_usd_bills_at_rate_one_are_flagged_and_left_alone(): void
    {
        $this->switchOn();
        $today = now()->toDateString();
        $this->post(route('double-entry.fx-revaluation.rates.store'), ['rate_date' => $today, 'currency_code' => 'USD', 'rate' => 3.64])->assertSessionHasNoErrors();
        $data = $this->report($today);
        foreach (['PI-2026-10-002', 'PI-2026-10-003'] as $number) {
            $row = $this->row($data, $number);
            $this->assertNotEmpty($row, $number);
            $this->assertStringContainsString('Saved at rate 1 between USD and QAR', $row['check']);
            $this->assertEquals(1, (float) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->where('invoice_number', $number)->value('exchange_rate'));
        }
    }

    public function test_screen_print_and_excel_agree(): void
    {
        ['bill' => $bill] = $this->setUpCase();
        $data = $this->report();
        $this->get(route('double-entry.reports.finance.print', ['report' => 'fx-revaluation-preview', 'as_of_date' => self::DATE]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('report.summary', fn ($s) => collect($s)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all()));
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'fx-revaluation-preview', 'as_of_date' => self::DATE]))->assertOk();
        $sheet = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false));
        $row = $sheet->first(fn ($r) => in_array($bill['number'], $r, true));
        $this->assertEquals([600, 2400, 2430, 30], [(float) $row[4], (float) $row[6], (float) $row[8], (float) $row[9]]);
        $loss = $sheet->first(fn ($r) => ($r[2] ?? null) === $this->label('5810'));
        $this->assertEquals(54.46, round((float) $loss[10], 2));
    }

    public function test_other_companies_and_users_without_the_right_are_kept_out(): void
    {
        ['bill' => $bill] = $this->setUpCase();
        $rate = DB::table('fx_revaluation_rates')->where('created_by', self::COMPANY)->value('id');

        $this->switchOn(self::OTHER);
        $this->login(User::findOrFail(self::OTHER));
        $this->delete(route('double-entry.fx-revaluation.rates.destroy', $rate))->assertNotFound();
        $this->put(route('double-entry.fx-revaluation.accounts'), ['gain_account_id' => $this->account('4300')])->assertSessionHasErrors('gain_account_id');
        $this->get(route('double-entry.fx-revaluation.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('rates', []));
        $this->assertStringNotContainsString($bill['number'], json_encode($this->report()));
        $this->assertSame(1, DB::table('fx_revaluation_rates')->where('id', $rate)->count());

        $staff = User::forceCreate(['name' => 'FX staff', 'email' => 'fx-staff-'.uniqid().'@example.test', 'password' => bcrypt(str()->random(32)),
            'type' => 'staff', 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'email_verified_at' => now()]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff);
        $this->get(route('double-entry.fx-revaluation.index'))->assertForbidden();
        $this->post(route('double-entry.fx-revaluation.rates.store'), ['rate_date' => self::DATE, 'currency_code' => 'GBP', 'rate' => 4])->assertForbidden();
        $this->delete(route('double-entry.fx-revaluation.rates.destroy', $rate))->assertForbidden();

        // Audit: switch, accounts, rate.
        $this->login(User::findOrFail(self::COMPANY));
        $actions = DB::table('audit_logs')->where('company_id', self::COMPANY)->where(fn ($q) => $q->where('document_type', 'fx_revaluation_rate')->orWhere('document_number', 'like', 'FX revaluation%'))
            ->orderBy('id')->get(['document_type', 'action'])->map(fn ($r) => $r->document_type.' '.$r->action)->all();
        $this->assertSame(['setting changed', 'fx_revaluation_rate created'], array_values(array_slice($actions, -2)));
    }

    /** A bill at rate 1 and an imported invoice whose balance has no payments behind it. */
    private function flaggedCase(): array
    {
        $case = $this->setUpCase();
        $case['rateOne'] = $this->document('purchase_invoices', 100, 1, '2031-01-15');           // 100 x 4.05 - 100 = 305 loss
        $case['imported'] = $this->document('sales_invoices', 200, 4.00, '2031-01-16');           // 200 x 0.05 = 10 gain
        DB::table('sales_invoices')->where('id', $case['imported']['id'])->update(['paid_amount' => 200, 'balance_amount' => 0]); // paid with no allocation

        return $case;
    }

    /** The rows of a section's three subtotal lines: [in journal, left out, total potential]. */
    private function subtotals(array $data, string $section): array
    {
        $rows = $data['rows'];
        $start = collect($rows)->search(fn ($r) => str_starts_with($r['type'] ?? '', $section));
        $values = [];
        foreach (array_slice($rows, $start + 1) as $r) {
            if (in_array($r['type'] ?? '', ['Difference in the proposed journal', 'Difference left out', 'Total potential difference'], true)) {
                $values[] = round((float) $r['difference'], 2);
                if (count($values) === 3) {
                    break;
                }
            }
        }

        return $values;
    }

    public function test_flagged_documents_stay_visible_but_are_left_out_of_the_journal_and_reversal(): void
    {
        ['rateOne' => $rateOne, 'imported' => $imported] = $this->flaggedCase();
        $data = $this->report();

        $r = $this->row($data, $rateOne['number']);
        $this->assertEquals([100, 100, 405, 305], [$r['open'], $r['booked'], $r['revalued'], $r['difference']], 'still shown with its difference');
        $this->assertSame('Left out', $r['journal']);
        $this->assertStringContainsString('rate 1', $r['check']);
        $i = $this->row($data, $imported['number']);
        $this->assertSame('Left out', $i['journal']);
        $this->assertStringContainsString('do not explain the current balance', $i['check']);

        // The journal and its reversal are exactly the eligible documents' (the base case).
        $journal = $this->journal($data, 'Proposed revaluation journal on 2031-01-31');
        $this->assertEquals([0.54, 0], $journal[$this->label('1100')]);
        $this->assertEquals([0, 30], $journal[$this->label('2000')]);
        $this->assertEquals([0, 25], $journal[$this->label('4300')]);
        $this->assertEquals([54.46, 0], $journal[$this->label('5810')]);
        $reversal = $this->journal($data, 'Proposed reversal on 2031-02-01');
        $this->assertEquals([30, 0], $reversal[$this->label('2000')]);
        $this->assertEquals([0, 54.46], $reversal[$this->label('5810')]);

        // Eligible, left out and total potential, per section and in the summary.
        $this->assertEquals([30, 305, 335], $this->subtotals($data, 'Bill ('));
        $this->assertEquals([0.54, 10, 10.54], $this->subtotals($data, 'Sales Invoice ('));
        $this->assertEquals(-29.46, $this->summary($data, 'Net gain (loss) in the proposed journal'));
        $this->assertEquals(-295, $this->summary($data, 'Net gain (loss) left out'), '-305 loss + 10 gain');
        $this->assertEquals(-324.46, $this->summary($data, 'Total potential net gain (loss)'));
        $this->assertEquals(2, $this->summary($data, 'Documents left out of the journal'));

        // Print and Excel carry the same three amounts.
        $this->get(route('double-entry.reports.finance.print', ['report' => 'fx-revaluation-preview', 'as_of_date' => self::DATE]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('report.summary', fn ($s) => collect($s)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all()));
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'fx-revaluation-preview', 'as_of_date' => self::DATE]))->assertOk();
        $sheet = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false));
        $value = fn (string $label) => round((float) ($sheet->first(fn ($row) => ($row[0] ?? null) === $label)[1] ?? 0), 2);
        $this->assertEquals([-29.46, -295.0, -324.46], [$value('Net gain (loss) in the proposed journal'), $value('Net gain (loss) left out'), $value('Total potential net gain (loss)')]);
        $excelRow = $sheet->first(fn ($row) => in_array($rateOne['number'], $row, true));
        $this->assertSame('Left out', $excelRow[12]);
        $totals = $sheet->filter(fn ($row) => in_array($row[0] ?? null, ['Difference in the proposed journal', 'Difference left out', 'Total potential difference'], true))->map(fn ($row) => round((float) $row[9], 2))->values()->all();
        $this->assertEquals([0.54, 10, 10.54, 30, 305, 335], $totals, "sales invoices first, then bills");
    }

    public function test_a_review_lets_a_flagged_document_in_without_changing_it_and_lapses_when_the_document_changes(): void
    {
        ['rateOne' => $rateOne, 'bill' => $bill] = $this->flaggedCase();
        $source = fn () => (array) DB::table('purchase_invoices')->where('id', $rateOne['id'])->first();
        $before = [$source(), DB::table('journal_entries')->count(), DB::table('vendor_payment_allocations')->count()];

        // Only flagged, open documents of the company can be reviewed; a reason is required.
        $this->post(route('double-entry.fx-revaluation.reviews.store'), ['document_type' => 'purchase_invoice', 'document_id' => $rateOne['id'], 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('double-entry.fx-revaluation.reviews.store'), ['document_type' => 'purchase_invoice', 'document_id' => $bill['id'], 'reason' => 'Rate checked'])->assertSessionHasErrors('document_id');
        $this->post(route('double-entry.fx-revaluation.reviews.store'), ['document_type' => 'purchase_invoice', 'document_id' => $rateOne['id'], 'reason' => 'Rate 1 confirmed with the supplier contract'])->assertSessionHasNoErrors();
        $this->post(route('double-entry.fx-revaluation.reviews.store'), ['document_type' => 'purchase_invoice', 'document_id' => $rateOne['id'], 'reason' => 'Again'])->assertSessionHasErrors('document_id');

        $data = $this->report();
        $r = $this->row($data, $rateOne['number']);
        $this->assertSame('Included by manual review', $r['journal']);
        $this->assertStringContainsString('Included by manual review: source data unchanged. Reviewed by', $r['check']);
        $this->assertStringContainsString('Rate 1 confirmed with the supplier contract', $r['check']);
        $this->assertStringContainsString('rate 1', $r['check'], 'the flag stays visible');
        $journal = $this->journal($data, 'Proposed revaluation journal on 2031-01-31');
        $this->assertEquals([0, 335], $journal[$this->label('2000')], '30 + 305 now in');
        $this->assertEquals([359.46, 0], $journal[$this->label('5810')]);
        $this->assertEquals(1, $this->summary($data, 'Documents left out of the journal'), 'only the imported invoice');
        $this->assertSame($before, [$source(), DB::table('journal_entries')->count(), DB::table('vendor_payment_allocations')->count()], 'review changes nothing in the document');

        // Any reviewed value changing (here the balance) ends the review: left out again.
        DB::table('purchase_invoices')->where('id', $rateOne['id'])->update(['balance_amount' => 99]);
        $r = $this->row($this->report(), $rateOne['number']);
        $this->assertSame('Left out', $r['journal']);
        $this->assertStringContainsString('no longer applies', $r['check']);

        // A document corrected at its source needs no review: the flag clears and it is in.
        DB::table('purchase_invoices')->where('id', $rateOne['id'])->update(['balance_amount' => 100, 'exchange_rate' => 4.00]);
        $this->assertSame('In', $this->row($this->report(), $rateOne['number'])['journal']);

        // Another company cannot review or remove; staff without the right are refused; audit records it.
        $review = DB::table('fx_revaluation_reviews')->where('created_by', self::COMPANY)->value('id');
        $this->switchOn(self::OTHER);
        $this->login(User::findOrFail(self::OTHER));
        $this->post(route('double-entry.fx-revaluation.reviews.store'), ['document_type' => 'purchase_invoice', 'document_id' => $rateOne['id'], 'reason' => 'Not mine'])->assertSessionHasErrors('document_id');
        $this->delete(route('double-entry.fx-revaluation.reviews.destroy', $review))->assertNotFound();
        $staff = User::forceCreate(['name' => 'FX staff', 'email' => 'fx-staff-'.uniqid().'@example.test', 'password' => bcrypt(str()->random(32)),
            'type' => 'staff', 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'email_verified_at' => now()]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff);
        $this->delete(route('double-entry.fx-revaluation.reviews.destroy', $review))->assertForbidden();
        $this->login(User::findOrFail(self::COMPANY));
        $this->delete(route('double-entry.fx-revaluation.reviews.destroy', $review))->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('fx_revaluation_reviews')->where('id', $review)->count());
        $this->assertSame(['created', 'deleted'], DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'fx_revaluation_review')->orderBy('id')->pluck('action')->all());
        // The audit trail shows who reviewed, why and when, and the reviewed values.
        $created = DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'fx_revaluation_review')->where('action', 'created')->first();
        $this->assertSame(User::findOrFail(self::COMPANY)->name, $created->user_name);
        $this->assertSame($rateOne['number'], $created->document_number);
        $this->assertNotEmpty($created->created_at);
        $values = json_decode($created->new_values, true);
        $this->assertSame('Rate 1 confirmed with the supplier contract', $values['reason']);
        $this->assertSame('1.00000000', $values['snapshot']['exchange_rate'] ?? json_decode($values['snapshot'], true)['exchange_rate']);
    }
}
