<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\DoubleEntry\Models\GlBudget;
use Workdo\DoubleEntry\Models\GlBudgetLine;

/**
 * Finance phase 2, Planning B1c (Shakir #64): optional budget column on the comparative income statement.
 * Rules: docs/plans/finance-phase-2-planning-plan.md section 9. Uses 2031 so no real journals fall in the period.
 */
class GlBudgetStatementTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER_COMPANY = 4;
    private const PERIOD = ['from_date' => '2031-01-01', 'to_date' => '2031-01-31'];

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function account(string $code, int $company = self::COMPANY): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', $code)->value('id');
    }

    private function journal(string $date, array $lines, ?int $centre = null): void
    {
        $total = array_sum(array_map(fn ($line) => $line[2] === 'debit' ? $line[1] : 0, $lines));
        $id = DB::table('journal_entries')->insertGetId([
            'journal_number' => 'B1C-'.uniqid(), 'journal_date' => $date, 'entry_type' => 'manual', 'reference_type' => 'manual', 'description' => 'B1c test',
            'total_debit' => $total, 'total_credit' => $total, 'status' => 'posted',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($lines as [$code, $amount, $side]) {
            DB::table('journal_entry_items')->insert([
                'journal_entry_id' => $id, 'account_id' => $this->account($code), 'description' => 'B1c',
                'debit_amount' => $side === 'debit' ? $amount : 0, 'credit_amount' => $side === 'credit' ? $amount : 0,
                'cost_centre_id' => in_array(substr($code, 0, 1), ['4', '5'], true) ? $centre : null,
                'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function budget(string $kind = 'budget', string $status = 'approved', int $company = self::COMPANY): GlBudget
    {
        $budget = GlBudget::create(['created_by' => $company, 'creator_id' => $company, 'name' => "B1c {$kind}", 'kind' => $kind,
            'fiscal_year_start' => '2031-01-01', 'status' => $status, 'approved_at' => $status === 'approved' ? now() : null]);
        if ($company === self::COMPANY) {
            $centre = DB::table('cost_centres')->where('created_by', self::COMPANY)->value('id');
            // 4010 split over no centre and a centre: the statement shows all cost centres together.
            foreach ([['4010', '2031-01', 600, null], ['4010', '2031-01', 400, $centre], ['5104', '2031-01', 300, null],
                ['5300', '2031-01', 150, null], ['4010', '2031-02', 9999, null]] as [$code, $month, $amount, $cc]) {
                GlBudgetLine::create(['gl_budget_id' => $budget->id, 'account_id' => $this->account($code), 'month' => $month, 'cost_centre_id' => $cc, 'amount' => $amount]);
            }
        }

        return $budget;
    }

    private function statement(array $params = []): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'income-statement-comparative'] + self::PERIOD + $params))->assertOk()->json();
    }

    private function row(array $report, string $prefix): array
    {
        foreach ($report['rows'] as $row) {
            if (str_starts_with((string) ($row['account'] ?? ''), $prefix)) {
                return $row;
            }
        }
        $this->fail("No row starting with {$prefix}");
    }

    public function test_budget_column_matches_budget_vs_actual(): void
    {
        $this->journal('2031-01-10', [['1200', 1250, 'debit'], ['4010', 1250, 'credit']]);
        $this->journal('2031-01-12', [['5104', 280, 'debit'], ['1200', 280, 'credit']]);
        $budget = $this->budget();

        // Not chosen: the report is unchanged.
        $plain = $this->statement();
        $this->assertNotContains('budget', array_column($plain['columns'], 'key'));
        $this->assertArrayNotHasKey('budget', $this->row($plain, '4010 - '));

        $report = $this->statement(['budget' => $budget->id]);
        $keys = array_column($report['columns'], 'key');
        $this->assertSame(['account', 'current', 'budget', 'budget_variance'], array_slice($keys, 0, 4));
        $revenue = $this->row($report, '4010 - ');
        $this->assertSame(1000.0, (float) $revenue['budget']);                       // 600 + 400, all cost centres, January only
        $this->assertSame(250.0, (float) $revenue['budget_variance']);
        $cost = $this->row($report, '5104 - ');
        $this->assertSame(300.0, (float) $cost['budget']);
        $this->assertSame(-20.0, (float) $cost['budget_variance']);
        $budgetOnly = $this->row($report, '5300 - ');                                // budget, no actual
        $this->assertSame(150.0, (float) $budgetOnly['budget']);
        $this->assertSame(0.0, (float) $budgetOnly['current']);

        $net = $this->row($report, 'Net Profit');
        $this->assertSame(550.0, (float) $net['budget']);                            // 1000 - 300 - 150
        $summary = collect($report['summary'])->firstWhere('label', 'Budgeted Net Profit');
        $this->assertSame(550.0, (float) $summary['value']);

        // Same figure as Budget vs Actual for the same budget, period and all cost centres.
        $bva = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'budget-vs-actual', 'budget' => $budget->id, 'cost_centre' => ''] + self::PERIOD))->assertOk()->json();
        $this->assertSame((float) collect($bva['summary'])->firstWhere('label', 'Budgeted Net Profit')['value'], (float) $net['budget']);
        $this->assertSame((float) collect($bva['summary'])->firstWhere('label', 'Actual Net Profit')['value'], (float) $net['current']);

        $params = ['report' => 'income-statement-comparative', 'budget' => $budget->id] + self::PERIOD;
        $print = $this->get(route('double-entry.reports.finance.print', $params))->assertOk();
        $this->assertStringContainsString('Variance to budget', $print->getContent());
        $excel = $this->get(route('double-entry.reports.finance.excel', $params))->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $excel->headers->get('content-type'));
    }

    public function test_forecast_label_and_refused_budgets(): void
    {
        $forecast = $this->budget('forecast');
        $report = $this->statement(['budget' => $forecast->id]);
        $this->assertSame('Forecast', collect($report['columns'])->firstWhere('key', 'budget')['label']);
        $this->assertNotNull(collect($report['summary'])->firstWhere('label', 'Forecast Net Profit'));

        // A draft budget, or another company's, is refused.
        $draft = $this->budget('budget', 'draft');
        $other = $this->budget('budget', 'approved', self::OTHER_COMPANY);
        foreach ([$draft->id, $other->id] as $id) {
            $this->getJson(route('double-entry.reports.finance.show', ['report' => 'income-statement-comparative', 'budget' => $id] + self::PERIOD))
                ->assertStatus(422)->assertJsonValidationErrors('budget');
        }
    }
}
