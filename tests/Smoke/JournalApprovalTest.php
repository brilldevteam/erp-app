<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use App\Services\BulkImport\Definitions\JournalEntryDefinition;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\JournalEntry;

/**
 * Finance phase 2 stage C3 (Shakir #7): optional approval of manual journals, off by default.
 * See docs/plans/finance-phase-2-controls-plan.md.
 */
class JournalApprovalTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    private function login(User $user): User
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);

        return $user;
    }

    private function staff(array $permissions): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'C3 Staff '.uniqid(), 'email' => 'c3-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        $user->givePermissionTo($permissions);

        return $user->fresh();
    }

    private function account(string $code): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $code)->value('id');
    }

    private function journalRequest(float $amount, bool $withCurrency = true): array
    {
        return ['journal_date' => '2031-03-10', 'description' => 'C3 approval journal', 'reference_type' => null]
            + ($withCurrency ? ['currency_code' => 'QAR', 'exchange_rate' => 1] : [])
            + ['items' => [
                ['account_id' => $this->account('5200'), 'description' => 'Debit', 'debit_amount' => $amount, 'credit_amount' => 0],
                ['account_id' => $this->account('1000'), 'description' => 'Credit', 'debit_amount' => 0, 'credit_amount' => $amount],
            ]];
    }

    private function latestManual(): JournalEntry
    {
        return JournalEntry::where('created_by', self::COMPANY)->where('entry_type', 'manual')->latest('id')->firstOrFail();
    }

    private function switchApproval(bool $on): void
    {
        if ($on) {
            // Switching on needs a second approver besides the owner (Codex review); make sure one exists.
            $this->staff(['approve-journal-entries']);
        }
        $this->login(User::findOrFail(self::COMPANY));
        $this->put(route('account.journal-entries.approval-setting'), ['enabled' => $on])->assertSessionHasNoErrors();
    }

    public function test_off_by_default_journals_post_directly(): void
    {
        DB::table('settings')->where('created_by', self::COMPANY)->where('key', 'journal_approval_enabled')->delete();
        $this->login(User::findOrFail(self::COMPANY));
        $this->post(route('account.journal-entries.store'), $this->journalRequest(7))->assertSessionHasNoErrors();
        $this->assertSame('posted', $this->latestManual()->status);
        $this->assertNull($this->latestManual()->approved_by);
    }

    public function test_approval_flow_draft_approve_by_another_user_then_post(): void
    {
        $this->switchApproval(true);
        $clerk = $this->login($this->staff(['create-journal-entries', 'manage-journal-entries', 'view-journal-entries']));
        $this->post(route('account.journal-entries.store'), $this->journalRequest(11))->assertSessionHasNoErrors();
        $journal = $this->latestManual();
        $this->assertSame('draft', $journal->status);
        $balanceBefore = (float) DB::table('chart_of_accounts')->where('id', $this->account('5200'))->value('current_balance');

        // Not approved: posting is refused.
        $this->post(route('double-entry.manual-journal-entries.post', $journal->id))->assertSessionHas('error');
        $this->assertSame('draft', $journal->fresh()->status);

        // The person who entered it cannot approve, even with the right.
        $clerk->givePermissionTo('approve-journal-entries');
        $this->login($clerk->fresh());
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('error');
        $this->assertNull($journal->fresh()->approved_by);

        // Without the right: refused.
        $this->login($this->staff(['manage-journal-entries']));
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('error');

        $approver = $this->login($this->staff(['approve-journal-entries', 'manage-journal-entries']));
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('success');
        $this->assertSame($approver->id, (int) $journal->fresh()->approved_by);
        $this->assertNotNull($journal->fresh()->approved_at);
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('error'); // twice: refused
        $this->assertSame(1, DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'journal_entry')
            ->where('document_id', $journal->id)->where('action', 'approved')->count());

        $this->login($clerk->fresh());
        $this->post(route('double-entry.manual-journal-entries.post', $journal->id))->assertSessionHas('success');
        $this->assertSame('posted', $journal->fresh()->status);
        $this->assertEqualsWithDelta($balanceBefore + 11, (float) DB::table('chart_of_accounts')->where('id', $this->account('5200'))->value('current_balance'), 0.001);
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('error'); // posted: refused
    }

    public function test_editing_an_approved_draft_needs_a_new_approval(): void
    {
        $this->switchApproval(true);
        $clerk = $this->login($this->staff(['create-journal-entries', 'manage-journal-entries']));
        $this->post(route('double-entry.manual-journal-entries.store'), $this->journalRequest(20, false))->assertSessionHasNoErrors();
        $journal = $this->latestManual();
        $this->login($this->staff(['approve-journal-entries']));
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('success');
        $this->assertNotNull($journal->fresh()->approved_by);

        $this->login($clerk);
        $this->put(route('double-entry.manual-journal-entries.update', $journal->id), $this->journalRequest(25, false))->assertSessionHasNoErrors();
        $this->assertNull($journal->fresh()->approved_by);
        $this->post(route('double-entry.manual-journal-entries.post', $journal->id))->assertSessionHas('error');
        $this->assertSame('draft', $journal->fresh()->status);

        // Someone who changes another person's draft cannot then approve it (maker-checker).
        $editor = $this->login($this->staff(['create-journal-entries', 'approve-journal-entries']));
        $this->put(route('double-entry.manual-journal-entries.update', $journal->id), $this->journalRequest(30, false))->assertSessionHasNoErrors();
        $this->assertSame($editor->id, (int) $journal->fresh()->last_edited_by);
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('error');
        $this->assertNull($journal->fresh()->approved_by);
    }

    public function test_only_the_company_owner_changes_the_setting_and_it_is_audited(): void
    {
        $this->login($this->staff(['approve-journal-entries', 'manage-journal-entries']));
        $this->put(route('account.journal-entries.approval-setting'), ['enabled' => true])->assertForbidden();

        DB::table('settings')->where('created_by', self::COMPANY)->where('key', 'journal_approval_enabled')->delete();
        $this->switchApproval(true);
        $this->assertSame('on', company_setting('journal_approval_enabled', self::COMPANY));
        $this->switchApproval(false);
        $this->assertSame('off', company_setting('journal_approval_enabled', self::COMPANY));
        $this->assertSame(2, DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'setting')->where('document_number', 'journal_approval_enabled')->count());
    }

    public function test_import_of_posted_journals_is_refused_while_approval_is_on(): void
    {
        $definition = app(JournalEntryDefinition::class);
        $row = $definition->prepare(['journal_number' => 'C3-IMP-1', 'journal_date' => '2031-03-10', 'description' => 'C3 import', 'debit_account' => '5200',
            'credit_account' => '1000', 'amount' => '5', 'status' => 'posted']);
        $this->switchApproval(true);
        $this->assertContains('Journal approval is on: import journals as draft, then approve and post them.', $definition->validate($row, self::COMPANY));
        $this->assertNotContains('Journal approval is on: import journals as draft, then approve and post them.', $definition->validate(['status' => 'draft'] + $row, self::COMPANY));
        $this->switchApproval(false);
        $this->assertNotContains('Journal approval is on: import journals as draft, then approve and post them.', $definition->validate($row, self::COMPANY));
    }

    public function test_switch_on_is_refused_without_a_second_approver(): void
    {
        DB::table('settings')->where('created_by', self::COMPANY)->where('key', 'journal_approval_enabled')->delete();
        DB::table('users')->where('created_by', self::COMPANY)->update(['is_disable' => 1]);
        $this->assertLessThan(2, \Workdo\Account\Services\JournalApproval::approverCount(self::COMPANY));
        $this->login(User::findOrFail(self::COMPANY));
        $this->put(route('account.journal-entries.approval-setting'), ['enabled' => true])->assertSessionHas('error');
        $this->assertNotSame('on', company_setting('journal_approval_enabled', self::COMPANY));

        $this->switchApproval(true); // adds an active second approver
        $this->assertSame('on', company_setting('journal_approval_enabled', self::COMPANY));
    }

    public function test_approve_is_refused_while_approval_is_off(): void
    {
        DB::table('settings')->where('created_by', self::COMPANY)->where('key', 'journal_approval_enabled')->delete();
        $this->login($this->staff(['create-journal-entries', 'manage-journal-entries']));
        $this->post(route('double-entry.manual-journal-entries.store'), $this->journalRequest(9, false))->assertSessionHasNoErrors();
        $journal = $this->latestManual();
        $this->assertSame('draft', $journal->status);
        $this->login($this->staff(['approve-journal-entries', 'manage-journal-entries']));
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('error');
        $this->assertNull($journal->fresh()->approved_by);
    }

    public function test_import_rechecks_approval_at_write_time_and_guards_existing_journals(): void
    {
        $definition = app(JournalEntryDefinition::class);
        $actor = $this->staff(['import-journal-entries', 'create-journal-entries']);
        $row = $definition->prepare(['journal_number' => 'C3-IMP-W-'.uniqid(), 'journal_date' => '2031-03-10', 'description' => 'C3 import write', 'debit_account' => '5200',
            'credit_account' => '1000', 'amount' => '5', 'status' => 'posted']);

        // Checked while off, approval switched on before the write: the write refuses.
        DB::table('settings')->where('created_by', self::COMPANY)->where('key', 'journal_approval_enabled')->delete();
        $this->assertSame([], $definition->validate($row, self::COMPANY));
        $this->switchApproval(true);
        try {
            $definition->import($row, 'update', self::COMPANY, $actor->id);
            $this->fail('Posted import must be refused while approval is on.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Journal approval is on', $e->getMessage());
        }
        $this->assertFalse($definition->duplicate($row, self::COMPANY));

        // An approved draft changed by import loses its approval; the importer becomes the last editor.
        $draft = ['status' => 'draft'] + $row;
        $this->assertSame('imported', $definition->import($draft, 'update', self::COMPANY, $actor->id));
        $journal = $this->latestManual();
        $this->login($this->staff(['approve-journal-entries']));
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('success');
        $this->assertNotNull($journal->fresh()->approved_by);
        $this->assertSame('updated', $definition->import(['amount' => '6'] + $draft, 'update', self::COMPANY, $actor->id));
        $this->assertNull($journal->fresh()->approved_by);
        $this->assertSame($actor->id, (int) $journal->fresh()->last_edited_by);

        // A posted journal is never changed by import.
        $this->switchApproval(false);
        DB::table('journal_entries')->where('id', $journal->id)->update(['status' => 'posted']);
        try {
            $definition->import(['amount' => '7'] + $draft, 'update', self::COMPANY, $actor->id);
            $this->fail('A posted journal must not be changed by import.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('cannot be changed by import', $e->getMessage());
        }
        $this->assertEqualsWithDelta(6, (float) $journal->fresh()->total_debit, 0.001);
    }

    public function test_journal_report_shows_and_filters_approval_status(): void
    {
        $this->switchApproval(true);
        $this->login($this->staff(['create-journal-entries', 'manage-journal-entries']));
        $this->post(route('double-entry.manual-journal-entries.store'), $this->journalRequest(13, false))->assertSessionHasNoErrors();
        $journal = $this->latestManual();
        $approver = $this->login($this->staff(['approve-journal-entries']));
        $filters = ['from_date' => '2031-03-01', 'to_date' => '2031-03-31'];
        $service = app(\Workdo\DoubleEntry\Services\ReportService::class);
        $rows = fn (array $extra) => collect($service->getJournalEntries($filters + $extra))->keyBy('id');

        $this->assertSame('pending', $rows(['approval' => 'pending'])[$journal->id]['approval_status']);
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('success');
        $row = $rows(['approval' => 'approved'])[$journal->id];
        $this->assertSame($approver->name, $row['approved_by']);
        $this->assertNotNull($row['approved_at']);
        $this->assertFalse($rows(['approval' => 'pending'])->has($journal->id));
    }

    public function test_another_company_journal_cannot_be_approved(): void
    {
        $other = JournalEntry::where('created_by', '!=', self::COMPANY)->where('entry_type', 'manual')->value('id')
            ?? JournalEntry::where('created_by', '!=', self::COMPANY)->value('id');
        $this->login($this->staff(['approve-journal-entries']));
        $this->post(route('account.journal-entries.approve', $other))->assertNotFound();
    }
}
