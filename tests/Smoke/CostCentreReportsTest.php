<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\CostCentre;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\DoubleEntry\Services\FinanceReports\DrillDown;
use Workdo\DoubleEntry\Services\FinanceReports\FinanceReportRegistry;
use Workdo\DoubleEntry\Services\ReportService;

class CostCentreReportsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(664);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    public function test_tagged_lines_filter_without_changing_unfiltered_totals_or_leaking_a_foreign_name(): void
    {
        $from = '2026-12-20';
        $revenue = ChartOfAccount::where('created_by', 664)->whereBetween('account_code', ['4000', '4999'])->firstOrFail();
        $expense = ChartOfAccount::where('created_by', 664)->whereBetween('account_code', ['5000', '5999'])->firstOrFail();
        $own = CostCentre::forceCreate(['code' => 'RPT-OWN', 'name' => 'Reporting centre', 'is_active' => true,
            'creator_id' => 664, 'created_by' => 664]);
        $foreign = CostCentre::forceCreate(['code' => 'RPT-OTHER', 'name' => 'Other company centre', 'is_active' => true,
            'creator_id' => 4, 'created_by' => 4]);
        $before = app(ReportService::class)->getGeneralLedger(['account_id' => $revenue->id, 'from_date' => $from, 'to_date' => $from]);
        $journal = JournalEntry::forceCreate(['journal_date' => $from, 'entry_type' => 'manual', 'reference_type' => 'Manual Journal',
            'description' => 'Cost centre report test', 'status' => 'posted', 'total_debit' => 40, 'total_credit' => 40,
            'creator_id' => 664, 'created_by' => 664]);
        foreach ([[$revenue->id, 0, 40], [$expense->id, 10, 0]] as [$account, $debit, $credit]) {
            JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $account,
                'cost_centre_id' => $own->id, 'debit_amount' => $debit, 'credit_amount' => $credit,
                'description' => 'Report line', 'creator_id' => 664, 'created_by' => 664]);
        }
        JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $expense->id,
            'cost_centre_id' => null, 'debit_amount' => 30, 'credit_amount' => 0,
            'description' => 'Untagged line', 'creator_id' => 664, 'created_by' => 664]);

        $ledger = app(ReportService::class);
        $filtered = $ledger->getGeneralLedger(['account_id' => $revenue->id, 'from_date' => $from, 'to_date' => $from,
            'cost_centre' => (string) $own->id]);
        $this->assertSame(0.0, (float) $filtered['opening_balance']);
        $this->assertEquals(40, (float) $filtered['transactions']->sum('credit'));
        $this->assertEquals((float) $before['transactions']->sum('credit') + 40,
            (float) $ledger->getGeneralLedger(['account_id' => $revenue->id, 'from_date' => $from, 'to_date' => $from])['transactions']->sum('credit'));

        $filters = FinanceReportRegistry::filters('profit-loss-by-cost-centre', ['from_date' => $from, 'to_date' => $from]);
        $report = FinanceReportRegistry::run('profit-loss-by-cost-centre', $filters);
        $this->assertContains('cc_'.$own->id, array_column($report['columns'], 'key'));
        $net = collect($report['rows'])->last();
        $this->assertEquals($net['cc_'.$own->id] + $net['none'], $net['total']);
        $this->assertEquals(app(\Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper::class)->profit($from, $from), $net['total']);

        $movements = FinanceReportRegistry::run('cost-centre-movements', array_replace($filters, ['cost_centre' => (string) $own->id]));
        $this->assertEquals(10, (float) collect($movements['rows'])->last()['debit']);
        $drill = app(DrillDown::class)->ledgerLines([$expense->id], $from, $from, 1, 'debit', 1, (string) $own->id);
        $this->assertEquals(10, $drill['total']);
        $expenses = $ledger->getExpenseReport(['from_date' => $from, 'to_date' => $from,
            'cost_centre' => (string) $own->id, 'split_by_cost_centre' => true]);
        $this->assertEquals(10, collect($expenses['expenses'])->sum('amount'));
        $unassigned = $ledger->getExpenseReport(['from_date' => $from, 'to_date' => $from,
            'cost_centre' => 'none']);
        $this->assertEquals(30, collect($unassigned['expenses'])->sum('amount'));
        $this->assertEquals(0, $ledger->getGeneralLedger(['account_id' => $expense->id,
            'from_date' => $from, 'to_date' => $from,
            'cost_centre' => (string) $foreign->id])['transactions']->count());
        $this->getJson(route('double-entry.reports.general-ledger', [
            'account_id' => $expense->id, 'from_date' => $from, 'to_date' => $from,
            'cost_centre' => $own->id,
        ]))->assertOk()->assertJsonPath('data.opening_balance', 0);
        $this->get(route('double-entry.reports.general-ledger.print', [
            'account_id' => $expense->id, 'from_date' => $from, 'to_date' => $from,
            'cost_centre' => $own->id,
        ]))->assertOk();
        $this->get(route('double-entry.reports.general-ledger.excel', [
            'account_id' => $expense->id, 'from_date' => $from, 'to_date' => $from,
            'cost_centre' => $own->id,
        ]))->assertOk();
        $this->getJson(route('double-entry.reports.expense-report', [
            'from_date' => $from, 'to_date' => $from, 'cost_centre' => $own->id,
        ]))->assertOk();
        $this->get(route('double-entry.reports.expense-report.print', [
            'from_date' => $from, 'to_date' => $from, 'cost_centre' => $own->id,
        ]))->assertOk();
        $this->get(route('double-entry.reports.expense-report.excel', [
            'from_date' => $from, 'to_date' => $from, 'cost_centre' => $own->id,
        ]))->assertOk();

        $foreignReport = $this->getJson(route('double-entry.reports.finance.show', [
            'report' => 'cost-centre-movements', 'from_date' => $from, 'to_date' => $from,
            'cost_centre' => $foreign->id,
        ]))->assertOk()->json();
        $this->assertEquals(0, collect($foreignReport['rows'])->last()['net']);
        $this->assertStringNotContainsString($foreign->name, json_encode($foreignReport));
        $this->assertStringNotContainsString($foreign->name, $this->get(route('double-entry.reports.general-ledger.print', [
            'account_id' => $expense->id, 'from_date' => $from, 'to_date' => $from,
            'cost_centre' => $foreign->id,
        ]))->assertOk()->getContent());
        $this->get(route('double-entry.reports.finance.print', [
            'report' => 'cost-centre-movements', 'from_date' => $from, 'to_date' => $from,
            'cost_centre' => $foreign->id,
        ]))->assertOk();
        $this->get(route('double-entry.reports.finance.excel', [
            'report' => 'cost-centre-movements', 'from_date' => $from, 'to_date' => $from,
            'cost_centre' => $foreign->id,
        ]))->assertOk();
        $this->get(route('double-entry.profit-loss.index', [
            'from_date' => $from, 'to_date' => $from, 'cost_centre' => $own->id,
        ]))->assertOk();
        $this->get(route('double-entry.profit-loss.print', [
            'from_date' => $from, 'to_date' => $from, 'cost_centre' => $own->id,
        ]))->assertOk();
        $this->get(route('double-entry.profit-loss.excel', [
            'from_date' => $from, 'to_date' => $from, 'cost_centre' => $own->id,
        ]))->assertOk();
    }

    public function test_nine_centres_switch_to_rows_without_losing_values(): void
    {
        $account = ChartOfAccount::where('created_by', 664)->whereBetween('account_code', ['5000', '5999'])->firstOrFail();
        $date = '2026-12-20';
        for ($index = 1; $index <= 9; $index++) {
            $centre = CostCentre::forceCreate(['code' => 'RPT-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'name' => 'Centre '.$index, 'is_active' => true, 'creator_id' => 664, 'created_by' => 664]);
            $journal = JournalEntry::forceCreate(['journal_date' => $date, 'entry_type' => 'manual', 'reference_type' => 'Manual Journal',
                'description' => 'Cost centre row test', 'status' => 'posted', 'total_debit' => $index, 'total_credit' => $index,
                'creator_id' => 664, 'created_by' => 664]);
            JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $account->id,
                'cost_centre_id' => $centre->id, 'debit_amount' => $index, 'credit_amount' => 0,
                'description' => 'Tagged line', 'creator_id' => 664, 'created_by' => 664]);
            $bank = ChartOfAccount::where('created_by', 664)->whereBetween('account_code', ['1000', '1099'])->firstOrFail();
            JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $bank->id,
                'cost_centre_id' => null, 'debit_amount' => 0, 'credit_amount' => $index,
                'description' => 'Bank line', 'creator_id' => 664, 'created_by' => 664]);
            if ($index === 1) $centre->update(['is_active' => false]);
        }
        $filters = FinanceReportRegistry::filters('profit-loss-by-cost-centre', ['from_date' => $date, 'to_date' => $date]);
        $report = FinanceReportRegistry::run('profit-loss-by-cost-centre', $filters);
        $this->assertSame(['account', 'amount'], array_column($report['columns'], 'key'));
        $totals = collect($report['rows'])->where('_style', 'total')->pluck('amount');
        $this->assertEquals($totals->last(), $totals->slice(0, -1)->sum());
        foreach (range(1, 9) as $index) {
            $this->assertStringContainsString('Centre '.$index, json_encode($report['rows']));
        }
        $this->assertContains(false, array_column(\Workdo\Account\Services\CostCentres::reportOptions(), 'is_active'));
    }

    public function test_offsetting_centre_amounts_keep_the_account_row_and_all_centres_report_has_no_selector(): void
    {
        $account = ChartOfAccount::where('created_by', 664)->whereBetween('account_code', ['5000', '5999'])->firstOrFail();
        $first = CostCentre::forceCreate(['code' => 'OFFSET-A', 'name' => 'Offset A', 'is_active' => true,
            'creator_id' => 664, 'created_by' => 664]);
        $second = CostCentre::forceCreate(['code' => 'OFFSET-B', 'name' => 'Offset B', 'is_active' => true,
            'creator_id' => 664, 'created_by' => 664]);
        $journal = JournalEntry::forceCreate(['journal_date' => '2026-12-20', 'entry_type' => 'manual',
            'reference_type' => 'Manual Journal', 'description' => 'Offsetting cost centre test',
            'status' => 'posted', 'total_debit' => 10, 'total_credit' => 10,
            'creator_id' => 664, 'created_by' => 664]);
        foreach ([[$first->id, 10, 0], [$second->id, 0, 10]] as [$centreId, $debit, $credit]) {
            JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $account->id,
                'cost_centre_id' => $centreId, 'debit_amount' => $debit, 'credit_amount' => $credit,
                'description' => 'Offsetting line',
                'creator_id' => 664, 'created_by' => 664]);
        }

        $catalogue = collect(FinanceReportRegistry::catalogue())->keyBy('key');
        $this->assertFalse($catalogue['profit-loss-by-cost-centre']['cost_centres']);
        $this->assertTrue($catalogue['cost-centre-movements']['cost_centres']);
        $report = FinanceReportRegistry::run('profit-loss-by-cost-centre',
            FinanceReportRegistry::filters('profit-loss-by-cost-centre', ['from_date' => '2026-12-20', 'to_date' => '2026-12-20']));
        $rows = collect($report['rows'])->filter(fn ($row) => ($row['account'] ?? null) === $account->account_code.' - '.$account->account_name);
        $this->assertCount(1, $rows);
        $row = $rows->first();
        $this->assertEquals(-10, $row['cc_'.$first->id]);
        $this->assertEquals(10, $row['cc_'.$second->id]);
        $this->assertEquals(0, $row['total']);
    }
}
