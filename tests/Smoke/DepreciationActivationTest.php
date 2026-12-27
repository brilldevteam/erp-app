<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use App\Support\ProvisionalFeatures;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Assets\Services\DepreciationPosting;

/**
 * G2 (Shakir #38 activation): per-feature server allow-list, activation checks (register vs ledger, overlap with
 * the ledger's own depreciation), whole-month posting, month reversal and frozen posting inputs.
 * See docs/plans/finance-g2-depreciation-activation-plan.md.
 */
class DepreciationActivationTest extends TestCase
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
        $this->category = DB::table('assets_categories')->insertGetId(['name' => 'G2 Computers '.uniqid(), 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->centre = DB::table('cost_centres')->insertGetId(['code' => 'G2CC'.random_int(100, 999), 'name' => 'G2 Branch', 'is_active' => true,
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->expense = $this->newAccount('5431', '54');
        $this->accumulated = $this->newAccount('1631', '16');
        // 12,000 over 5 years: 200 a month from January 2025.
        $this->asset = $this->newAsset('G2 Laptop', 12000);
    }

    private function login(User $user): User
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);

        return $user;
    }

    private function newAccount(string $like, string $prefix): int
    {
        return DB::table('chart_of_accounts')->insertGetId([
            'account_code' => $prefix.random_int(10000, 99999), 'account_name' => 'G2 '.$prefix.' account',
            'account_type_id' => DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $like)->value('account_type_id'),
            'normal_balance' => $like === '1631' ? 'credit' : 'debit', 'opening_balance' => 0, 'current_balance' => 0, 'is_active' => 1, 'level' => 1,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function newAsset(string $name, float $cost): int
    {
        $id = DB::table('assets')->insertGetId(['name' => $name, 'serial_code' => 'G2-'.uniqid(), 'purchase_date' => '2025-01-01', 'quantity' => 1,
            'unit_price' => $cost, 'purchase_cost' => $cost, 'category_id' => $this->category, 'cost_centre_id' => $this->centre,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('asset_depreciations')->insert(['asset_id' => $id, 'depreciation_method' => 'straight_line', 'useful_life_years' => 5, 'salvage_value' => 0,
            'annual_depreciation' => $cost / 5, 'accumulated_depreciation' => 0, 'book_value' => $cost, 'depreciation_start_date' => '2025-01-01',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** A posted journal with one debit and one credit line. */
    private function journal(string $date, int $debit, int $credit, float $amount, string $description): void
    {
        $id = DB::table('journal_entries')->insertGetId(['journal_number' => 'G2-'.uniqid(), 'journal_date' => $date, 'entry_type' => 'manual', 'reference_type' => 'manual', 'description' => $description,
            'total_debit' => $amount, 'total_credit' => $amount, 'status' => 'posted', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$debit, $amount, 0], [$credit, 0, $amount]] as [$account, $dr, $cr]) {
            DB::table('journal_entry_items')->insert(['journal_entry_id' => $id, 'account_id' => $account, 'description' => $description, 'debit_amount' => $dr, 'credit_amount' => $cr,
                'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function configure(string $start = '2025-01'): void
    {
        $this->put(route('assets.depreciation-posting.accounts', $this->category), ['expense_account_id' => $this->expense, 'accumulated_account_id' => $this->accumulated])->assertSessionHasNoErrors();
        $this->put(route('assets.depreciation-posting.start'), ['start_month' => $start])->assertSessionHasNoErrors();
    }

    private function switchOn(): void
    {
        $this->put(route('assets.depreciation-posting.switch'), ['enabled' => true])->assertSessionMissing('error');
    }

    private function props(string $month = '2025-03'): array
    {
        return $this->get(route('assets.depreciation-posting.index', ['month' => $month]))->assertOk()->viewData('page')['props'];
    }

    private function active(string $month): int
    {
        return DB::table('asset_depreciation_postings')->where('created_by', self::COMPANY)->where('month', $month)->whereNull('reversed_at')->count();
    }

    /** Net of the expense account for the company in a date range, by cost centre. */
    private function expenseNet(string $from, string $to): float
    {
        return (float) DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', self::COMPANY)->where('j.status', 'posted')->whereBetween('j.journal_date', [$from, $to])
            ->where('i.account_id', $this->expense)->where('i.cost_centre_id', $this->centre)
            ->selectRaw('COALESCE(SUM(i.debit_amount) - SUM(i.credit_amount), 0) as net')->value('net');
    }

    public function test_allow_list_unlocks_only_its_own_key(): void
    {
        config(['provisional.finance' => false, 'provisional.allow' => ['depreciation_posting_enabled']]);
        $this->assertTrue(ProvisionalFeatures::keyAllowed('depreciation_posting_enabled'));
        $this->assertFalse(ProvisionalFeatures::allowed()); // the global lock stays closed
        foreach (['journal_approval_enabled', 'inventory_costing_enabled', 'group_translation', 'loan_posting_enabled', 'module_locks_enabled'] as $key) {
            DB::table('settings')->updateOrInsert(['key' => $key, 'created_by' => self::COMPANY], ['value' => 'on']);
            $this->assertFalse(ProvisionalFeatures::on($key, self::COMPANY), $key.' must stay locked');
        }
        $this->put(route('account.journal-entries.approval-setting'), ['enabled' => true])->assertSessionHas('error');

        $this->configure();
        $this->switchOn();
        $this->assertTrue(DepreciationPosting::enabled(self::COMPANY));
        $this->assertFalse($this->props()['locked']);

        // The config file parses the env list itself, so config:cache keeps the array.
        putenv('FINANCE_PROVISIONAL_ALLOW= depreciation_posting_enabled , other_key ,');
        $parsed = (require config_path('provisional.php'))['allow'];
        putenv('FINANCE_PROVISIONAL_ALLOW');
        $this->assertSame(['depreciation_posting_enabled', 'other_key'], $parsed);

        // Empty list and closed lock: nothing opens, and a direct post is refused.
        config(['provisional.allow' => []]);
        $this->assertFalse(DepreciationPosting::enabled(self::COMPANY));
        $this->post(route('assets.depreciation-posting.post'), ['month' => '2025-03'])->assertForbidden();
        $this->assertSame(0, $this->active('2025-03'));
    }

    public function test_switching_on_needs_start_month_and_agreeing_ledger(): void
    {
        config(['provisional.finance' => true]);
        $this->put(route('assets.depreciation-posting.accounts', $this->category), ['expense_account_id' => $this->expense, 'accumulated_account_id' => $this->accumulated]);
        $this->put(route('assets.depreciation-posting.switch'), ['enabled' => true])->assertSessionHas('error', 'Set the first month to post.');

        // A stray 50 on the accumulated account before the start: the register (0) and the ledger (50) differ.
        $this->journal('2024-12-15', $this->expense, $this->accumulated, 50, 'Stray entry');
        $this->put(route('assets.depreciation-posting.start'), ['start_month' => '2025-01']);
        $checks = $this->props()['checks'];
        $row = collect($checks['accounts'])->firstWhere('account_id', $this->accumulated);
        $this->assertSame([0.0, 50.0, -50.0], [(float) $row['register'], (float) $row['ledger'], (float) $row['difference']]);
        $this->assertSame(1, $row['other_entries']['count']);
        $this->assertNotEmpty($checks['blockers']);
        $this->put(route('assets.depreciation-posting.switch'), ['enabled' => true])->assertSessionHas('error');
        $this->assertFalse(DepreciationPosting::enabled(self::COMPANY));

        // An approved adjustment clears it.
        $this->journal('2024-12-20', $this->accumulated, $this->expense, 50, 'Approved adjustment');
        $this->assertSame([], $this->props()['checks']['blockers']);
        $this->switchOn();
        $audit = DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_number', 'Depreciation posting')->orderByDesc('id')->value('new_values');
        $this->assertStringContainsString('2025-01', (string) $audit);
    }

    public function test_depreciation_already_in_the_ledger_blocks_an_overlapping_start(): void
    {
        config(['provisional.finance' => true]);
        $this->configure();
        // A Zoho-style depreciation journal for March 2025 (after the tie-out date, so only the overlap check sees it).
        $this->journal('2025-03-31', $this->expense, $this->accumulated, 200, 'Zoho Journal BJV200 - Deprecation PPE March 2025');
        $checks = $this->props()['checks'];
        $this->assertSame('2025-03', $checks['last_depreciation_month']);
        $this->assertStringContainsString('2025-03', implode(' ', $checks['blockers']));
        $this->put(route('assets.depreciation-posting.switch'), ['enabled' => true])->assertSessionHas('error');

        $this->put(route('assets.depreciation-posting.start'), ['start_month' => '2025-04'])->assertSessionHasNoErrors();
        // The register now holds Jan-Mar (600) at 31 Mar; the ledger holds the Zoho 200: still a difference to settle.
        $row = collect($this->props()['checks']['accounts'])->firstWhere('account_id', $this->accumulated);
        $this->assertSame([600.0, 200.0], [(float) $row['register'], (float) $row['ledger']]);
    }

    public function test_reverse_an_open_month_then_post_it_again(): void
    {
        config(['provisional.finance' => true]);
        $this->configure();
        $this->switchOn();
        $this->post(route('assets.depreciation-posting.post'), ['month' => '2025-03'])->assertSessionHas('success');
        $original = DB::table('asset_depreciation_postings')->where('asset_id', $this->asset)->where('month', '2025-03')->first();
        $this->assertEqualsWithDelta(200, $this->expenseNet('2025-03-01', '2025-03-31'), 0.001);

        $this->post(route('assets.depreciation-posting.reverse'), ['month' => '2025-03'])->assertSessionHasErrors('reason');
        $this->post(route('assets.depreciation-posting.reverse'), ['month' => '2025-03', 'reason' => 'Wrong category accounts'])->assertSessionHas('success');

        $row = DB::table('asset_depreciation_postings')->find($original->id);
        $this->assertNotNull($row->reversed_at);
        $this->assertSame('Wrong category accounts', $row->reversal_reason);
        $reversal = DB::table('journal_entries')->find($row->reversal_journal_id);
        $this->assertSame(['posted', '2025-03-31', (int) $original->journal_entry_id], [$reversal->status, substr((string) $reversal->journal_date, 0, 10), (int) $reversal->reversal_of_id]);
        $this->assertSame('posted', DB::table('journal_entries')->where('id', $original->journal_entry_id)->value('status')); // the original stays
        $lines = DB::table('journal_entry_items')->where('journal_entry_id', $reversal->id)->orderBy('id')->get();
        $this->assertEquals([0.0, 200.0, $this->centre], [(float) $lines[0]->debit_amount, (float) $lines[0]->credit_amount, (int) $lines[0]->cost_centre_id]);
        $this->assertEqualsWithDelta(0, $this->expenseNet('2025-03-01', '2025-03-31'), 0.001); // the month's P&L by cost centre is back to zero
        $this->assertSame(0, $this->active('2025-03'));
        $this->assertSame('ready', collect($this->props()['rows'])->firstWhere('asset_id', $this->asset)['status']);

        // A second reverse finds nothing; posting again makes a new active row beside the reversed one.
        $this->post(route('assets.depreciation-posting.reverse'), ['month' => '2025-03', 'reason' => 'Again'])->assertSessionHas('error', 'Nothing is posted for 2025-03.');
        $this->post(route('assets.depreciation-posting.post'), ['month' => '2025-03'])->assertSessionHas('success');
        $this->assertSame(1, $this->active('2025-03'));
        $this->assertSame(2, DB::table('asset_depreciation_postings')->where('asset_id', $this->asset)->where('month', '2025-03')->count());
        $this->assertEqualsWithDelta(200, $this->expenseNet('2025-03-01', '2025-03-31'), 0.001);
        $this->assertSame(1, DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'depreciation_posting')->where('document_number', '2025-03')
            ->where('action', 'reversed')->count());
    }

    public function test_reverse_a_closed_month_with_a_correcting_journal_and_latest_month_first(): void
    {
        config(['provisional.finance' => true]);
        $this->configure();
        $this->switchOn();
        $this->post(route('assets.depreciation-posting.post'), ['month' => '2025-03']);
        $this->post(route('assets.depreciation-posting.post'), ['month' => '2025-04']);
        $this->post(route('assets.depreciation-posting.reverse'), ['month' => '2025-03', 'reason' => 'Out of order'])
            ->assertSessionHas('error', '2025-04 is also posted for these assets. Reverse the latest month first.');
        $this->post(route('assets.depreciation-posting.reverse'), ['month' => '2025-04', 'reason' => 'Latest first'])->assertSessionHas('success');

        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY], ['closed_from' => '2021-01-01', 'closed_through' => '2025-03-31', 'updated_at' => now()]);
        $this->post(route('assets.depreciation-posting.reverse'), ['month' => '2025-03', 'reason' => 'Closed'])->assertSessionHas('error');
        $this->post(route('assets.depreciation-posting.reverse'), ['month' => '2025-03', 'reason' => 'Closed', 'date' => '2025-03-15'])->assertSessionHas('error');
        $this->assertSame(1, $this->active('2025-03'));
        $this->post(route('assets.depreciation-posting.reverse'), ['month' => '2025-03', 'reason' => 'Closed', 'date' => '2025-04-10'])->assertSessionHas('success');

        $row = DB::table('asset_depreciation_postings')->where('asset_id', $this->asset)->where('month', '2025-03')->first();
        $this->assertSame('2025-04-10', substr((string) DB::table('journal_entries')->where('id', $row->reversal_journal_id)->value('journal_date'), 0, 10));
        $this->assertEqualsWithDelta(200, $this->expenseNet('2025-03-01', '2025-03-31'), 0.001); // the closed month is left as it was
        $this->assertSame('closed_month', collect($this->props('2025-03')['rows'])->firstWhere('asset_id', $this->asset)['status']);
    }

    public function test_a_month_posts_whole_or_not_at_all(): void
    {
        config(['provisional.finance' => true]);
        $second = $this->newAsset('G2 Printer', 6000); // 100 a month
        $this->configure();
        $this->switchOn();
        JournalEntryItem::creating(function ($item) {
            if ((float) $item->debit_amount === 100.0) {
                throw new \RuntimeException('G2 simulated failure');
            }
        });
        try {
            app(DepreciationPosting::class)->post('2025-03');
            $this->fail('The failure should stop the month.');
        } catch (\RuntimeException $e) {
            $this->assertSame('G2 simulated failure', $e->getMessage());
        }
        $this->assertSame(0, DB::table('asset_depreciation_postings')->whereIn('asset_id', [$this->asset, $second])->count());
        $this->assertSame(0, DB::table('journal_entries')->where('created_by', self::COMPANY)->where('reference_type', 'asset_depreciation')->whereIn('reference_id', [$this->asset, $second])->count());
    }

    public function test_posted_inputs_are_frozen_until_reversed(): void
    {
        config(['provisional.finance' => true]);
        $this->configure();
        $this->switchOn();
        $this->post(route('assets.depreciation-posting.post'), ['month' => '2025-03']);
        $asset = DB::table('assets')->find($this->asset);
        $payload = ['name' => $asset->name, 'purchase_date' => '2025-01-01', 'serial_code' => $asset->serial_code, 'quantity' => 1, 'unit_price' => 12000,
            'purchase_cost' => 12000, 'category_id' => $this->category, 'cost_centre_id' => $this->centre,
            'supported_date' => null, 'warranty_period' => null, 'description' => null, 'image' => null, 'location_id' => null, 'vendor_id' => null, 'purchase_voucher_no' => null];

        $this->put(route('assets.assets.update', $this->asset), ['purchase_cost' => 15000] + $payload)->assertSessionHas('error');
        $this->assertEquals(12000, (float) DB::table('assets')->where('id', $this->asset)->value('purchase_cost'));
        $this->put(route('assets.assets.update', $this->asset), ['name' => 'G2 Laptop renamed'] + $payload)->assertSessionHas('success'); // other fields may change
        $schedule = (int) DB::table('asset_depreciations')->where('asset_id', $this->asset)->value('id');
        $this->put(route('assets.asset-depreciation.update', $schedule), ['asset_id' => $this->asset, 'depreciation_method' => 'straight_line', 'useful_life_years' => 3,
            'salvage_value' => 0, 'depreciation_start_date' => '2025-01-01'])->assertSessionHas('error');
        $this->post(route('assets.asset-depreciation.store'), ['asset_id' => $this->asset, 'depreciation_method' => 'straight_line', 'useful_life_years' => 3,
            'salvage_value' => 0, 'depreciation_start_date' => '2025-01-01'])->assertSessionHasErrors('asset_id');
        $this->delete(route('assets.asset-depreciation.destroy', $schedule))->assertSessionHas('error');
        $this->delete(route('assets.assets.destroy', $this->asset))->assertSessionHas('error');
        $this->assertNotNull(DB::table('assets')->find($this->asset));
        // The first month to post is frozen too.
        $this->put(route('assets.depreciation-posting.start'), ['start_month' => '2024-12'])->assertSessionHasErrors('start_month');

        $this->post(route('assets.depreciation-posting.reverse'), ['month' => '2025-03', 'reason' => 'Cost was wrong']);
        $this->put(route('assets.assets.update', $this->asset), ['purchase_cost' => 15000] + $payload)->assertSessionHas('success');
        $this->delete(route('assets.assets.destroy', $this->asset))->assertSessionHas('error'); // history stays: never deleted
    }

    public function test_reverse_permission_account_types_isolation_and_excel_parity(): void
    {
        config(['provisional.finance' => true]);
        $this->put(route('assets.depreciation-posting.accounts', $this->category), ['expense_account_id' => $this->accumulated, 'accumulated_account_id' => $this->expense])
            ->assertSessionHasErrors('expense_account_id');
        $this->configure();
        $this->switchOn();
        $this->post(route('assets.depreciation-posting.post'), ['month' => '2025-03']);

        // Excel shows the same numbers as the page.
        $checks = $this->props()['checks'];
        $response = $this->get(route('assets.depreciation-posting.checks.export'))->assertOk();
        $file = $response->baseResponse->getFile()->getPathname();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet()->toArray();
        $row = collect($checks['accounts'])->firstWhere('account_id', $this->accumulated);
        $line = collect($sheet)->first(fn ($r) => ($r[0] ?? null) === $row['account']);
        $this->assertNotNull($line);
        $this->assertEquals([$row['register'], $row['ledger'], $row['difference']], [(float) $line[4], (float) $line[5], (float) $line[6]]);
        $this->assertSame('2025-01', collect($sheet)->first(fn ($r) => ($r[0] ?? null) === 'First month to post')[1]);

        // Another company sees none of this company's accounts and cannot reverse its months.
        $other = User::findOrFail((int) DB::table('users')->where('type', 'company')->where('id', '!=', self::COMPANY)->whereNotNull('id')->value('id'));
        $this->login($other);
        $this->assertNull(collect(app(DepreciationPosting::class)->checks()['accounts'])->firstWhere('account_id', $this->accumulated));
        $this->login(User::findOrFail(self::COMPANY));

        // Staff who may post but not reverse.
        $id = DB::table('users')->insertGetId(['name' => 'G2 Staff', 'email' => 'g2-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff',
            'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo(['post-asset-depreciation']);
        $this->login($staff->fresh());
        $this->assertFalse($this->props()['canReverse']);
        $this->post(route('assets.depreciation-posting.reverse'), ['month' => '2025-03', 'reason' => 'No right'])->assertForbidden();
        $this->assertSame(1, $this->active('2025-03'));
    }
}
