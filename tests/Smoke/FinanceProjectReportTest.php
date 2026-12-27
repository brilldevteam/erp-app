<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\FinanceProject;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Services\JournalReversal;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;

/** Shakir #51 (C1b stage 10): Project Profitability report. See section 14 of docs/plans/finance-phase-2-planning-plan.md. */
class FinanceProjectReportTest extends TestCase
{
    use AuditAssertions;
    use ClosedMonthReports;
    use DatabaseTransactions;

    private const COMPANY = 4;

    private const GROUPS = ['revenue', 'cost_of_sales', 'other_income', 'operating_expenses', 'finance_costs', 'tax'];

    private string $from;

    private string $to;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
        $this->checkFailure = false;
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        DB::table('settings')->where('created_by', self::COMPANY)->where('key', 'journal_approval_enabled')->delete();
        $this->from = now()->startOfYear()->toDateString();
        $this->to = now()->endOfYear()->toDateString();
    }

    private function project(string $code, int $company = self::COMPANY, string $status = 'active'): FinanceProject
    {
        return FinanceProject::forceCreate(['code' => $code, 'name' => $code, 'status' => $status, 'creator_id' => $company, 'created_by' => $company]);
    }

    private function account(string $code): int
    {
        return (int) ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', $code)->value('id');
    }

    private function report(array $params = []): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'project-profitability', 'from_date' => $this->from, 'to_date' => $this->to] + $params))
            ->assertOk()->json();
    }

    /** Post a manual journal: Dr $debit / Cr $credit, project on the lines given. */
    private function journal(float $amount, string $debit, string $credit, ?int $debitProject = null, ?int $creditProject = null, ?string $date = null): JournalEntry
    {
        $this->post(route('double-entry.manual-journal-entries.store'), ['journal_date' => $date ?? now()->toDateString(), 'description' => 'C1b project test', 'reference_type' => null, 'items' => [
            ['account_id' => $this->account($debit), 'description' => 'Debit line', 'debit_amount' => $amount, 'credit_amount' => 0, 'project_id' => $debitProject],
            ['account_id' => $this->account($credit), 'description' => 'Credit line', 'debit_amount' => 0, 'credit_amount' => $amount, 'project_id' => $creditProject],
        ]])->assertSessionHasNoErrors();
        $journal = JournalEntry::where('created_by', self::COMPANY)->where('entry_type', 'manual')->latest('id')->firstOrFail();
        $this->post(route('double-entry.manual-journal-entries.post', $journal->id))->assertSessionHas('success');

        return $journal->fresh();
    }

    private function row(array $data, string $label): ?array
    {
        return collect($data['rows'])->firstWhere('project', $label);
    }

    /** Group totals straight from the ledger, signed like the report (income positive, costs positive). */
    private function ledgerGroups(?int $centre = null): array
    {
        $ledger = app(LedgerHelper::class);
        $out = array_fill_keys(self::GROUPS, 0.0);
        $lines = DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', self::COMPANY)->where('j.status', 'posted')->whereBetween('j.journal_date', [$this->from, $this->to])
            ->when($centre, fn ($q) => $q->where('i.cost_centre_id', $centre))
            ->groupBy('i.account_id')->selectRaw('i.account_id, SUM(i.credit_amount - i.debit_amount) as net')->pluck('net', 'account_id');
        foreach ($ledger->accounts() as $id => $account) {
            $group = $ledger->incomeGroup($account);
            if ($group !== null) {
                $out[$group] += (float) ($lines[$id] ?? 0) * (in_array($group, ['revenue', 'other_income'], true) ? 1 : -1);
            }
        }

        return array_map(fn ($v) => round($v, 2), $out);
    }

    public function test_the_total_row_equals_the_ledger_and_the_income_statement_for_every_group(): void
    {
        $a = $this->project('PRJ-RPT-A');
        $this->journal(40, '5200', '1000', $a->id);
        $total = collect($this->report()['rows'])->firstWhere('_style', 'total');
        $expected = $this->ledgerGroups();
        foreach (self::GROUPS as $group) {
            $this->assertEqualsWithDelta($expected[$group], $total[$group], 0.01, $group);
        }
        $statement = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'income-statement-comparative', 'from_date' => $this->from, 'to_date' => $this->to]))->json();
        $this->assertEqualsWithDelta(collect($statement['rows'])->firstWhere('_style', 'total')['current'], $total['net_profit'], 0.01);
    }

    public function test_projects_and_not_assigned_rows_add_up_and_margin_is_empty_without_revenue(): void
    {
        $a = $this->project('PRJ-RPT-B');
        $this->journal(40, '5200', '1000', $a->id);
        $this->journal(100, '1000', '4100', null, $a->id);
        $data = $this->report();
        $row = $this->row($data, 'PRJ-RPT-B - PRJ-RPT-B');
        $this->assertSame([100.0, 40.0, 100.0, 100.0, 60.0], [(float) $row['revenue'], (float) $row['operating_expenses'], (float) $row['gross_profit'], (float) $row['gross_margin'], (float) $row['net_profit']]);
        $this->assertNotNull($this->row($data, __('Not assigned')));
        $rows = collect($data['rows'])->where('_style', null);
        $total = collect($data['rows'])->firstWhere('_style', 'total');
        foreach ([...self::GROUPS, 'net_profit'] as $key) {
            $this->assertEqualsWithDelta($total[$key], $rows->sum($key), 0.02, $key);
        }

        $c = $this->project('PRJ-RPT-COST');
        $this->journal(10, '5200', '1000', $c->id);
        $this->assertNull($this->row($this->report(['project' => (string) $c->id]), 'PRJ-RPT-COST - PRJ-RPT-COST')['gross_margin']);
    }

    public function test_the_project_filter_and_drill_down_show_only_that_project(): void
    {
        $a = $this->project('PRJ-RPT-F');
        $this->journal(40, '5200', '1000', $a->id);
        $this->journal(7, '5200', '1000', $a->id);
        $data = $this->report(['project' => (string) $a->id]);
        $this->assertCount(2, $data['rows'], 'one project row and the total');
        $row = $data['rows'][0];
        $this->assertSame(47.0, (float) $row['operating_expenses']);
        $drill = $this->getJson(route('double-entry.reports.drill', $row['_drill']['operating_expenses']))->assertOk()->json();
        $this->assertEqualsWithDelta(47, $drill['total'], 0.001);
        $this->assertSame(2, $drill['count']);

        $none = $this->report(['project' => 'none']);
        $this->assertNull($this->row($none, 'PRJ-RPT-F - PRJ-RPT-F'));
    }

    public function test_another_company_s_project_is_refused_in_the_report_and_the_drill_down(): void
    {
        $foreign = $this->project('PRJ-RPT-664', 664);
        $this->getJson(route('double-entry.reports.finance.show', ['report' => 'project-profitability', 'from_date' => $this->from, 'to_date' => $this->to, 'project' => (string) $foreign->id]))
            ->assertStatus(422);
        $this->getJson(route('double-entry.reports.drill', ['kind' => 'ledger', 'accounts' => (string) $this->account('5200'), 'from' => $this->from, 'to' => $this->to, 'project' => (string) $foreign->id]))
            ->assertStatus(422);
        $this->getJson(route('double-entry.reports.finance.show', ['report' => 'project-profitability', 'from_date' => $this->from, 'to_date' => $this->to, 'project' => 'abc']))
            ->assertStatus(422);
    }

    public function test_a_reversal_in_a_later_month_nets_to_zero_only_when_both_are_in_the_period(): void
    {
        $a = $this->project('PRJ-RPT-REV');
        $label = 'PRJ-RPT-REV - PRJ-RPT-REV';
        $journal = $this->journal(30, '5200', '1000', $a->id, null, now()->startOfYear()->addDays(10)->toDateString());
        // Closed month: the reversal is posted on a later date and keeps the project.
        $this->closeThrough(self::COMPANY, now()->startOfYear()->endOfMonth()->toDateString());
        app(JournalReversal::class)->reverse($journal, ['reference_type' => 'manual_reversal', 'reference_id' => $journal->id, 'description' => 'Reversal'], true, now()->toDateString());

        $this->assertSame(0.0, (float) ($this->row($this->report(['project' => (string) $a->id]), $label)['operating_expenses'] ?? 0), 'whole year: nets to zero');
        $this->to = now()->startOfYear()->addDays(20)->toDateString();
        $this->assertSame(30.0, (float) $this->row($this->report(['project' => (string) $a->id]), $label)['operating_expenses'], 'reversal outside the period');
    }

    public function test_closed_projects_stay_in_the_report_labelled(): void
    {
        $a = $this->project('PRJ-RPT-CL');
        $this->journal(12, '5200', '1000', $a->id);
        $a->forceFill(['status' => 'closed'])->save();
        $this->assertNotNull($this->row($this->report(), 'PRJ-RPT-CL - PRJ-RPT-CL ('.__('Closed').')'));
        $options = $this->getJson(route('double-entry.reports.finance.catalogue'))->json('projects');
        $this->assertContains('PRJ-RPT-CL - PRJ-RPT-CL ('.__('Closed').')', array_column($options, 'label'));
        $this->assertNotContains('PRJ-RPT-664', array_column($options, 'label'));
    }

    public function test_the_cost_centre_filter_matches_the_ledger_for_that_centre(): void
    {
        $centre = \Workdo\Account\Models\CostCentre::forceCreate(['code' => 'CC-RPT', 'name' => 'CC-RPT', 'is_active' => true, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY])->id;
        $a = $this->project('PRJ-RPT-CC');
        $this->post(route('double-entry.manual-journal-entries.store'), ['journal_date' => now()->toDateString(), 'description' => 'C1b centre test', 'reference_type' => null, 'items' => [
            ['account_id' => $this->account('5200'), 'description' => 'Debit line', 'debit_amount' => 25, 'credit_amount' => 0, 'project_id' => $a->id, 'cost_centre_id' => $centre],
            ['account_id' => $this->account('1000'), 'description' => 'Credit line', 'debit_amount' => 0, 'credit_amount' => 25],
        ]])->assertSessionHasNoErrors();
        $this->post(route('double-entry.manual-journal-entries.post', JournalEntry::where('created_by', self::COMPANY)->where('entry_type', 'manual')->latest('id')->value('id')))->assertSessionHas('success');
        $this->assertSame(25.0, (float) $this->row($this->report(['cost_centre' => (string) $centre]), 'PRJ-RPT-CC - PRJ-RPT-CC')['operating_expenses']);
        $total = collect($this->report(['cost_centre' => (string) $centre])['rows'])->firstWhere('_style', 'total');
        $expected = $this->ledgerGroups((int) $centre);
        foreach (self::GROUPS as $group) {
            $this->assertEqualsWithDelta($expected[$group], $total[$group], 0.01, $group);
        }
    }

    public function test_grni_matched_tagged_bill_lines_are_counted_once(): void
    {
        $data = $this->report();
        $count = collect($data['summary'])->firstWhere('label', __('Bill lines with a project matched to goods receipts'));
        $expected = DB::table('goods_receipt_bill_matches as m')->join('purchase_invoice_items as i', 'i.id', '=', 'm.purchase_invoice_item_id')
            ->join('purchase_invoices as b', 'b.id', '=', 'm.purchase_invoice_id')->where('b.created_by', self::COMPANY)->where('m.status', 'active')
            ->whereNotNull('i.project_id')->whereNotIn('b.status', ['draft', 'cancelled'])->whereBetween('b.invoice_date', [$this->from, $this->to])
            ->distinct()->count('i.id');
        $this->assertSame($expected, (int) $count['value']);
        $this->assertNotEmpty($data['notes']);
    }

    public function test_print_and_excel_show_the_same_rows_and_a_staff_user_needs_the_report_right(): void
    {
        $a = $this->project('PRJ-RPT-X');
        $this->journal(40, '5200', '1000', $a->id);
        $params = ['report' => 'project-profitability', 'from_date' => $this->from, 'to_date' => $this->to, 'project' => (string) $a->id];
        $json = $this->getJson(route('double-entry.reports.finance.show', $params))->json();
        $this->get(route('double-entry.reports.finance.print', $params))->assertOk()
            ->assertInertia(fn ($page) => $page->component('DoubleEntry/Reports/Print/FinanceReport', false)->where('report.rows.0.operating_expenses', 40));
        $file = $this->get(route('double-entry.reports.finance.excel', $params))->assertOk()->baseResponse->getFile()->getPathname();
        $sheet = json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet()->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('PRJ-RPT-X - PRJ-RPT-X', $sheet);
        $this->assertSame('PRJ-RPT-X - PRJ-RPT-X', $json['rows'][0]['project']);

        $id = DB::table('users')->insertGetId([
            'name' => 'C1b staff '.uniqid(), 'email' => 'c1b-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $staff = User::findOrFail($id);
        $this->actingAs($staff)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($staff->security_version ?? 1))]);
        $this->getJson(route('double-entry.reports.finance.show', $params))->assertForbidden();
    }

    /** C1b stage 11 (#63): the project filter applies to every period column and its drill-down. */
    public function test_the_income_statement_project_filter_applies_to_every_period_and_drill_down(): void
    {
        $a = $this->project('PRJ-IS-A');
        $this->journal(40, '5200', '1000', $a->id);
        $this->journal(15, '5200', '1000');
        $this->journal(9, '5200', '1000', $a->id, null, now()->subYear()->toDateString());
        $params = ['report' => 'income-statement-comparative', 'from_date' => $this->from, 'to_date' => $this->to, 'project' => (string) $a->id];
        $data = $this->getJson(route('double-entry.reports.finance.show', $params))->assertOk()->json();
        $net = collect($data['rows'])->firstWhere('_style', 'total');
        $this->assertEqualsWithDelta(-40, $net['current'], 0.001);
        $this->assertEqualsWithDelta(-9, $net['prior_year'], 0.001);
        $drill = $this->getJson(route('double-entry.reports.drill', $net['_drill']['current']))->assertOk()->json();
        $this->assertSame(1, $drill['count']);
        $this->assertEqualsWithDelta(-40, $drill['total'], 0.001);
        $prior = $this->getJson(route('double-entry.reports.drill', $net['_drill']['prior_year']))->assertOk()->json();
        $this->assertEqualsWithDelta(-9, $prior['total'], 0.001);
        $this->assertNotEmpty(array_filter($data['notes'] ?? [], fn ($note) => str_contains($note, 'PRJ-IS-A') || str_contains(strtolower($note), 'project')));

        $file = $this->get(route('double-entry.reports.finance.excel', $params))->assertOk()->baseResponse->getFile()->getPathname();
        $sheet = json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet()->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('-40', $sheet);
        $this->get(route('double-entry.reports.finance.print', $params))->assertOk()
            ->assertInertia(fn ($page) => $page->component('DoubleEntry/Reports/Print/FinanceReport', false)->where('report.rows', fn ($rows) => abs(collect($rows)->firstWhere('_style', 'total')['current'] + 40) < 0.001));
    }

    public function test_a_budget_column_cannot_be_combined_with_a_project_filter(): void
    {
        $a = $this->project('PRJ-IS-B');
        $budget = \Workdo\DoubleEntry\Models\GlBudget::create(['created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'name' => 'C1b budget', 'kind' => 'budget',
            'fiscal_year_start' => $this->from, 'status' => 'approved', 'approved_at' => now()]);
        $this->getJson(route('double-entry.reports.finance.show', ['report' => 'income-statement-comparative', 'from_date' => $this->from, 'to_date' => $this->to, 'project' => (string) $a->id, 'budget' => $budget->id]))
            ->assertStatus(422)->assertJsonValidationErrors('project');
        $this->getJson(route('double-entry.reports.finance.show', ['report' => 'income-statement-comparative', 'from_date' => $this->from, 'to_date' => $this->to, 'budget' => $budget->id]))->assertOk();
        $catalogue = collect($this->getJson(route('double-entry.reports.finance.catalogue'))->json('reports'));
        $this->assertFalse($catalogue->firstWhere('key', 'budget-vs-actual')['projects'], 'Budget vs Actual offers no project filter');
        $this->assertTrue($catalogue->firstWhere('key', 'income-statement-comparative')['projects']);
    }

    public function test_cost_centre_reports_apply_the_project_filter(): void
    {
        $a = $this->project('PRJ-CC-A');
        $this->journal(40, '5200', '1000', $a->id);
        $this->journal(15, '5200', '1000');
        $base = ['from_date' => $this->from, 'to_date' => $this->to, 'project' => (string) $a->id];
        $pl = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'profit-loss-by-cost-centre', 'cost_centre' => 'all'] + $base))->assertOk()->json();
        $this->assertEqualsWithDelta(-40, collect($pl['rows'])->firstWhere('_style', 'total')['total'], 0.001);
        $mv = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'cost-centre-movements', 'cost_centre' => 'none'] + $base))->assertOk()->json();
        $total = collect($mv['rows'])->firstWhere('_style', 'total');
        $this->assertEqualsWithDelta(40, $total['debit'], 0.001);
        $this->assertEqualsWithDelta(0, $total['credit'], 0.001);
        $line = collect($mv['rows'])->first(fn ($row) => isset($row['_drill']['net']));
        $drill = $this->getJson(route('double-entry.reports.drill', $line['_drill']['net']))->assertOk()->json();
        $this->assertSame(1, $drill['count']);
    }

    /** C1b stage 11 (#63): an account range on the classic Trial Balance is labelled partial and has no balance check. */
    public function test_a_trial_balance_account_range_is_partial_and_not_checked_for_balance(): void
    {
        $this->journal(40, '5200', '1000');
        $params = ['from_date' => $this->from, 'to_date' => $this->to];
        $full = $this->get(route('double-entry.trial-balance.index', $params))->assertOk()->viewData('page')['props']['trialBalance'];
        $this->assertIsBool($full['is_balanced']);
        $this->assertNull($full['account_range']);

        $ranged = $this->get(route('double-entry.trial-balance.index', $params + ['account_from' => '4000', 'account_to' => '5999']))->assertOk()->viewData('page')['props']['trialBalance'];
        $this->assertNull($ranged['is_balanced']);
        $this->assertSame(['from' => '4000', 'to' => '5999'], $ranged['account_range']);
        $codes = array_column($ranged['accounts'], 'account_code');
        $this->assertContains('5200', $codes);
        $this->assertNotContains('1000', $codes);
        foreach ($codes as $code) {
            $this->assertTrue(strcmp($code, '4000') >= 0 && strcmp($code, '5999') <= 0, $code);
        }
        $row = fn (array $tb) => collect($tb['accounts'])->firstWhere('account_code', '5200');
        $this->assertSame($row($full), $row($ranged), 'an account in range shows the same figures as in the full report');

        $file = $this->get(route('double-entry.trial-balance.excel', $params + ['account_from' => '4000', 'account_to' => '5999']))->assertOk()->baseResponse->getFile()->getPathname();
        $sheet = json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet()->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Partial: accounts 4000 to 5999', $sheet);
        $this->assertStringNotContainsString('Balanced', $sheet);
        $this->get(route('double-entry.trial-balance.print', $params + ['account_from' => '4000']))->assertOk()
            ->assertInertia(fn ($page) => $page->where('trialBalance.account_range', ['from' => '4000', 'to' => null])->where('trialBalance.is_balanced', null));

        $this->getJson(route('double-entry.trial-balance.excel', $params + ['account_from' => '5999', 'account_to' => '4000']))->assertStatus(422)->assertJsonValidationErrors('account_to');
        $this->getJson(route('double-entry.trial-balance.excel', $params + ['account_from' => "1' or 1=1"]))->assertStatus(422)->assertJsonValidationErrors('account_from');
    }

    /** C1b stage 11 (#63): the currency filter selects documents; company-currency totals cover only those documents. */
    public function test_the_currency_filter_selects_documents_and_keeps_company_currency_totals(): void
    {
        $bank = (int) DB::table('bank_accounts')->where('created_by', self::COMPANY)->value('id');
        $vendor = (int) DB::table('vendors')->where('created_by', self::COMPANY)->value('user_id');
        $this->assertGreaterThan(0, $bank * $vendor, 'company 4 needs a bank account and a vendor');
        foreach ([['C1B-USD-1', 100, 'USD', 3.64], ['C1B-NUL-1', 50, null, 1], ['C1B-QAR-1', 20, 'QAR', 1]] as [$number, $amount, $code, $rate]) {
            DB::table('vendor_payments')->insert(['payment_number' => $number, 'payment_date' => now()->toDateString(), 'vendor_id' => $vendor, 'bank_account_id' => $bank,
                'payment_amount' => $amount, 'currency_code' => $code, 'exchange_rate' => $rate, 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        }
        $run = fn (string $currency = '') => $this->getJson(route('double-entry.reports.finance.show', ['report' => 'payments-made', 'from_date' => $this->from, 'to_date' => $this->to] + ($currency === '' ? [] : ['currency' => $currency])))->assertOk()->json();
        $lines = fn (array $data) => collect($data['rows'])->where('_style', null);
        $all = $run();
        $usd = $run('usd');
        $qar = $run('QAR');

        $this->assertSame(['C1B-USD-1'], $lines($usd)->pluck('number')->values()->all());
        $this->assertEqualsWithDelta(364, collect($usd['rows'])->firstWhere('_style', 'total')['amount_base'], 0.001);
        $this->assertEqualsWithDelta(100, collect($usd['rows'])->firstWhere('_style', 'total')['amount'], 0.001);
        $this->assertContains('C1B-NUL-1', $lines($qar)->pluck('number')->all(), 'no currency code means company currency');
        $this->assertContains('C1B-QAR-1', $lines($qar)->pluck('number')->all());
        $this->assertNotContains('C1B-USD-1', $lines($qar)->pluck('number')->all());
        $this->assertSame($lines($all)->count(), $lines($usd)->count() + $lines($qar)->count());
        $this->assertEqualsWithDelta(collect($all['rows'])->firstWhere('_style', 'total')['amount_base'],
            collect($usd['rows'])->firstWhere('_style', 'total')['amount_base'] + collect($qar['rows'])->firstWhere('_style', 'total')['amount_base'], 0.01);
        $this->assertStringContainsString('USD', $usd['notes'][0]);
        $this->assertSame([], array_filter($all['notes'], fn ($note) => str_starts_with($note, 'Currency:')));

        $this->assertSame([], $lines($this->getJson(route('double-entry.reports.finance.show', ['report' => 'sales-register', 'from_date' => $this->from, 'to_date' => $this->to, 'currency' => 'EUR']))->assertOk()->json())->all());
        $this->getJson(route('double-entry.reports.finance.show', ['report' => 'credit-notes-register', 'from_date' => $this->from, 'to_date' => $this->to, 'currency' => 'QAR']))->assertOk();
        $this->getJson(route('double-entry.reports.finance.show', ['report' => 'payments-made', 'from_date' => $this->from, 'to_date' => $this->to, 'currency' => "US' OR 1"]))
            ->assertStatus(422)->assertJsonValidationErrors('currency');

        $params = ['report' => 'payments-made', 'from_date' => $this->from, 'to_date' => $this->to, 'currency' => 'USD'];
        $file = $this->get(route('double-entry.reports.finance.excel', $params))->assertOk()->baseResponse->getFile()->getPathname();
        $sheet = json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet()->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('C1B-USD-1', $sheet);
        $this->assertStringNotContainsString('C1B-QAR-1', $sheet);
        $this->get(route('double-entry.reports.finance.print', $params))->assertOk()
            ->assertInertia(fn ($page) => $page->where('report.rows.0.number', 'C1B-USD-1'));
        $this->assertContains('QAR', $this->getJson(route('double-entry.reports.finance.catalogue'))->json('currencies'));
    }
}
