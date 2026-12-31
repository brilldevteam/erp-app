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
 * Finance phase 2 stage C3 (Shakir #7): approval of manual journals by permission. Users with approve-journal-entries
 * post directly and are recorded as approver; other users save drafts that an approver approves or posts.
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

    private function owner(): User
    {
        return $this->login(User::findOrFail(self::COMPANY));
    }

    private function clerk(): User
    {
        return $this->login($this->staff(['create-journal-entries', 'manage-journal-entries', 'view-journal-entries']));
    }

    public function test_an_approver_posts_directly_and_is_recorded_as_approver(): void
    {
        $owner = $this->owner();
        $this->assertTrue($owner->can('approve-journal-entries'));
        $this->post(route('account.journal-entries.store'), $this->journalRequest(7))->assertSessionHasNoErrors();
        $journal = $this->latestManual();
        $this->assertSame('posted', $journal->status);
        $this->assertSame($owner->id, (int) $journal->approved_by);
        $this->assertNotNull($journal->approved_at);
    }

    public function test_a_user_without_the_permission_saves_a_draft_that_an_approver_approves(): void
    {
        $clerk = $this->clerk();
        $this->post(route('account.journal-entries.store'), $this->journalRequest(11))->assertSessionHasNoErrors();
        $journal = $this->latestManual();
        $this->assertSame('draft', $journal->status);
        $this->assertNull($journal->approved_by);
        $balanceBefore = (float) DB::table('chart_of_accounts')->where('id', $this->account('5200'))->value('current_balance');

        // Not approved: the clerk cannot post it, nor approve it.
        $this->post(route('double-entry.manual-journal-entries.post', $journal->id))->assertSessionHas('error');
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('error');
        $this->assertSame('draft', $journal->fresh()->status);

        $approver = $this->login($this->staff(['approve-journal-entries', 'manage-journal-entries']));
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('success');
        $this->assertSame($approver->id, (int) $journal->fresh()->approved_by);
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('error'); // twice: refused
        $this->assertSame(1, DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'journal_entry')
            ->where('document_id', $journal->id)->where('action', 'approved')->count());

        // Once approved, the clerk may post it.
        $this->login($clerk->fresh());
        $this->post(route('double-entry.manual-journal-entries.post', $journal->id))->assertSessionHas('success');
        $this->assertSame('posted', $journal->fresh()->status);
        $this->assertSame($approver->id, (int) $journal->fresh()->approved_by);
        $this->assertEqualsWithDelta($balanceBefore + 11, (float) DB::table('chart_of_accounts')->where('id', $this->account('5200'))->value('current_balance'), 0.001);
    }

    public function test_an_approver_posting_a_waiting_draft_approves_it(): void
    {
        $this->clerk();
        $this->post(route('double-entry.manual-journal-entries.store'), $this->journalRequest(12, false))->assertSessionHasNoErrors();
        $journal = $this->latestManual();
        $poster = $this->login($this->staff(['create-journal-entries', 'approve-journal-entries']));
        $this->post(route('double-entry.manual-journal-entries.post', $journal->id))->assertSessionHas('success');
        $this->assertSame('posted', $journal->fresh()->status);
        $this->assertSame($poster->id, (int) $journal->fresh()->approved_by);
    }

    public function test_an_approver_may_approve_their_own_draft(): void
    {
        $owner = $this->owner();
        $this->post(route('double-entry.manual-journal-entries.store'), $this->journalRequest(14, false))->assertSessionHasNoErrors();
        $journal = $this->latestManual();
        $this->assertSame('draft', $journal->status);
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('success');
        $this->assertSame($owner->id, (int) $journal->fresh()->approved_by);
    }

    public function test_editing_an_approved_draft_needs_a_new_approval(): void
    {
        $clerk = $this->clerk();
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
    }

    public function test_the_old_switch_changes_nothing(): void
    {
        $this->login($this->staff(['approve-journal-entries', 'manage-journal-entries']));
        $this->put(route('account.journal-entries.approval-setting'), ['enabled' => true])->assertForbidden();

        DB::table('settings')->where('created_by', self::COMPANY)->where('key', 'journal_approval_enabled')->delete();
        $this->owner();
        $this->put(route('account.journal-entries.approval-setting'), ['enabled' => true])->assertSessionHas('error');
        $this->assertNull(DB::table('settings')->where('created_by', self::COMPANY)->where('key', 'journal_approval_enabled')->value('value'));
    }

    public function test_while_the_server_lock_is_closed_journals_post_as_before(): void
    {
        config(['provisional.finance' => false, 'provisional.allow' => []]);
        $this->clerk();
        $this->post(route('account.journal-entries.store'), $this->journalRequest(9))->assertSessionHasNoErrors();
        $this->assertSame('posted', $this->latestManual()->status);
        $this->assertNull($this->latestManual()->approved_by);

        $this->post(route('double-entry.manual-journal-entries.store'), $this->journalRequest(8, false))->assertSessionHasNoErrors();
        $draft = $this->latestManual();
        $this->login($this->staff(['approve-journal-entries']));
        $this->post(route('account.journal-entries.approve', $draft))->assertSessionHas('error');
        $this->assertNull($draft->fresh()->approved_by);
    }

    public function test_import_of_posted_journals_needs_the_permission(): void
    {
        $definition = app(JournalEntryDefinition::class);
        $row = $definition->prepare(['journal_number' => 'C3-IMP-'.uniqid(), 'journal_date' => '2031-03-10', 'description' => 'C3 import', 'debit_account' => '5200',
            'credit_account' => '1000', 'amount' => '5', 'status' => 'posted']);
        $message = 'You cannot approve journals: import them as draft for an approver to approve and post.';

        $clerk = $this->login($this->staff(['import-journal-entries', 'create-journal-entries']));
        $this->assertContains($message, $definition->validate($row, self::COMPANY));
        $this->assertNotContains($message, $definition->validate(['status' => 'draft'] + $row, self::COMPANY));
        try {
            $definition->import($row, 'update', self::COMPANY, $clerk->id);
            $this->fail('A posted import by a user who cannot approve must be refused.');
        } catch (\RuntimeException $e) {
            $this->assertSame($message, $e->getMessage());
        }
        $this->assertFalse($definition->duplicate($row, self::COMPANY));

        $approver = $this->login($this->staff(['import-journal-entries', 'create-journal-entries', 'approve-journal-entries']));
        $this->assertNotContains($message, $definition->validate($row, self::COMPANY));
        $this->assertSame('imported', $definition->import($row, 'update', self::COMPANY, $approver->id));
        $this->assertSame($approver->id, (int) $this->latestManual()->approved_by);
    }

    public function test_import_update_of_an_approved_draft_clears_approval_and_never_changes_posted_journals(): void
    {
        $definition = app(JournalEntryDefinition::class);
        $actor = $this->staff(['import-journal-entries', 'create-journal-entries']);
        $draft = $definition->prepare(['journal_number' => 'C3-IMP-W-'.uniqid(), 'journal_date' => '2031-03-10', 'description' => 'C3 import write', 'debit_account' => '5200',
            'credit_account' => '1000', 'amount' => '5', 'status' => 'draft']);

        $this->assertSame('imported', $definition->import($draft, 'update', self::COMPANY, $actor->id));
        $journal = $this->latestManual();
        $this->login($this->staff(['approve-journal-entries']));
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('success');
        $this->assertNotNull($journal->fresh()->approved_by);
        $this->assertSame('updated', $definition->import(['amount' => '6'] + $draft, 'update', self::COMPANY, $actor->id));
        $this->assertNull($journal->fresh()->approved_by);
        $this->assertSame($actor->id, (int) $journal->fresh()->last_edited_by);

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
        $this->clerk();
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
