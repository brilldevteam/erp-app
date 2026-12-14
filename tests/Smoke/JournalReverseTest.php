<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;

/** CEO decision 2026-12-13: posted manual journals are not deleted; they are reversed with a reason and both stay on record. */
class JournalReverseTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function posted(): JournalEntry
    {
        [$a, $b] = ChartOfAccount::where('created_by', self::COMPANY)->where('is_active', true)->take(2)->get()->all();
        $entry = JournalEntry::create(['journal_date' => '2026-12-01', 'entry_type' => 'manual', 'reference_type' => 'Manual Journal',
            'description' => 'Reverse test ' . uniqid(), 'total_debit' => 75, 'total_credit' => 75, 'status' => 'posted',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $entry->items()->createMany([
            ['account_id' => $a->id, 'description' => 'x', 'debit_amount' => 75, 'credit_amount' => 0, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY],
            ['account_id' => $b->id, 'description' => 'x', 'debit_amount' => 0, 'credit_amount' => 75, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY],
        ]);

        return $entry;
    }

    public function test_a_posted_journal_cannot_be_deleted_only_reversed_once_with_a_reason(): void
    {
        $entry = $this->posted();

        $this->from('/account/journal-entries')->delete(route('account.journal-entries.destroy', $entry->id))
            ->assertSessionHas('error', 'Posted journals cannot be deleted. Use Reverse to cancel one.');
        $this->assertNotNull(JournalEntry::find($entry->id));

        $this->from('/account/journal-entries')->post(route('account.journal-entries.reverse', $entry->id), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->from('/account/journal-entries')->post(route('account.journal-entries.reverse', $entry->id), ['reason' => 'Wrong account'])
            ->assertSessionHas('success');

        $this->assertSame('reversed', $entry->fresh()->status);
        $reversal = JournalEntry::where('reference_type', 'Manual Journal Reversal')->where('reference_id', $entry->id)->firstOrFail();
        $this->assertSame(['reversed', 'manual'], [$reversal->status, $reversal->entry_type]);
        $this->assertStringContainsString('Wrong account', $reversal->description);
        // Each line is mirrored: debits become credits.
        $this->assertEqualsWithDelta(75, (float) JournalEntryItem::where('journal_entry_id', $reversal->id)->sum('credit_amount'), 0.001);
        $this->assertEqualsWithDelta(
            (float) $entry->items()->where('debit_amount', '>', 0)->value('debit_amount'),
            (float) JournalEntryItem::where('journal_entry_id', $reversal->id)->where('account_id', $entry->items()->where('debit_amount', '>', 0)->value('account_id'))->value('credit_amount'),
            0.001
        );

        $this->from('/account/journal-entries')->post(route('account.journal-entries.reverse', $entry->id), ['reason' => 'Again'])
            ->assertSessionHas('error', 'Only posted journals can be reversed.');
        $this->assertSame(1, JournalEntry::where('reference_type', 'Manual Journal Reversal')->where('reference_id', $entry->id)->count());
    }

    public function test_staff_need_the_reverse_permission_and_other_companies_are_refused(): void
    {
        $entry = $this->posted();
        $staff = User::forceCreate(['name' => 'Journal staff', 'email' => 'journal-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $staff->givePermissionTo(Permission::whereIn('name', ['manage-journal-entries', 'view-journal-entries', 'delete-journal-entries'])->get());
        $this->signIn($staff);
        $this->from('/account/journal-entries')->post(route('account.journal-entries.reverse', $entry->id), ['reason' => 'No right'])
            ->assertSessionHas('error', 'Permission denied');
        $this->assertSame('posted', $entry->fresh()->status);

        $this->signIn(User::findOrFail(4));
        $this->from('/account/journal-entries')->post(route('account.journal-entries.reverse', $entry->id), ['reason' => 'Other company']);
        $this->assertSame('posted', $entry->fresh()->status);
    }
}
