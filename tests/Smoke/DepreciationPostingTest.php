<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Finance phase 2 stage C5 (Shakir #38, PROVISIONAL): monthly depreciation journals.
 * See docs/plans/finance-phase-2-controls-plan.md.
 */
class DepreciationPostingTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    private int $category;

    private int $asset;

    private int $centre;

    private int $expense;

    private int $accumulated;

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(User::findOrFail(self::COMPANY));
        $this->category = DB::table('assets_categories')->insertGetId(['name' => 'C5 Computers '.uniqid(), 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->centre = DB::table('cost_centres')->insertGetId(['code' => 'C5CC'.random_int(100, 999), 'name' => 'C5 Branch', 'is_active' => true,
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        // 12,000 over 5 years, no salvage: 200 a month, from January 2025.
        $this->asset = DB::table('assets')->insertGetId(['name' => 'C5 Laptop', 'serial_code' => 'C5-'.uniqid(), 'purchase_date' => '2025-01-01', 'quantity' => 1,
            'unit_price' => 12000, 'purchase_cost' => 12000, 'category_id' => $this->category, 'cost_centre_id' => $this->centre,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        // Fresh accounts, so the activation tie-out (G2) starts at zero on both sides.
        $copy = fn (string $code, string $prefix) => DB::table('chart_of_accounts')->insertGetId([
            'account_code' => $prefix.random_int(10000, 99999), 'account_name' => 'C5 '.$prefix.' account',
            'account_type_id' => DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $code)->value('account_type_id'),
            'normal_balance' => $code === '1631' ? 'credit' : 'debit', 'opening_balance' => 0, 'current_balance' => 0, 'is_active' => 1, 'level' => 1,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->expense = $copy('5431', '54');
        $this->accumulated = $copy('1631', '16');
        DB::table('asset_depreciations')->insert(['asset_id' => $this->asset, 'depreciation_method' => 'straight_line', 'useful_life_years' => 5, 'salvage_value' => 0,
            'annual_depreciation' => 2400, 'accumulated_depreciation' => 0, 'book_value' => 12000, 'depreciation_start_date' => '2025-01-01',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function login(User $user): User
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);

        return $user;
    }

    private function account(string $code): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $code)->value('id');
    }

    private function row(string $month): array
    {
        $rows = $this->get(route('assets.depreciation-posting.index', ['month' => $month]))->assertOk()->viewData('page')['props']['rows'];

        return collect($rows)->firstWhere('asset_id', $this->asset);
    }

    private function ready(): void
    {
        config(['provisional.finance' => true]);
        $this->put(route('assets.depreciation-posting.accounts', $this->category), ['expense_account_id' => $this->expense, 'accumulated_account_id' => $this->accumulated])
            ->assertSessionHasNoErrors();
        // From January 2025: the register holds nothing before it, so the tie-out agrees (G2 blocks switching on otherwise).
        $this->put(route('assets.depreciation-posting.start'), ['start_month' => '2025-01'])->assertSessionHasNoErrors();
        $this->put(route('assets.depreciation-posting.switch'), ['enabled' => true])->assertSessionHasNoErrors()->assertSessionMissing('error');
    }

    public function test_locked_server_refuses_switching_on_and_posting(): void
    {
        config(['provisional.finance' => false]);
        $this->put(route('assets.depreciation-posting.switch'), ['enabled' => true])->assertSessionHas('error');
        DB::table('settings')->updateOrInsert(['key' => 'depreciation_posting_enabled', 'created_by' => self::COMPANY], ['value' => 'on']);
        $this->post(route('assets.depreciation-posting.post'), ['month' => '2025-03'])->assertForbidden();
        $this->assertSame(0, DB::table('asset_depreciation_postings')->where('asset_id', $this->asset)->count());
    }

    public function test_statuses_before_everything_is_set(): void
    {
        config(['provisional.finance' => true]);
        $this->assertSame('missing_accounts', $this->row('2025-03')['status']);
        $this->assertEquals(200.0, $this->row('2025-03')['amount']);
        $this->put(route('assets.depreciation-posting.accounts', $this->category), ['expense_account_id' => $this->expense, 'accumulated_account_id' => $this->accumulated]);
        $this->assertSame('before_start', $this->row('2025-03')['status']); // no first month yet
        $this->put(route('assets.depreciation-posting.start'), ['start_month' => '2025-03']);
        $this->assertSame('before_start', $this->row('2025-02')['status']);
        $this->assertSame('ready', $this->row('2025-03')['status']);
        $this->assertSame('future', $this->row(now()->addMonths(2)->format('Y-m'))['status']);
        $this->assertSame('nothing_due', $this->row('2024-12')['status']); // before the depreciation starts
    }

    public function test_post_creates_balanced_journal_with_cost_centre_once(): void
    {
        $this->ready();
        $expenseBefore = (float) DB::table('chart_of_accounts')->where('id', $this->expense)->value('current_balance');
        $this->post(route('assets.depreciation-posting.post'), ['month' => '2025-03'])->assertSessionHas('success');

        $posting = DB::table('asset_depreciation_postings')->where('asset_id', $this->asset)->where('month', '2025-03')->first();
        $this->assertNotNull($posting);
        $this->assertEquals(200.0, (float) $posting->amount);
        $journal = DB::table('journal_entries')->find($posting->journal_entry_id);
        $this->assertSame(['posted', 'automatic', 'asset_depreciation', '2025-03-31'], [$journal->status, $journal->entry_type, $journal->reference_type, substr((string) $journal->journal_date, 0, 10)]);
        $lines = DB::table('journal_entry_items')->where('journal_entry_id', $journal->id)->orderBy('id')->get();
        $this->assertSame([$this->expense, $this->accumulated], $lines->pluck('account_id')->map(fn ($v) => (int) $v)->all());
        $this->assertEquals([200.0, 0.0], [(float) $lines[0]->debit_amount, (float) $lines[0]->credit_amount]);
        $this->assertEquals([0.0, 200.0], [(float) $lines[1]->debit_amount, (float) $lines[1]->credit_amount]);
        $this->assertSame($this->centre, (int) $lines[0]->cost_centre_id);
        $this->assertEqualsWithDelta($expenseBefore + 200, (float) DB::table('chart_of_accounts')->where('id', $this->expense)->value('current_balance'), 0.001);
        $this->assertSame('posted', $this->row('2025-03')['status']);

        // Twice: nothing more.
        $this->post(route('assets.depreciation-posting.post'), ['month' => '2025-03'])->assertSessionHas('success', 'Nothing was ready to post for this month.');
        $this->assertSame(1, DB::table('asset_depreciation_postings')->where('asset_id', $this->asset)->where('month', '2025-03')->count());
        // G2: the row keeps the inputs it was posted with.
        $this->assertSame([12000.0, $this->category, $this->centre, $this->expense, $this->accumulated],
            [(float) $posting->cost, (int) $posting->category_id, (int) $posting->cost_centre_id, (int) $posting->expense_account_id, (int) $posting->accumulated_account_id]);
        $this->assertNotNull($posting->depreciation_id);
        $this->assertSame(1, DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'depreciation_posting')->where('document_number', '2025-03')->count());

        // The first month cannot move after a posted month.
        $this->put(route('assets.depreciation-posting.start'), ['start_month' => '2025-05'])->assertSessionHasErrors('start_month');
    }

    public function test_closed_month_and_disposed_asset_are_not_posted(): void
    {
        $this->ready();
        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY], ['closed_from' => '2021-01-01', 'closed_through' => '2025-03-31', 'updated_at' => now()]);
        $this->assertSame('closed_month', $this->row('2025-03')['status']);
        $this->post(route('assets.depreciation-posting.post'), ['month' => '2025-03']);
        $this->assertSame(0, DB::table('asset_depreciation_postings')->where('asset_id', $this->asset)->count());

        DB::table('asset_disposals')->insert(['asset_id' => $this->asset, 'active_asset_id' => $this->asset, 'disposal_date' => '2025-04-15', 'disposal_type' => 'scrapped',
            'proceeds' => 0, 'reason' => 'C5 test', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('ready', $this->row('2025-04')['status']); // disposed during April: April still depreciates
        $this->assertSame('disposed', $this->row('2025-05')['status']);
    }

    public function test_accounts_validation_permission_and_isolation(): void
    {
        $other = (int) DB::table('users')->where('type', 'company')->where('id', '!=', self::COMPANY)->value('id');
        $foreignAccount = (int) DB::table('chart_of_accounts')->where('created_by', $other)->value('id');
        $this->put(route('assets.depreciation-posting.accounts', $this->category), ['expense_account_id' => $foreignAccount, 'accumulated_account_id' => $this->account('1631')])
            ->assertSessionHasErrors('expense_account_id');
        $this->put(route('assets.depreciation-posting.accounts', $this->category), ['expense_account_id' => $this->account('1631'), 'accumulated_account_id' => $this->account('1631')])
            ->assertSessionHasErrors('accumulated_account_id');
        // Cash and bank accounts are neither offered nor accepted.
        $cash = $this->account('1000');
        $offered = array_column($this->get(route('assets.depreciation-posting.index'))->viewData('page')['props']['accounts'], 'id');
        $this->assertNotContains($cash, $offered);
        $this->assertContains($this->account('5431'), $offered);
        $this->put(route('assets.depreciation-posting.accounts', $this->category), ['expense_account_id' => $this->account('5431'), 'accumulated_account_id' => $cash])
            ->assertSessionHasErrors('accumulated_account_id');
        $foreignCategory = DB::table('assets_categories')->insertGetId(['name' => 'C5 Foreign', 'creator_id' => $other, 'created_by' => $other, 'created_at' => now(), 'updated_at' => now()]);
        $this->put(route('assets.depreciation-posting.accounts', $foreignCategory), ['expense_account_id' => null, 'accumulated_account_id' => null])->assertNotFound();

        $id = DB::table('users')->insertGetId(['name' => 'C5 Staff', 'email' => 'c5-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff',
            'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo(['manage-assets']);
        $this->login($staff->fresh());
        $this->get(route('assets.depreciation-posting.index'))->assertForbidden();
        $this->post(route('assets.depreciation-posting.post'), ['month' => '2025-03'])->assertForbidden();
    }
}
