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
    use ClosedMonthReports;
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

    private function posted(string $date = '2026-12-01', string $reference = 'Manual Journal'): JournalEntry
    {
        [$a, $b] = ChartOfAccount::where('created_by', self::COMPANY)->where('is_active', true)->take(2)->get()->all();
        $entry = JournalEntry::create(['journal_date' => $date, 'entry_type' => 'manual', 'reference_type' => $reference,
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

    private function reverse(JournalEntry $entry, array $data = [])
    {
        session()->forget(['error', 'success']);

        return $this->from('/account/journal-entries')->post(route('account.journal-entries.reverse', $entry->id), $data + ['reason' => 'Wrong account']);
    }

    /** A closed month keeps its figures: the opposite journal goes into an open month and the original stays posted. */
    public function test_a_journal_of_a_closed_month_is_reversed_in_an_open_month(): void
    {
        $from = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $to = now()->subMonthNoOverflow()->endOfMonth()->toDateString();
        $entry = $this->posted($from);
        $entry->forceFill(['currency_code' => 'USD', 'base_currency_code' => 'QAR', 'exchange_rate' => 3.65, 'foreign_amount' => 20.55, 'base_amount' => 75])->save();
        $this->closeThrough(self::COMPANY, $to);
        $before = $this->reportsOf($from, $to);
        $original = $entry->fresh(['items'])->toJson();

        // The list offers the action, and the date only for a closed month.
        $row = collect($this->get(route('account.journal-entries.index', ['search' => $entry->description]))->viewData('page')['props']['journalEntries']['data'])->sole();
        $this->assertSame([true, true, $from], [$row['can_reverse'], $row['month_closed'], $row['day']]);

        foreach ([$to => 'is closed', now()->addDay()->toDateString() => 'Choose a date', '2001-01-01' => 'Choose a date'] as $date => $message) {
            $this->reverse($entry, ['date' => $date])->assertSessionHas('error', fn ($text) => str_contains($text, $message));
        }
        $this->assertSame(0, JournalEntry::where('reversal_of_id', $entry->id)->count());

        $this->reverse($entry)->assertSessionHas('success');
        $reversal = JournalEntry::where('reversal_of_id', $entry->id)->with('items')->sole();
        $this->assertSame(['posted', now()->toDateString(), 'USD', 3.65, 20.55], [$reversal->status, $reversal->journal_date->toDateString(), $reversal->currency_code, (float) $reversal->exchange_rate, (float) $reversal->foreign_amount]);
        $this->assertSame($original, $entry->fresh(['items'])->toJson());
        foreach ($entry->items as $line) {
            $this->assertEqualsWithDelta(0, JournalEntryItem::whereIn('journal_entry_id', [$entry->id, $reversal->id])->where('account_id', $line->account_id)->selectRaw('SUM(debit_amount - credit_amount) d')->value('d'), 0.001);
        }
        $this->assertSame([], array_keys(array_diff_assoc($this->reportsOf($from, $to), $before)), 'A report of the closed month changed.');

        // Once only, and the reversal itself is not reversed.
        $this->reverse($entry)->assertSessionHas('error', "This journal is already reversed by {$reversal->journal_number}.");
        $this->reverse($reversal)->assertSessionHas('error', fn ($text) => str_contains($text, 'is a reversal itself'));
        $row = collect($this->get(route('account.journal-entries.index', ['search' => $entry->description]))->viewData('page')['props']['journalEntries']['data'])->firstWhere('id', $entry->id);
        $this->assertSame([false, $reversal->journal_number], [$row['can_reverse'], $row['reversal']['journal_number']]);
        $this->assertSame($entry->id, $this->get(route('account.journal-entries.show', $reversal->id))->viewData('page')['props']['journalEntry']['reversal_of']['id']);
    }

    public function test_the_database_refuses_a_second_reversal(): void
    {
        $entry = $this->posted();
        $this->reverse($entry)->assertSessionHas('success');
        $reversal = JournalEntry::where('reversal_of_id', $entry->id)->sole();
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        JournalEntry::create(['journal_number' => 'TWICE'] + $reversal->only(['journal_date', 'entry_type', 'reference_type', 'description', 'total_debit', 'total_credit', 'status', 'creator_id', 'created_by', 'reversal_of_id']));
    }

    /** The invoice, payment or expense would stay as it is, so its journal is not reversed alone. */
    public function test_journals_of_imported_documents_are_refused(): void
    {
        foreach (['Zoho Invoice INV-1', 'Zoho Customer Payment 9', 'Zoho Expense Refund 2', 'Zoho Bill E-Invoice'] as $reference) {
            $entry = $this->posted(reference: $reference);
            $this->reverse($entry)->assertSessionHas('error', fn ($text) => str_contains($text, 'imported from Zoho'));
            $this->assertSame('posted', $entry->fresh()->status);
        }
        foreach (['Zoho Journal BJV003', 'Zoho Transfer Fund', 'BJV001'] as $reference) {
            $this->reverse($this->posted(reference: $reference))->assertSessionHas('success');
        }
    }
}
