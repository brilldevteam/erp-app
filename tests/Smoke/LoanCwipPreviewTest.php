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
use Workdo\DoubleEntry\Models\CwipProject;
use Workdo\DoubleEntry\Models\FinanceLoan;
use Workdo\DoubleEntry\Services\CwipPreview;
use Workdo\DoubleEntry\Services\FinanceLoans;

/**
 * Shakir Step 5 stage S9 (PROVISIONAL): loan register with a repayment schedule preview, and CWIP projects with
 * a capitalisation preview. Checks: both off by default and changes refused while off; annuity and
 * equal-principal schedules add up exactly (rounding), unknown rate stays Unknown; partial repayments applied
 * oldest first; missing-data flags; cost lines only from posted documents, no duplicates, changes after linking
 * flagged; screen/print/Excel parity; company isolation, permissions and audit; nothing is posted, no balance
 * changes and existing assets are untouched.
 */
class LoanCwipPreviewTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const BANK = 1572;        // 1010 QIB (assets)
    private array $acc = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->acc = DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->whereIn('account_code', ['1010', '1500', '1600', '2300', '5810'])->pluck('id', 'account_code')->all();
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
        setSetting(FinanceLoans::ENABLED, 'on', $company);
        setSetting(CwipPreview::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function staff(array $permissions): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Loan Staff', 'email' => 's9-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    /** A journal of the company with one debit line on $account and the balancing credit on the bank. */
    private function journal(string $number, int $account, float $amount, string $status = 'posted', int $company = self::COMPANY): array
    {
        $id = DB::table('journal_entries')->insertGetId([
            'journal_number' => $number, 'journal_date' => '2026-12-10', 'entry_type' => 'manual', 'reference_type' => 'manual', 'reference_id' => 0, 'description' => 'S9 test', 'total_debit' => $amount, 'total_credit' => $amount,
            'status' => $status, 'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $line = DB::table('journal_entry_items')->insertGetId(['journal_entry_id' => $id, 'description' => 'S9 test', 'account_id' => $account, 'debit_amount' => $amount, 'credit_amount' => 0, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('journal_entry_items')->insert(['journal_entry_id' => $id, 'description' => 'S9 test', 'account_id' => self::BANK, 'debit_amount' => 0, 'credit_amount' => $amount, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);

        return ['id' => $id, 'line' => $line];
    }

    private function loanData(array $extra = []): array
    {
        return $extra + [
            'lender' => 'S9 Bank', 'reference' => 'S9-LOAN', 'principal' => '10000', 'annual_rate' => '6', 'start_date' => '2027-01-01', 'first_payment_date' => '2027-02-01',
            'instalments' => '12', 'frequency' => 'monthly', 'method' => 'annuity', 'liability_account_id' => $this->acc['2300'], 'interest_account_id' => $this->acc['5810'],
            'bank_account_id' => $this->acc['1010'], 'drawdown_journal_number' => '', 'notes' => '',
        ];
    }

    private function report(string $key, array $query = []): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => $key] + $query))->assertOk()->json();
    }

    private function counts(): array
    {
        return [
            'journals' => DB::table('journal_entries')->count(), 'journal_lines' => DB::table('journal_entry_items')->count(),
            'assets' => DB::table('assets')->count(), 'depreciations' => DB::table('asset_depreciations')->count(),
            'asset_sum' => (string) DB::table('assets')->sum('purchase_cost'), 'bank' => (string) DB::table('bank_accounts')->sum('current_balance'),
        ];
    }

    public function test_off_by_default_and_changes_refused_while_off(): void
    {
        $this->assertFalse(FinanceLoans::enabled(self::COMPANY));
        $this->assertFalse(CwipPreview::enabled(self::COMPANY));
        $this->get(route('double-entry.loans.index'))->assertOk();
        $this->get(route('double-entry.cwip.index'))->assertOk();
        $this->post(route('double-entry.loans.store'), $this->loanData())->assertForbidden();
        $this->post(route('double-entry.cwip.store'), ['name' => 'Off'])->assertForbidden();
        $this->assertSame(0, FinanceLoan::where('created_by', self::COMPANY)->count());
        $this->assertSame([], $this->report('loan-schedule-preview')['rows']);
        $this->assertSame([], $this->report('cwip-preview')['rows']);
        $this->assertStringContainsString('switched off', $this->report('cwip-preview')['notes'][0]);
    }

    public function test_schedules_add_up_exactly_and_unknown_rate_stays_unknown(): void
    {
        $s = app(FinanceLoans::class);
        $annuity = $s->schedule(10000, 6, '2027-02-01', 12, 'monthly', 'annuity');
        $this->assertCount(12, $annuity);
        $this->assertSame(10000.0, round(array_sum(array_column($annuity, 'principal')), 2));
        $this->assertSame(50.0, $annuity[0]['interest']);                        // 10,000 x 6% / 12
        $this->assertSame(860.66, $annuity[0]['payment']);                       // 10,000 x r / (1 - (1 + r)^-12), r = 0.005
        $this->assertSame(array_fill(0, 11, 860.66), array_column(array_slice($annuity, 0, 11), 'payment'));
        $this->assertSame(0.0, end($annuity)['closing']);
        $this->assertSame(round(array_sum(array_column($annuity, 'payment')) - 10000, 2), round(array_sum(array_column($annuity, 'interest')), 2));
        foreach ($annuity as $row) {
            $this->assertSame(round($row['interest'] + $row['principal'], 2), $row['payment']);
        }

        $equal = $s->schedule(1000, 0, '2027-03-31', 3, 'quarterly', 'equal_principal');
        $this->assertSame([333.34, 333.33, 333.33], array_column($equal, 'principal'));
        $this->assertSame(['2027-03-31', '2027-06-30', '2027-09-30'], array_column($equal, 'due'));
        $this->assertSame([0.0, 0.0, 0.0], array_column($equal, 'interest'));

        $zeroAnnuity = $s->schedule(100, 0, '2027-02-01', 3, 'monthly', 'annuity');
        $this->assertSame([33.34, 33.33, 33.33], array_column($zeroAnnuity, 'payment'));

        $unknown = $s->schedule(1000, null, '2027-02-01', 4, 'monthly', 'annuity');
        $this->assertSame([null, null, null, null], array_column($unknown, 'payment'));
        $unknownEqual = $s->schedule(1000, null, '2027-02-01', 4, 'monthly', 'equal_principal');
        $this->assertSame([250.0, 250.0, 250.0, 250.0], array_column($unknownEqual, 'principal'));
        $this->assertSame([null, null, null, null], array_column($unknownEqual, 'interest'));
    }

    public function test_partial_repayments_flags_and_journal_preview(): void
    {
        $this->switchOn();
        $before = $this->counts();
        $drawdown = $this->journal('S9-DRAW-1', $this->acc['1010'], 10000);
        $this->post(route('double-entry.loans.store'), $this->loanData(['drawdown_journal_number' => 'NO-SUCH']))->assertSessionHasErrors('drawdown_journal_number');
        $this->post(route('double-entry.loans.store'), $this->loanData(['liability_account_id' => $this->acc['5810']]))->assertSessionHasErrors('liability_account_id');
        $this->post(route('double-entry.loans.store'), $this->loanData(['first_payment_date' => '2026-12-01']))->assertSessionHasErrors('first_payment_date');
        $this->post(route('double-entry.loans.store'), $this->loanData(['drawdown_journal_number' => 'S9-DRAW-1']))->assertRedirect();
        $loan = FinanceLoan::where('created_by', self::COMPANY)->where('reference', 'S9-LOAN')->firstOrFail();
        $this->assertSame('LN-2027-001', $loan->number);

        $repay = $this->journal('S9-REPAY-1', $this->acc['2300'], 860.66);
        $this->post(route('double-entry.loans.payments.store', $loan), ['payment_date' => '2027-02-01', 'amount' => '860.66', 'journal_number' => 'S9-REPAY-1'])->assertSessionHasNoErrors();
        $this->post(route('double-entry.loans.payments.store', $loan), ['payment_date' => '2027-03-01', 'amount' => '400', 'journal_number' => 'S9-REPAY-1'])->assertSessionHasErrors('journal_number');
        $this->post(route('double-entry.loans.payments.store', $loan), ['payment_date' => '2027-03-01', 'amount' => '400'])->assertSessionHasNoErrors();
        $this->post(route('double-entry.loans.payments.store', $loan), ['payment_date' => '2027-03-01', 'amount' => '0'])->assertSessionHasErrors('amount');

        $page = $this->get(route('double-entry.loans.show', ['loan' => $loan->id, 'as_of' => '2027-03-15']))->assertOk();
        $detail = $page->viewData('page')['props']['detail'];
        $this->assertSame(['paid', 'part_paid', 'not_due'], array_column(array_slice($detail['rows'], 0, 3), 'state'));
        $this->assertEquals(400, $detail['rows'][1]['paid']);
        $this->assertEquals(1260.66, $detail['totals']['paid']);
        $this->assertEquals(round(10000 - $detail['rows'][0]['principal'] - $detail['rows'][1]['principal'], 2), $detail['totals']['scheduled_balance']);
        $this->assertEquals(round(collect($detail['rows'])->slice(2)->sum('principal'), 2), $detail['totals']['current']);  // all of it falls within 12 months
        $this->assertEquals(0, $detail['totals']['non_current']);
        $this->assertSame($drawdown['id'], $detail['drawdown']['id']);
        $this->assertEquals([[$this->acc['1010'], 10000.0, 0.0], [$this->acc['2300'], 0.0, 10000.0]], array_map(fn ($l) => [$l['account_id'], $l['debit'], $l['credit']], $detail['drawdown_journal']));
        $first = $detail['rows'][0]['journal'];
        $this->assertEquals([[$this->acc['2300'], 810.66, 0.0], [$this->acc['5810'], 50.0, 0.0], [$this->acc['1010'], 0.0, 860.66]], array_map(fn ($l) => [$l['account_id'], $l['debit'], $l['credit']], $first));
        $this->assertSame(['debit', 'debit', 'credit'], array_column($first, 'side'));
        $this->assertSame(['debit', 'credit'], array_column($detail['drawdown_journal'], 'side'));
        $codes = array_column($detail['flags'], 0);
        $this->assertContains('behind', $codes);
        $this->assertNotContains('no_source', $codes);
        $this->assertNotContains('missing_account', $codes);

        // Remove the interest rate and an account, add an early and an over-payment: all flagged, nothing guessed.
        $this->put(route('double-entry.loans.update', $loan), $this->loanData(['annual_rate' => '', 'interest_account_id' => '', 'drawdown_journal_number' => 'S9-DRAW-1']))->assertSessionHasNoErrors();
        $this->post(route('double-entry.loans.payments.store', $loan), ['payment_date' => '2026-12-01', 'amount' => '20000'])->assertSessionHasNoErrors();
        $detail = app(FinanceLoans::class)->detail($loan->fresh(), '2027-03-15');
        $codes = array_column($detail['flags'], 0);
        foreach (['rate_missing', 'missing_account', 'early_payment'] as $code) {
            $this->assertContains($code, $codes);
        }
        $this->assertNull($detail['totals']['interest']);
        $this->assertNull($detail['totals']['scheduled_balance']);
        $this->assertNull($detail['rows'][0]['journal']);

        $payment = $loan->payments()->where('amount', 20000)->first();
        $this->delete(route('double-entry.loans.payments.destroy', $payment))->assertRedirect();
        $this->assertNull($loan->payments()->find($payment->id));
        $this->post(route('double-entry.loans.cancel', $loan), ['reason' => 'test'])->assertRedirect();
        $this->post(route('double-entry.loans.payments.store', $loan), ['payment_date' => '2027-03-01', 'amount' => '1'])->assertSessionHasErrors('loan');

        $after = $this->counts();
        $this->assertSame($before['journals'] + 2, $after['journals'], 'only the two test journals were added; the loan posted nothing');
        $this->assertSame($before['bank'], $after['bank']);
        $actions = DB::table('audit_logs')->where('company_id', self::COMPANY)->whereIn('document_type', ['finance_loan', 'finance_loan_payment'])->pluck('action')->all();
        foreach (['created', 'changed', 'cancelled', 'deleted'] as $action) {
            $this->assertContains($action, $actions);
        }
    }

    public function test_cwip_costs_flags_and_existing_assets_untouched(): void
    {
        $this->switchOn();
        $before = $this->counts();
        $this->post(route('double-entry.cwip.store'), ['name' => 'S9 Warehouse', 'cwip_account_id' => $this->acc['1500'], 'asset_account_id' => $this->acc['1600'], 'asset_category_id' => ''])->assertRedirect();
        $project = CwipProject::where('created_by', self::COMPANY)->where('name', 'S9 Warehouse')->firstOrFail();
        $this->post(route('double-entry.cwip.store'), ['name' => 'Bad', 'cwip_account_id' => $this->acc['2300']])->assertSessionHasErrors('cwip_account_id');

        $posted = $this->journal('S9-CWIP-1', $this->acc['1500'], 1234.57);
        $other = $this->journal('S9-CWIP-2', $this->acc['5810'], 100);
        $draft = $this->journal('S9-CWIP-3', $this->acc['1500'], 50, 'draft');
        $bill = DB::table('purchase_invoice_items as i')->join('purchase_invoices as d', 'd.id', '=', 'i.invoice_id')
            ->where('d.created_by', self::COMPANY)->whereIn('d.status', ['posted', 'paid'])->where('i.unit_price', '>', 0)->orderBy('i.id')->value('i.id');

        $store = fn ($type, $line) => $this->post(route('double-entry.cwip.costs.store', $project), ['source_type' => $type, 'source_line_id' => $line]);
        $store('journal_entry', $posted['line'])->assertSessionHasNoErrors();
        $store('journal_entry', $other['line'])->assertSessionHasNoErrors();
        $store('purchase_invoice', $bill)->assertSessionHasNoErrors();
        $store('journal_entry', $draft['line'])->assertSessionHasErrors('source_line_id');
        $store('journal_entry', $posted['line'])->assertSessionHasErrors('source_line_id');     // already linked
        $foreign = $this->journal('S9-CWIP-OTHER', DB::table('chart_of_accounts')->where('created_by', self::OTHER)->value('id'), 10, 'posted', self::OTHER);
        $store('journal_entry', $foreign['line'])->assertSessionHasErrors('source_line_id');    // another company's line

        $detail = app(CwipPreview::class)->detail($project->fresh());
        $billAmount = collect($detail['costs'])->firstWhere('type', 'Bill line')['amount'];
        $this->assertEquals(round(1234.57 + 100 + $billAmount, 2), $detail['total']);
        $otherRow = collect($detail['costs'])->first(fn ($c) => $c['number'] === 'S9-CWIP-2');
        $this->assertStringContainsString('reclassification', implode(' ', $otherRow['flags']));
        $this->assertContains('no_category', array_column($detail['flags'], 0));
        $this->assertEquals([[$this->acc['1600'], $detail['total'], 0.0], [$this->acc['1500'], 0.0, $detail['total']]], array_map(fn ($l) => [$l['account_id'], $l['debit'], $l['credit']], $detail['capitalisation']));

        // The journal is reversed after linking: the line stays listed but is no longer counted.
        DB::table('journal_entries')->where('id', $posted['id'])->update(['status' => 'reversed']);
        $detail = app(CwipPreview::class)->detail($project->fresh());
        $this->assertNull(collect($detail['costs'])->first(fn ($c) => $c['number'] === 'S9-CWIP-1')['amount']);
        $this->assertEquals(round(100 + $billAmount, 2), $detail['total']);
        $this->assertSame(1, $detail['excluded']);

        $this->put(route('double-entry.cwip.update', $project), ['name' => 'S9 Warehouse', 'cwip_account_id' => $this->acc['1500'], 'asset_account_id' => $this->acc['1600'], 'status' => 'ready'])->assertSessionHasNoErrors();
        $this->put(route('double-entry.cwip.update', $project), ['name' => 'S9 Warehouse', 'status' => 'capitalised'])->assertSessionHasErrors('status');
        $report = $this->report('cwip-preview');
        // Status "ready", but the counted lines include one posted outside the CWIP account: not ready to post.
        $this->assertFalse(app(CwipPreview::class)->detail($project->fresh())['capitalisation_ready']);
        $this->assertEquals(0.0, collect($report['summary'])->firstWhere('label', 'Of which ready to capitalise (status ready, preview complete)')['value']);
        $this->assertSame(1, collect($report['summary'])->firstWhere('label', 'Projects whose capitalisation preview is not ready to post')['value']);
        $cost = $project->costs()->first();
        $this->delete(route('double-entry.cwip.costs.destroy', $cost))->assertRedirect();

        $after = $this->counts();
        $this->assertSame([$before['assets'], $before['depreciations'], $before['asset_sum']], [$after['assets'], $after['depreciations'], $after['asset_sum']], 'no asset or depreciation is created or changed');
        $this->assertSame($before['journals'] + 4, $after['journals'], 'only the four test journals were added');
        $actions = DB::table('audit_logs')->where('company_id', self::COMPANY)->whereIn('document_type', ['cwip_project', 'cwip_cost'])->pluck('action')->all();
        foreach (['created', 'changed', 'deleted'] as $action) {
            $this->assertContains($action, $actions);
        }
    }

    public function test_capitalisation_preview_is_not_ready_to_post_while_costs_are_outside_the_cwip_account(): void
    {
        $this->switchOn();
        $data = ['name' => 'S9 Ready check', 'cwip_account_id' => $this->acc['1500'], 'asset_account_id' => $this->acc['1600']];
        $this->post(route('double-entry.cwip.store'), $data)->assertSessionHasNoErrors();
        $project = CwipProject::where('created_by', self::COMPANY)->where('name', 'S9 Ready check')->firstOrFail();

        // No cost yet: the preview is two 0.00 lines (Dr asset, Cr CWIP) and is not ready to post.
        $detail = app(CwipPreview::class)->detail($project->fresh());
        $this->assertFalse($detail['capitalisation_ready']);
        $this->assertContains('There is no counted cost to capitalise.', $detail['capitalisation_blockers']);
        $this->assertEquals([[$this->acc['1600'], 0.0, 0.0], [$this->acc['1500'], 0.0, 0.0]], array_map(fn ($l) => [$l['account_id'], $l['debit'], $l['credit']], $detail['capitalisation']));
        // The side is explicit, so a 0.00 line is still shown as Dr asset / Cr CWIP (not guessed from the amount).
        $this->assertSame(['debit', 'credit'], array_column($detail['capitalisation'], 'side'));

        // Only a line posted to the CWIP account: complete, and counted as ready once the status is ready.
        $inside = $this->journal('S9-READY-1', $this->acc['1500'], 250.10);
        $this->post(route('double-entry.cwip.costs.store', $project), ['source_type' => 'journal_entry', 'source_line_id' => $inside['line']])->assertSessionHasNoErrors();
        $this->put(route('double-entry.cwip.update', $project), $data + ['status' => 'ready'])->assertSessionHasNoErrors();
        $detail = app(CwipPreview::class)->detail($project->fresh());
        $this->assertTrue($detail['capitalisation_ready']);
        $this->assertSame([], $detail['capitalisation_blockers']);
        $summary = collect($this->report('cwip-preview')['summary']);
        $this->assertEquals(250.10, $summary->firstWhere('label', 'Of which ready to capitalise (status ready, preview complete)')['value']);
        $this->assertSame(0, $summary->firstWhere('label', 'Projects whose capitalisation preview is not ready to post')['value']);

        // A counted line posted outside the CWIP account makes it not ready again; the total still counts it.
        $outside = $this->journal('S9-READY-2', $this->acc['5810'], 49.90);
        $this->post(route('double-entry.cwip.costs.store', $project), ['source_type' => 'journal_entry', 'source_line_id' => $outside['line']])->assertSessionHasNoErrors();
        $detail = app(CwipPreview::class)->detail($project->fresh());
        $this->assertEquals(300.00, $detail['total']);
        $this->assertFalse($detail['capitalisation_ready']);
        $this->assertContains('1 counted cost line(s) are posted outside the CWIP account and need a reclassification first.', $detail['capitalisation_blockers']);
        $report = $this->report('cwip-preview');
        $summary = collect($report['summary']);
        $this->assertEquals(0.0, $summary->firstWhere('label', 'Of which ready to capitalise (status ready, preview complete)')['value']);
        $this->assertSame(1, $summary->firstWhere('label', 'Projects whose capitalisation preview is not ready to post')['value']);
        $row = collect($report['rows'])->first(fn ($r) => str_contains((string) ($r['project'] ?? ''), 'S9 Ready check'));
        $this->assertStringContainsString('capitalisation preview not ready to post', $row['status']);
        $this->assertStringContainsString('need a reclassification first', $row['flags']);

        // The amount of a linked line changes: also not ready, with its own reason.
        DB::table('journal_entry_items')->where('id', $inside['line'])->update(['debit_amount' => 260.10]);
        $this->assertContains('1 cost line(s) changed after they were linked.', app(CwipPreview::class)->detail($project->fresh())['capitalisation_blockers']);
    }

    public function test_screen_print_and_excel_agree(): void
    {
        $this->switchOn();
        $this->journal('S9-DRAW-2', $this->acc['1010'], 1000);
        $this->post(route('double-entry.loans.store'), $this->loanData(['principal' => '1000', 'annual_rate' => '5', 'instalments' => '3', 'method' => 'equal_principal', 'drawdown_journal_number' => 'S9-DRAW-2']))->assertRedirect();
        $this->post(route('double-entry.cwip.store'), ['name' => 'S9 Parity', 'cwip_account_id' => $this->acc['1500'], 'asset_account_id' => $this->acc['1600']])->assertRedirect();
        $project = CwipProject::where('created_by', self::COMPANY)->where('name', 'S9 Parity')->firstOrFail();
        $line = $this->journal('S9-CWIP-P', $this->acc['1500'], 77.77);
        $this->post(route('double-entry.cwip.costs.store', $project), ['source_type' => 'journal_entry', 'source_line_id' => $line['line']])->assertSessionHasNoErrors();

        foreach (['loan-schedule-preview' => ['as_of_date' => '2027-02-15'], 'cwip-preview' => []] as $key => $query) {
            $data = $this->report($key, $query);
            $this->assertNotEmpty($data['rows']);
            $this->get(route('double-entry.reports.finance.print', ['report' => $key] + $query))->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->where('report.summary', fn ($s) => collect($s)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all())
                    ->where('report.rows', fn ($rows) => collect($rows)->map(fn ($r) => [$r['principal'] ?? $r['amount'] ?? null, $r['state'] ?? $r['status'] ?? null])->all() == collect($data['rows'])->map(fn ($r) => [$r['principal'] ?? $r['amount'] ?? null, $r['state'] ?? $r['status'] ?? null])->all()));
            $response = $this->get(route('double-entry.reports.finance.excel', ['report' => $key] + $query))->assertOk();
            $sheet = json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false));
            if ($key === 'loan-schedule-preview') {
                $this->assertSame([333.34, 333.33, 333.33], array_values(array_filter(array_column($data['rows'], 'principal'), fn ($v) => $v !== null)));
                $this->assertSame(4.17, $data['rows'][1]['interest']);        // 1,000 x 5% / 12
                $this->assertStringContainsString('333.34', $sheet);
                $this->assertStringContainsString('4.17', $sheet);
                $this->assertStringContainsString('Instalment 1', $sheet);
            } else {
                $this->assertStringContainsString('77.77', $sheet);
                $this->assertStringContainsString('S9-CWIP-P', $sheet);
            }
        }
    }

    public function test_company_isolation_and_permissions(): void
    {
        $this->switchOn();
        $this->switchOn(self::OTHER);
        $theirs = FinanceLoan::create($this->loanData(['liability_account_id' => null, 'interest_account_id' => null, 'bank_account_id' => null]) + ['number' => 'LN-2027-900', 'status' => 'active', 'created_by' => self::OTHER, 'creator_id' => self::OTHER]);
        $payment = $theirs->payments()->create(['payment_date' => '2027-02-01', 'amount' => 5, 'created_by' => self::OTHER, 'creator_id' => self::OTHER]);
        $project = CwipProject::create(['number' => 'CW-2026-900', 'name' => 'Theirs', 'status' => 'under_construction', 'created_by' => self::OTHER, 'creator_id' => self::OTHER]);
        $this->get(route('double-entry.loans.show', $theirs))->assertNotFound();
        $this->put(route('double-entry.loans.update', $theirs), $this->loanData())->assertNotFound();
        $this->delete(route('double-entry.loans.payments.destroy', $payment))->assertNotFound();
        $this->get(route('double-entry.cwip.show', $project))->assertNotFound();
        $this->post(route('double-entry.cwip.cancel', $project), ['reason' => 'x'])->assertNotFound();
        $this->assertStringNotContainsString('LN-2027-900', json_encode($this->report('loan-schedule-preview')));
        $this->assertStringNotContainsString('CW-2026-900', json_encode($this->report('cwip-preview')));
        $this->assertSame('active', $theirs->fresh()->status);

        $this->login($this->staff([]));
        $this->get(route('double-entry.loans.index'))->assertForbidden();
        $this->get(route('double-entry.cwip.index'))->assertForbidden();
        $this->put(route('double-entry.loans.switch'), ['enabled' => false])->assertForbidden();
        $this->login($this->staff(['manage-loan-register']));
        $this->get(route('double-entry.loans.index'))->assertOk();
        $this->get(route('double-entry.cwip.index'))->assertForbidden();

        $this->login(User::findOrFail(self::COMPANY));
        $this->put(route('double-entry.loans.switch'), ['enabled' => false])->assertRedirect();
        $this->put(route('double-entry.cwip.switch'), ['enabled' => false])->assertRedirect();
        $this->assertSame(2, DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'setting')
            ->whereIn('document_number', ['Loan register', 'Capital work in progress'])->count());
    }
}
