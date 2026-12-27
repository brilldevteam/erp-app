<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\Account\Models\JournalEntry;
use Workdo\DoubleEntry\Services\ReversingJournals;

/** Finance phase 2, D2d: reversing manual journals posted as a pair, cancelled with compensating journals. */
class ReversingJournalTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private int $expense;
    private int $accrued;

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(User::findOrFail(self::COMPANY));
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        DB::table('settings')->where('created_by', self::COMPANY)->where('key', 'journal_approval_enabled')->delete();
        $by = fn (string $category) => (int) DB::table('chart_of_accounts')->where('chart_of_accounts.created_by', self::COMPANY)->where('chart_of_accounts.is_active', true)
            ->join('account_types', 'account_types.id', '=', 'chart_of_accounts.account_type_id')
            ->join('account_categories', 'account_categories.id', '=', 'account_types.category_id')
            ->where('account_categories.type', $category)->whereNotIn('chart_of_accounts.account_code', ['2000', '2210'])
            ->orderBy('chart_of_accounts.account_code')->value('chart_of_accounts.id');
        $this->expense = $by('expenses');
        $this->accrued = $by('liabilities');
        Cache::forget('company_settings_'.self::COMPANY);
    }

    protected function tearDown(): void
    {
        Cache::forget('company_settings_'.self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY.'_public');
        parent::tearDown();
    }

    private function login(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function switchOn(): void
    {
        setSetting(ReversingJournals::ENABLED, 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
    }

    private function draft(string $date, ?string $reversesOn)
    {
        session()->forget(['success', 'error', 'errors']);

        return $this->post(route('double-entry.manual-journal-entries.store'), [
            'journal_date' => $date, 'reverses_on' => $reversesOn, 'description' => 'Month-end accrual of utilities',
            'items' => [['account_id' => $this->expense, 'debit_amount' => 250, 'credit_amount' => 0], ['account_id' => $this->accrued, 'debit_amount' => 0, 'credit_amount' => 250]],
        ]);
    }

    private function latestDraft(): JournalEntry
    {
        return JournalEntry::where('created_by', self::COMPANY)->where('entry_type', 'manual')->where('description', 'Month-end accrual of utilities')->latest('id')->firstOrFail();
    }

    private function lines(int $id): array
    {
        return DB::table('journal_entry_items')->where('journal_entry_id', $id)->get()
            ->mapWithKeys(fn ($l) => [$l->account_id => [(float) $l->debit_amount, (float) $l->credit_amount]])->all();
    }

    public function test_posting_posts_the_reversal_on_its_date_once(): void
    {
        $this->switchOn();
        $end = now()->subMonth()->endOfMonth()->toDateString();
        $first = now()->startOfMonth()->toDateString();
        $this->draft($end, $first)->assertSessionHasNoErrors();
        $entry = $this->latestDraft();
        $this->assertSame($first, $entry->reverses_on->toDateString());

        $this->post(route('double-entry.manual-journal-entries.post', $entry->id))->assertSessionHas('success');
        $reversals = JournalEntry::where('reversal_of_id', $entry->id)->get();
        $this->assertCount(1, $reversals);
        $reversal = $reversals->first();
        $this->assertSame([$first, 'posted', ReversingJournals::REFERENCE], [$reversal->journal_date->toDateString(), $reversal->status, $reversal->reference_type]);
        $this->assertEquals([$this->expense => [0.0, 250.0], $this->accrued => [250.0, 0.0]], $this->lines($reversal->id));

        // Posting again or reversing by hand cannot reverse it a second time.
        $this->post(route('double-entry.manual-journal-entries.post', $entry->id));
        $this->assertCount(1, JournalEntry::where('reversal_of_id', $entry->id)->get());
        $this->assertThrows(fn () => app(\Workdo\Account\Services\JournalReversal::class)->reverse($entry->fresh(), ['reference_type' => 'x', 'description' => 'x']), \RuntimeException::class, 'already reversed');
    }

    public function test_cancel_posts_two_compensating_journals_and_only_once(): void
    {
        $this->switchOn();
        $this->draft(now()->subMonth()->endOfMonth()->toDateString(), now()->startOfMonth()->toDateString())->assertSessionHasNoErrors();
        $entry = $this->latestDraft();
        $this->post(route('double-entry.manual-journal-entries.post', $entry->id))->assertSessionHas('success');

        $this->post(route('double-entry.manual-journal-entries.cancel-reversing', $entry->id), ['reason' => 'Wrong amount'])->assertSessionHasNoErrors();
        $cancels = JournalEntry::where('created_by', self::COMPANY)->where('reference_type', ReversingJournals::CANCEL_REFERENCE)->whereIn('reference_id', [$entry->id, JournalEntry::where('reversal_of_id', $entry->id)->value('id')])->get();
        $this->assertCount(2, $cancels);
        // Original + reversal + two compensations net to zero on both accounts.
        $ids = array_merge([$entry->id, JournalEntry::where('reversal_of_id', $entry->id)->value('id')], $cancels->pluck('id')->all());
        foreach ([$this->expense, $this->accrued] as $account) {
            $net = DB::table('journal_entry_items')->whereIn('journal_entry_id', $ids)->where('account_id', $account)->sum(DB::raw('debit_amount - credit_amount'));
            $this->assertEquals(0.0, (float) $net);
        }
        $this->assertNotNull($entry->fresh()->reversing_cancelled_at);
        $this->post(route('double-entry.manual-journal-entries.cancel-reversing', $entry->id), ['reason' => 'again'])->assertSessionHasErrors('reason');
    }

    public function test_refusals_closed_month_switch_and_permission(): void
    {
        // Switch off: a reversal date is refused.
        $this->draft(now()->toDateString(), now()->addMonth()->startOfMonth()->toDateString())->assertSessionHasErrors('reverses_on');
        $this->switchOn();
        // Not after the journal date.
        $this->draft(now()->toDateString(), now()->toDateString())->assertSessionHasErrors('reverses_on');

        // Next month closed at posting time: nothing is posted, the draft stays a draft.
        $this->draft(now()->subMonths(2)->endOfMonth()->toDateString(), now()->subMonth()->startOfMonth()->toDateString())->assertSessionHasNoErrors();
        $entry = $this->latestDraft();
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => '2000-01-01', 'closed_through' => now()->subMonth()->endOfMonth()->toDateString()]);
        session()->forget(['success', 'error']);
        $this->post(route('double-entry.manual-journal-entries.post', $entry->id));
        $this->assertNotNull(session('error'));
        $this->assertSame('draft', $entry->fresh()->status);
        $this->assertSame(0, JournalEntry::where('reversal_of_id', $entry->id)->count());
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);

        // Without the permission.
        $role = DB::table('roles')->where('name', 'company')->value('id');
        $perm = DB::table('permissions')->where('name', ReversingJournals::PERMISSION)->value('id');
        DB::table('role_has_permissions')->where('role_id', $role)->where('permission_id', $perm)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->draft(now()->toDateString(), now()->addMonth()->startOfMonth()->toDateString())->assertSessionHasErrors('reverses_on');
        DB::table('role_has_permissions')->insert(['role_id' => $role, 'permission_id' => $perm]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // A journal without a reversal date posts as before, with no reversal.
        $this->draft(now()->toDateString(), null)->assertSessionHasNoErrors();
        $plain = $this->latestDraft();
        $this->post(route('double-entry.manual-journal-entries.post', $plain->id))->assertSessionHas('success');
        $this->assertSame(0, JournalEntry::where('reversal_of_id', $plain->id)->count());
    }
}
