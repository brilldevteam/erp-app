<?php

namespace Tests\Smoke;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\FinanceProject;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\JournalReversal;
use Workdo\Account\Services\Projects;

/** Shakir #51 (C1a stage 8a): which journal lines carry a finance project, reversals keep it, and the audit trail shows it. */
class FinanceProjectPostingTest extends TestCase
{
    use AuditAssertions;
    use DatabaseTransactions;

    private const COMPANY = 4;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
    }

    private function project(string $code, int $company = self::COMPANY, string $status = 'active'): FinanceProject
    {
        return FinanceProject::forceCreate(['code' => $code, 'name' => $code, 'status' => $status, 'creator_id' => $company, 'created_by' => $company]);
    }

    private function account(string $code): ChartOfAccount
    {
        return ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', $code)->firstOrFail();
    }

    public function test_only_income_and_expense_lines_carry_a_project(): void
    {
        $project = $this->project('PRJ-LINE');
        $this->assertSame($project->id, Projects::forLine($this->account('5100'), $project->id));
        $this->assertSame($project->id, Projects::forLine($this->account('4100'), $project->id));
        foreach (['1000', '1100', '1200', '2000', '2210'] as $balanceSheet) {
            $this->assertNull(Projects::forLine($this->account($balanceSheet), $project->id), $balanceSheet);
        }
        $this->assertNull(Projects::forLine($this->account('5100'), null));

        // A closed project already on a draft line may still post.
        $closed = $this->project('PRJ-SHUT', self::COMPANY, 'closed');
        $this->assertSame($closed->id, Projects::forLine($this->account('5100'), $closed->id));
    }

    public function test_a_project_of_another_company_is_refused_everywhere(): void
    {
        $foreign = $this->project('PRJ-FOREIGN', 664);
        foreach ([
            fn () => Projects::forLine($this->account('5100'), $foreign->id),
            fn () => Projects::forEnteredLine($this->account('5100'), $foreign->id),
            fn () => Projects::resolve($foreign->id),
        ] as $call) {
            try {
                $call();
                $this->fail('A project of another company was accepted.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('project_id', $e->errors());
            }
        }
        $this->assertNotContains('PRJ-FOREIGN', array_column(Projects::options(), 'code'));
    }

    public function test_an_entered_project_on_a_balance_sheet_line_is_refused_not_dropped(): void
    {
        $project = $this->project('PRJ-ENTERED');
        $this->expectException(ValidationException::class);
        Projects::forEnteredLine($this->account('1000'), $project->id);
    }

    public function test_a_closed_project_is_refused_as_a_new_choice_but_kept_on_its_line(): void
    {
        $closed = $this->project('PRJ-CLOSED', self::COMPANY, 'closed');
        $this->assertSame($closed->id, Projects::resolve((string) $closed->id, [$closed->id]));
        $this->assertContains('PRJ-CLOSED', array_column(Projects::options([$closed->id]), 'code'));
        $this->assertNotContains('PRJ-CLOSED', array_column(Projects::options(), 'code'));
        $this->expectException(ValidationException::class);
        Projects::resolve((string) $closed->id);
    }

    public function test_a_reversal_copies_the_project_even_when_it_is_closed_and_the_audit_shows_it(): void
    {
        $project = $this->project('PRJ-REV');
        $journal = JournalEntry::create([
            'journal_date' => now()->toDateString(), 'entry_type' => 'manual', 'reference_type' => 'Manual Journal',
            'description' => 'Project reversal test', 'total_debit' => 5, 'total_credit' => 5,
            'status' => 'posted', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
        ]);
        foreach ([[$this->account('5100')->id, $project->id, 5, 0], [$this->account('1000')->id, null, 0, 5]] as [$account, $projectId, $debit, $credit]) {
            JournalEntryItem::create([
                'journal_entry_id' => $journal->id, 'account_id' => $account, 'project_id' => $projectId, 'description' => 'Project test line',
                'debit_amount' => $debit, 'credit_amount' => $credit, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
            ]);
        }
        $project->forceFill(['status' => 'closed'])->save();

        $reversal = app(JournalReversal::class)->reverse($journal, ['reference_type' => 'manual_reversal', 'reference_id' => $journal->id, 'description' => 'Reversal']);
        $this->assertEquals(5, (float) $reversal->items()->where('project_id', $project->id)->sum('credit_amount'));
        $this->assertEquals(5, (float) $reversal->items()->whereNull('project_id')->sum('debit_amount'));

        $snapshot = app(\App\Services\Audit\AuditTrail::class);
        $method = new \ReflectionMethod($snapshot, 'snapshot');
        $lines = $method->invoke($snapshot, $journal->fresh())['values']['items'] ?? [];
        $this->assertContains($project->id, array_map(fn ($line) => $line['project_id'] ?? null, $lines));
    }
}
