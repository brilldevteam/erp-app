<?php

namespace Tests\Smoke;

use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\Account\Models\JournalEntry;
use Workdo\DoubleEntry\Services\EclProvisionDrafts;
use Workdo\DoubleEntry\Services\ExpectedCreditLoss;

/** Finance phase 2, D2b: expected credit loss provision as a draft journal, refused at posting when stale. */
class EclProvisionDraftTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private int $expense;
    private int $allowance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(User::findOrFail(self::COMPANY));
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        DB::table('settings')->where('created_by', self::COMPANY)->where('key', 'journal_approval_enabled')->delete();
        $byCategory = fn (string $category, string $order) => (int) DB::table('chart_of_accounts')->where('chart_of_accounts.created_by', self::COMPANY)
            ->join('account_types', 'account_types.id', '=', 'chart_of_accounts.account_type_id')
            ->join('account_categories', 'account_categories.id', '=', 'account_types.category_id')
            ->where('account_categories.type', $category)->where('chart_of_accounts.account_code', '!=', '1100')
            ->orderBy('chart_of_accounts.account_code', $order)->value('chart_of_accounts.id');
        $this->expense = $byCategory('expenses', 'asc');
        $this->allowance = $byCategory('assets', 'desc');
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

    private function switchOn(?float $rate = 1): void
    {
        setSetting(ExpectedCreditLoss::ENABLED, 'on', self::COMPANY);
        foreach (ExpectedCreditLoss::BUCKETS as $bucket) {
            setSetting(ExpectedCreditLoss::RATE_PREFIX.$bucket, $rate === null ? '' : (string) $rate, self::COMPANY);
        }
        setSetting(EclProvisionDrafts::ENABLED, 'on', self::COMPANY);
        setSetting(EclProvisionDrafts::EXPENSE, (string) $this->expense, self::COMPANY);
        setSetting(EclProvisionDrafts::ALLOWANCE, (string) $this->allowance, self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
    }

    private function figures(): array
    {
        return app(EclProvisionDrafts::class)->figures(self::COMPANY, now()->toDateString());
    }

    private function create()
    {
        session()->forget(['success', 'error', 'errors']);

        return $this->post(route('double-entry.ecl.drafts.store'), ['draft_date' => now()->toDateString()]);
    }

    private function pending(): ?JournalEntry
    {
        return JournalEntry::where('created_by', self::COMPANY)->where('reference_type', EclProvisionDrafts::REFERENCE)->where('status', 'draft')->latest('id')->first();
    }

    /** An open posted invoice, not yet due, of the given amount. */
    private function openInvoice(float $amount): void
    {
        DB::table('sales_invoices')->insert([
            'invoice_number' => 'D2B-ECL-'.uniqid(), 'invoice_date' => now()->toDateString(), 'due_date' => now()->addMonth()->toDateString(),
            'customer_id' => (int) DB::table('customers')->where('created_by', self::COMPANY)->value('user_id'),
            'total_amount' => $amount, 'paid_amount' => 0, 'balance_amount' => $amount, 'status' => 'posted', 'exchange_rate' => 1,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_draft_is_the_provision_minus_posted_allowance_and_only_one_waits(): void
    {
        $this->switchOn();
        $this->openInvoice(1000);
        $figures = $this->figures();
        $this->assertNotEquals(0.0, $figures['adjustment']);
        $this->assertEquals(round($figures['target'] - $figures['allowance'], 2), $figures['adjustment']);

        $this->create()->assertSessionHasNoErrors();
        $draft = $this->pending();
        $amount = abs($figures['adjustment']);
        $lines = DB::table('journal_entry_items')->where('journal_entry_id', $draft->id)->get()->keyBy('account_id');
        [$debit, $credit] = $figures['adjustment'] > 0 ? [$this->expense, $this->allowance] : [$this->allowance, $this->expense];
        $this->assertEquals([$amount, 0.0, 0.0, $amount], [(float) $lines[$debit]->debit_amount, (float) $lines[$debit]->credit_amount, (float) $lines[$credit]->debit_amount, (float) $lines[$credit]->credit_amount]);
        $this->assertSame(['manual', 'draft'], [$draft->entry_type, $draft->status]);

        $this->create()->assertSessionHasErrors('draft_date');
        $this->assertSame(1, JournalEntry::where('created_by', self::COMPANY)->where('reference_type', EclProvisionDrafts::REFERENCE)->count());

        // Editing is refused: the draft is made again from the figures instead.
        $this->put(route('double-entry.manual-journal-entries.update', $draft->id), [
            'journal_date' => now()->toDateString(), 'description' => 'edited',
            'items' => [['account_id' => $debit, 'debit_amount' => 1, 'credit_amount' => 0], ['account_id' => $credit, 'debit_amount' => 0, 'credit_amount' => 1]],
        ]);
        $this->assertEquals($amount, (float) $draft->fresh()->total_debit);
        $this->assertSame(EclProvisionDrafts::REFERENCE, $draft->fresh()->reference_type);
    }

    public function test_stale_draft_is_refused_and_a_fresh_one_posts_then_nothing_is_left(): void
    {
        $this->switchOn();
        $this->create()->assertSessionHasNoErrors();
        $stale = $this->pending();

        $this->openInvoice(1000); // 1% of 1000 = 10 more provision
        session()->forget(['success', 'error']);
        $this->post(route('double-entry.manual-journal-entries.post', $stale->id));
        $this->assertStringContainsString('changed since this provision draft', (string) session('error'));
        $this->assertSame('draft', $stale->fresh()->status);

        $this->delete(route('double-entry.manual-journal-entries.destroy', $stale->id));
        $this->assertNull($this->pending());
        $this->create()->assertSessionHasNoErrors();
        $fresh = $this->pending();
        session()->forget(['success', 'error']);
        $this->post(route('double-entry.manual-journal-entries.post', $fresh->id))->assertSessionHas('success');
        $this->assertSame('posted', $fresh->fresh()->status);

        $this->assertEquals(0.0, $this->figures()['adjustment']);
        $this->create()->assertSessionHasErrors('draft_date');
    }

    public function test_unknown_rate_switches_and_permission_refuse(): void
    {
        $this->switchOn(null);
        $this->openInvoice(500);
        $this->create()->assertSessionHasErrors('draft_date');
        $this->assertNull($this->pending());

        $this->switchOn();
        setSetting(EclProvisionDrafts::ENABLED, 'off', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $this->create()->assertSessionHasErrors('draft_date');

        $this->switchOn();
        $role = DB::table('roles')->where('name', 'company')->value('id');
        $perm = DB::table('permissions')->where('name', EclProvisionDrafts::PERMISSION)->value('id');
        DB::table('role_has_permissions')->where('role_id', $role)->where('permission_id', $perm)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->create()->assertForbidden();
        DB::table('role_has_permissions')->insert(['role_id' => $role, 'permission_id' => $perm]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Settings: the allowance must be an asset account, the expense an expense account; changes are audited.
        $this->put(route('double-entry.ecl.draft-settings'), ['enabled' => true, 'expense_account_id' => $this->allowance, 'allowance_account_id' => $this->allowance])->assertSessionHasErrors('expense_account_id');
        $this->put(route('double-entry.ecl.draft-settings'), ['enabled' => true, 'expense_account_id' => $this->expense, 'allowance_account_id' => $this->expense])->assertSessionHasErrors('allowance_account_id');
        $this->put(route('double-entry.ecl.draft-settings'), ['enabled' => false, 'expense_account_id' => $this->expense, 'allowance_account_id' => $this->allowance])->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('audit_logs')->where('company_id', self::COMPANY)->where('new_values', 'like', '%'.EclProvisionDrafts::ENABLED.'%')->exists());
    }
}
