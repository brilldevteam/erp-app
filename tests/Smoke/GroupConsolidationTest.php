<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;
use Workdo\DoubleEntry\Models\GroupReportingGrant;
use Workdo\DoubleEntry\Services\GroupConsolidation;
use Workdo\DoubleEntry\Services\GroupReporting;
use Workdo\DoubleEntry\Services\GroupTranslation;

/**
 * Finance phase 2 E2c (PROVISIONAL, Shakir #8 part 2): group adjustments, ownership and the group period lock.
 * See docs/plans/finance-phase-2-postings-plan.md sections 16 and 16.11. Nothing here posts in any company's books.
 */
class GroupConsolidationTest extends TestCase
{
    use DatabaseTransactions;

    private const HOME = 664;      // Brill, QAR
    private const SISTER = 4;      // QAR
    private const USD = 148;       // NABCO, USD

    protected function tearDown(): void
    {
        foreach ([self::HOME, self::SISTER, self::USD] as $company) {
            Cache::forget('company_settings_'.$company);
        }
        parent::tearDown();
    }

    private function login(User|int $user): void
    {
        $user = $user instanceof User ? $user : User::findOrFail($user);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function grant(int $grantor): void
    {
        $this->login($grantor);
        setSetting(GroupReporting::ENABLED, 'on', $grantor);
        Cache::forget('company_settings_'.$grantor);
        $u = User::findOrFail(self::HOME);
        $this->post(route('double-entry.group-reporting.grants.store'), ['email' => $u->email, 'company_name' => $u->name])->assertSessionHasNoErrors();
    }

    /** Sister and USD grant home; home selects both and switches translation on. Ends logged in as home. */
    private function group(bool $on = true): void
    {
        $this->grant(self::SISTER);
        $this->grant(self::USD);
        $this->login(self::HOME);
        setSetting(GroupReporting::ENABLED, 'on', self::HOME);
        Cache::forget('company_settings_'.self::HOME);
        $this->put(route('double-entry.group-reporting.companies'), ['companies' => [self::HOME, self::SISTER, self::USD]])->assertSessionHasNoErrors();
        if ($on) {
            $this->put(route('double-entry.group-reporting.translation.settings'), ['enabled' => true, 'cta_account_id' => null])->assertSessionHasNoErrors();
        }
    }

    private function staff(array $extra = ['approve-group-adjustments']): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'E2c Staff', 'email' => 'e2c-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff',
            'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::HOME, 'created_by' => self::HOME, 'created_at' => now(), 'updated_at' => now()]);
        $user = User::findOrFail($id);
        $user->givePermissionTo(array_merge(['manage-double-entry-reports', 'manage-group-reporting', 'manage-group-adjustments'], $extra));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function account(int $company, string $category, int $skip = 0): int
    {
        return (int) DB::table('chart_of_accounts as a')->join('account_types as t', 't.id', '=', 'a.account_type_id')->join('account_categories as k', 'k.id', '=', 't.category_id')
            ->where('a.created_by', $company)->where('k.type', $category)
            ->whereNotIn('a.id', DB::table('chart_of_accounts')->whereNotNull('parent_account_id')->select('parent_account_id'))
            ->orderBy('a.account_code')->skip($skip)->value('a.id');
    }

    private function store(array $lines, string $from = '2031-01-01', string $to = '2031-01-31', bool $carry = false, string $ref = 'ADJ'): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('double-entry.group-reporting.consolidation.adjustments.store'),
            ['period_from' => $from, 'period_to' => $to, 'reason' => 'E2c test adjustment', 'reference' => $ref, 'carry_forward' => $carry, 'lines' => $lines]);
    }

    private function lastAdjustment(): object
    {
        return DB::table('group_adjustments')->where('created_by', self::HOME)->orderByDesc('id')->first();
    }

    private function pair(float $amount, ?int $member = null): array
    {
        return [
            ['group_account_id' => $this->account(self::HOME, 'assets'), 'member_company_id' => $member, 'debit' => $amount, 'credit' => 0],
            ['group_account_id' => $this->account(self::HOME, 'liabilities'), 'member_company_id' => $member, 'debit' => 0, 'credit' => $amount],
        ];
    }

    public function test_switch_and_permissions(): void
    {
        $this->group(false);
        $this->get(route('double-entry.group-reporting.consolidation'))->assertSessionHasErrors('enabled');
        $this->store($this->pair(10))->assertSessionHasErrors('enabled');
        $this->put(route('double-entry.group-reporting.translation.settings'), ['enabled' => true, 'cta_account_id' => null])->assertSessionHasNoErrors();
        $this->get(route('double-entry.group-reporting.consolidation'))->assertOk();

        $plain = $this->staff([]);
        DB::table('model_has_permissions')->where('model_id', $plain->id)->whereIn('permission_id', DB::table('permissions')->where('name', 'manage-group-adjustments')->pluck('id'))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($plain->fresh());
        $this->store($this->pair(10))->assertForbidden();
        $this->post(route('double-entry.group-reporting.consolidation.lock'), ['closed_through' => '2031-01-31', 'reason' => 'x reason'])->assertForbidden();
        $this->post(route('double-entry.group-reporting.consolidation.ownership'), ['member_company_id' => self::SISTER, 'percent' => 100, 'effective_from' => '2031-01-01', 'evidence' => 'x evidence'])->assertForbidden();
    }

    public function test_adjustments_balance_and_need_a_second_user(): void
    {
        $journals = DB::table('journal_entries')->count();
        $this->group();
        $foreign = $this->account(self::SISTER, 'assets');
        $this->store([$this->pair(10)[0]])->assertSessionHasErrors('lines');                                          // one line
        $this->store([$this->pair(10)[0], ['group_account_id' => $this->account(self::HOME, 'liabilities'), 'debit' => 0, 'credit' => 9.99]])->assertSessionHasErrors('lines');   // unbalanced
        $this->store([['group_account_id' => $foreign, 'debit' => 5, 'credit' => 0], $this->pair(5)[1]])->assertSessionHasErrors('lines');                                  // other company's account
        $this->store($this->pair(5, 999999))->assertSessionHasErrors('lines');                                         // not a member
        $this->store([['group_account_id' => $this->account(self::HOME, 'assets'), 'debit' => 5, 'credit' => 5], $this->pair(5)[1]])->assertSessionHasErrors('lines');   // both sides
        $this->store($this->pair(12.34, self::SISTER))->assertSessionHasNoErrors();
        $adj = $this->lastAdjustment();
        $this->assertSame('draft', $adj->status);

        $this->post(route('double-entry.group-reporting.consolidation.adjustments.post', $adj->id))->assertSessionHasErrors('adjustment');   // own entry
        $this->login($this->staff([]));
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.post', $adj->id))->assertForbidden();                    // no approval right
        $this->login($this->staff());
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.post', $adj->id))->assertSessionHasNoErrors();
        $this->assertSame('posted', $this->lastAdjustment()->status);
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.discard', $adj->id))->assertSessionHasErrors('adjustment');
        $this->assertSame($journals, DB::table('journal_entries')->count(), 'Group adjustments must not create journals.');
        $this->assertSame(['approved', 'created'], DB::table('audit_logs')->where('company_id', self::HOME)->where('document_type', 'group_adjustment')
            ->where('document_id', $adj->id)->pluck('action')->sort()->values()->all());
    }

    public function test_cancel_adds_one_compensating_entry_counted_once(): void
    {
        $this->group();
        $this->store($this->pair(100), '2031-01-01', '2031-01-31')->assertSessionHasNoErrors();
        $id = $this->lastAdjustment()->id;
        $approver = $this->staff();
        $this->login($approver);
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.post', $id))->assertSessionHasNoErrors();
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.cancel', $id), ['period_from' => '2030-12-01', 'period_to' => '2030-12-31', 'reason' => 'too early'])
            ->assertSessionHasErrors('period_to');                                                                            // before the original
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.cancel', $id), ['period_from' => '2031-01-01', 'period_to' => '2031-01-31', 'reason' => 'Entered twice'])
            ->assertSessionHasNoErrors();
        $comp = $this->lastAdjustment();
        $this->assertSame('cancellation', $comp->kind);
        $this->assertSame('posted', $comp->status);
        $this->assertSame((int) $id, (int) $comp->cancels_id);
        $this->assertSame('cancelled', DB::table('group_adjustments')->where('id', $id)->value('status'));
        $lines = app(GroupConsolidation::class)->effectiveLines(self::HOME, '2031-01-01', '2031-01-31');
        $this->assertCount(4, $lines);                                                                                         // original and compensation both counted
        $this->assertEquals(0.0, round(collect($lines)->where('group_account_id', $this->account(self::HOME, 'assets'))->sum('net'), 2));
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.cancel', $comp->id), ['period_from' => '2031-01-01', 'period_to' => '2031-01-31', 'reason' => 'again'])
            ->assertSessionHasErrors('adjustment');                                                                           // cancelling entry is final
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.cancel', $id), ['period_from' => '2031-01-01', 'period_to' => '2031-01-31', 'reason' => 'again'])
            ->assertSessionHasErrors('adjustment');                                                                           // already cancelled
    }

    public function test_later_periods_take_whole_entries_and_stay_balanced(): void
    {
        $this->group();
        $approver = $this->staff();
        $asset = $this->account(self::HOME, 'assets');
        $revenue = $this->account(self::HOME, 'revenue');
        $mixed = [['group_account_id' => $asset, 'debit' => 50, 'credit' => 0], ['group_account_id' => $revenue, 'debit' => 0, 'credit' => 50]];
        $post = function () use ($approver) {
            $id = $this->lastAdjustment()->id;
            $this->login($approver);
            $this->post(route('double-entry.group-reporting.consolidation.adjustments.post', $id))->assertSessionHasNoErrors();
            $this->login(self::HOME);
        };
        $this->store($mixed, '2031-01-01', '2031-01-31', true, 'CARRY')->assertSessionHasNoErrors();
        $post();
        $this->store($mixed, '2031-01-01', '2031-01-31', false, 'ONCE')->assertSessionHasNoErrors();
        $post();
        $svc = app(GroupConsolidation::class);
        $jan = collect($svc->effectiveLines(self::HOME, '2031-01-01', '2031-01-31'));
        $this->assertCount(4, $jan);
        $this->assertFalse($jan->contains('earlier_pl', true));
        foreach ([['2031-02-01', '2031-02-28'], ['2031-03-01', '2031-03-31']] as [$from, $to]) {
            $later = collect($svc->effectiveLines(self::HOME, $from, $to));
            $this->assertCount(2, $later, 'Only the carried entry counts later, as a whole.');
            $this->assertEquals(0.0, round($later->sum('net'), 2), 'Still balanced.');
            $this->assertTrue($later->firstWhere('group_account_id', $revenue)['earlier_pl'], 'Its income line moves into retained earnings.');
            $this->assertFalse($later->firstWhere('group_account_id', $asset)['earlier_pl']);
        }
    }

    public function test_group_period_lock(): void
    {
        $this->group();
        $this->store($this->pair(10))->assertSessionHasNoErrors();
        $draft = $this->lastAdjustment()->id;
        $lock = fn (string $date) => $this->post(route('double-entry.group-reporting.consolidation.lock'), ['closed_through' => $date, 'reason' => 'Month end']);
        $lock('2031-01-31')->assertSessionHasErrors('closed_through');                                                       // a draft waits in the range
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.discard', $draft))->assertSessionHasNoErrors();
        $lock('2031-01-31')->assertSessionHasNoErrors();
        $lock('2031-01-15')->assertSessionHasErrors('closed_through');                                                       // must move forward
        $this->store($this->pair(10))->assertSessionHasErrors('date');
        // Short or non-standard date forms are refused, so the string comparison against the lock cannot be bypassed.
        $this->store($this->pair(10), '2031-1-5', '2031-1-5')->assertSessionHasErrors(['period_from', 'period_to']);
        $this->post(route('double-entry.group-reporting.consolidation.ownership'), ['member_company_id' => self::SISTER, 'percent' => 100, 'effective_from' => '2031-1-5', 'evidence' => 'Share register'])
            ->assertSessionHasErrors('effective_from');
        $this->post(route('double-entry.group-reporting.consolidation.proposals'), ['member_company_id' => self::SISTER, 'kind' => 'elimination_balance', 'period_from' => '2031-1-1', 'period_to' => '2031-1-31'])
            ->assertSessionHasErrors(['period_from', 'period_to']);
        $lock('2031-3-1')->assertSessionHasErrors('closed_through');
        // The service normalises too: a short form reaching it directly is still inside the lock.
        try {
            app(GroupConsolidation::class)->assertOpen(self::HOME, '2031-1-5');
            $this->fail('A short-form date inside the lock must be refused.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertTrue(true);
        }
        $this->post(route('double-entry.group-reporting.consolidation.ownership'), ['member_company_id' => self::SISTER, 'percent' => 100, 'effective_from' => '2031-01-01', 'evidence' => 'Share register'])
            ->assertSessionHasErrors('date');
        $this->post(route('double-entry.group-reporting.translation.closes.store', self::SISTER), ['period_from' => '2031-01-01', 'period_to' => '2031-01-31'])
            ->assertSessionHasErrors('close');
        $this->store($this->pair(10), '2031-02-01', '2031-02-28')->assertSessionHasNoErrors();                                 // open period still works
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.discard', $this->lastAdjustment()->id))->assertSessionHasNoErrors();

        $lock('2031-02-28')->assertSessionHasNoErrors();
        $svc = app(GroupConsolidation::class);
        $this->post(route('double-entry.group-reporting.consolidation.lock.reopen'), ['reason' => 'Late invoice'])->assertSessionHasNoErrors();
        $this->assertSame('2031-01-31', $svc->lockedThrough(self::HOME));
        $this->post(route('double-entry.group-reporting.consolidation.lock.reopen'), ['reason' => 'Late invoice'])->assertSessionHasNoErrors();
        $this->assertNull($svc->lockedThrough(self::HOME));
        $this->post(route('double-entry.group-reporting.consolidation.lock.reopen'), ['reason' => 'again'])->assertSessionHasErrors('reason');
    }

    public function test_ownership_only_100_percent_and_dated(): void
    {
        $this->group();
        $own = fn ($pct, $date = '2031-01-01', $member = self::SISTER) => $this->post(route('double-entry.group-reporting.consolidation.ownership'),
            ['member_company_id' => $member, 'percent' => $pct, 'effective_from' => $date, 'evidence' => 'Share register 2030']);
        $own(80)->assertSessionHasErrors('percent');
        $this->expectsNotFound(fn () => app(GroupConsolidation::class)->confirmOwnership(self::HOME, 999999, 100, '2031-01-01', 'x evidence'));
        $own(100)->assertSessionHasNoErrors();
        $own(100)->assertSessionHasNoErrors();                                                                                 // supersedes the same date
        $svc = app(GroupConsolidation::class);
        $this->assertSame(1, DB::table('group_ownership')->where('created_by', self::HOME)->where('member_company_id', self::SISTER)->where('active', true)->count());
        $this->assertSame(1, DB::table('group_ownership')->where('created_by', self::HOME)->where('member_company_id', self::SISTER)->where('status', 'superseded')->count());
        $this->assertNull($svc->ownershipOn(self::HOME, self::SISTER, '2030-12-31'));
        $this->assertNotNull($svc->ownershipOn(self::HOME, self::SISTER, '2031-06-30'));
    }

    public function test_revoke_hides_lines_and_blocks_posting_and_translation(): void
    {
        $this->group();
        $this->store($this->pair(25, self::USD), '2031-01-01', '2031-01-31', false, 'USD-POSTED')->assertSessionHasNoErrors();
        $posted = $this->lastAdjustment()->id;
        $approver = $this->staff();
        $this->login($approver);
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.post', $posted))->assertSessionHasNoErrors();
        $this->login(self::HOME);
        $this->store($this->pair(25, self::USD), '2031-01-01', '2031-01-31', false, 'USD-DRAFT')->assertSessionHasNoErrors();
        $draft = $this->lastAdjustment()->id;

        $this->login(self::USD);
        GroupReportingGrant::where('created_by', self::USD)->where('grantee_company_id', self::HOME)->whereNull('revoked_at')->get()
            ->each(fn ($g) => $this->post(route('double-entry.group-reporting.grants.revoke', $g->id))->assertRedirect());
        $this->login(self::HOME);

        $list = collect(app(GroupConsolidation::class)->adjustments(self::HOME))->keyBy('id');
        $this->assertTrue($list[$posted]['hidden']);
        $this->assertSame([], $list[$posted]['lines']);
        $page = json_encode($this->get(route('double-entry.group-reporting.consolidation'))->assertOk()->viewData('page'));
        $this->assertStringNotContainsString('NABCO', $page);
        $this->login($approver);
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.post', $draft))->assertSessionHasErrors('lines');
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.cancel', $posted), ['period_from' => '2031-01-01', 'period_to' => '2031-01-31', 'reason' => 'Revoked'])
            ->assertSessionHasErrors('adjustment');
        $this->expectsNotFound(fn () => app(GroupTranslation::class)->translate(self::HOME, self::USD, '2031-01-01', '2031-01-31'));
    }

    private function expectsNotFound(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected a 404.');
        } catch (NotFoundHttpException) {
            $this->assertTrue(true);
        }
    }

    // ------------------------------------------------------------------ E2c-2: elimination proposals

    private const HOME_CUSTOMER = 665;
    private const SISTER_VENDOR = 119;

    private function code(int $company, string $code): int
    {
        $id = (int) DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', $code)->value('id');
        $this->assertGreaterThan(0, $id, "account $code of company $company");

        return $id;
    }

    private function newAccount(int $company, string $code, string $likeCode): int
    {
        $like = DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', $likeCode)->first();

        return DB::table('chart_of_accounts')->insertGetId(['account_code' => $code, 'account_name' => 'E2c '.$code, 'account_type_id' => $like->account_type_id,
            'normal_balance' => $like->normal_balance, 'opening_balance' => 0, 'current_balance' => 0, 'is_active' => 1, 'is_system_account' => 0, 'level' => 1,
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function journalFor(int $company, string $refType, int $refId, string $date, array $lines): void
    {
        $id = DB::table('journal_entries')->insertGetId(['journal_number' => 'E2C-'.uniqid(), 'journal_date' => $date, 'entry_type' => 'automatic',
            'reference_type' => $refType, 'reference_id' => $refId, 'description' => 'E2c test', 'total_debit' => array_sum(array_column($lines, 1)),
            'total_credit' => array_sum(array_column($lines, 2)), 'status' => 'posted', 'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($lines as $l) {
            DB::table('journal_entry_items')->insert(['journal_entry_id' => $id, 'account_id' => $l[0], 'description' => $l[3] ?? 'E2c test',
                'debit_amount' => $l[1], 'credit_amount' => $l[2], 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** A posted sales invoice of $company with its journal: Dr receivable, Cr each revenue line, Cr tax. */
    private function sale(int $company, int $customer, string $date, array $revenue, float $tax = 0): int
    {
        $net = round(array_sum($revenue), 2);
        $total = round($net + $tax, 2);
        $id = DB::table('sales_invoices')->insertGetId(['invoice_number' => 'E2C-S-'.uniqid(), 'invoice_date' => $date, 'due_date' => $date, 'customer_id' => $customer,
            'subtotal' => $net, 'tax_amount' => $tax, 'discount_amount' => 0, 'total_amount' => $total, 'paid_amount' => 0, 'balance_amount' => $total,
            'currency_code' => 'QAR', 'base_currency_code' => 'QAR', 'exchange_rate' => 1, 'status' => 'posted', 'type' => 'product',
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);
        $lines = [[$this->code($company, '1100'), $total, 0]];
        foreach ($revenue as $acc => $v) {
            $lines[] = [$acc, 0, $v];
        }
        if ($tax > 0) {
            $lines[] = [$this->code($company, '2000'), 0, $tax, 'Sales tax collected'];
        }
        $this->journalFor($company, 'sales_invoice', $id, $date, $lines);

        return $id;
    }

    /** A posted bill of $company with its journal: Dr each line, Dr tax, Cr payable. */
    private function buy(int $company, int $vendor, string $date, array $debits, float $tax = 0): int
    {
        $net = round(array_sum($debits), 2);
        $total = round($net + $tax, 2);
        $id = DB::table('purchase_invoices')->insertGetId(['invoice_number' => 'E2C-B-'.uniqid(), 'invoice_date' => $date, 'due_date' => $date, 'vendor_id' => $vendor,
            'subtotal' => $net, 'tax_amount' => $tax, 'discount_amount' => 0, 'total_amount' => $total, 'paid_amount' => 0, 'debit_note_applied' => 0,
            'balance_amount' => $total, 'currency_code' => 'QAR', 'base_currency_code' => 'QAR', 'exchange_rate' => 1, 'status' => 'posted',
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);
        $lines = [];
        foreach ($debits as $acc => $v) {
            $lines[] = [$acc, $v, 0];
        }
        if ($tax > 0) {
            $lines[] = [$this->code($company, '1100'), $tax, 0, 'Purchase tax paid'];
        }
        $lines[] = [$this->code($company, '2000'), 0, $total];
        $this->journalFor($company, 'purchase_invoice', $id, $date, $lines);

        return $id;
    }

    private function link(string $homeType, int $homeId, string $memberType, int $memberId, int $member = self::SISTER): int
    {
        return DB::table('intercompany_document_links')->insertGetId(['created_by' => self::HOME, 'home_type' => $homeType, 'home_id' => $homeId,
            'member_company_id' => $member, 'member_type' => $memberType, 'member_id' => $memberId, 'currency_code' => 'QAR', 'home_amount' => 0,
            'member_amount' => 0, 'status' => 'confirmed', 'active' => true, 'confirmed_by' => self::HOME, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** A cleared payment on $date allocated to one invoice or bill; the document's balance is reduced as the app does. */
    private function pay(int $company, string $side, int $invoice, float $amount, string $date): void
    {
        [$payments, $allocations, $party, $partyId, $docs] = $side === 'sale'
            ? ['customer_payments', 'customer_payment_allocations', 'customer_id', self::HOME_CUSTOMER, 'sales_invoices']
            : ['vendor_payments', 'vendor_payment_allocations', 'vendor_id', self::SISTER_VENDOR, 'purchase_invoices'];
        $pid = DB::table($payments)->insertGetId(['payment_number' => 'E2C-P-'.uniqid(), 'payment_date' => $date, $party => $partyId, 'bank_account_id' => (int) DB::table('bank_accounts')->where('created_by', $company)->min('id'),
            'payment_amount' => $amount, 'status' => 'cleared', 'currency_code' => 'QAR', 'base_currency_code' => 'QAR', 'exchange_rate' => 1, 'base_amount' => $amount,
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);
        DB::table($allocations)->insert(['payment_id' => $pid, 'invoice_id' => $invoice, 'allocated_amount' => $amount, 'created_at' => now(), 'updated_at' => now()]);
        DB::table($docs)->where('id', $invoice)->update(['paid_amount' => DB::raw('paid_amount + '.$amount), 'balance_amount' => DB::raw('balance_amount - '.$amount)]);
    }

    private function propose(string $kind, string $from, string $to, int $member = self::SISTER): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('double-entry.group-reporting.consolidation.proposals'), ['member_company_id' => $member, 'kind' => $kind, 'period_from' => $from, 'period_to' => $to]);
    }

    public function test_balance_elimination_uses_dated_open_amounts_and_shows_the_difference(): void
    {
        $this->group();
        $sale = $this->sale(self::HOME, self::HOME_CUSTOMER, '2031-01-10', [$this->code(self::HOME, '4100') => 1000]);
        $bill = $this->buy(self::SISTER, self::SISTER_VENDOR, '2031-01-12', [$this->code(self::SISTER, '5100') => 1000]);
        $this->link('sales_invoice', $sale, 'purchase_invoice', $bill);
        $this->pay(self::HOME, 'sale', $sale, 300, '2031-01-20');      // we are paid in January
        $this->pay(self::SISTER, 'bill', $bill, 300, '2031-02-05');     // they record paying in February

        $svc = app(GroupConsolidation::class);
        $jan = $svc->buildProposal(self::HOME, self::SISTER, 'elimination_balance', '2031-01-01', '2031-01-31');
        $this->assertSame([], $jan['excluded']);
        $this->assertEquals(700.0, $jan['pairs'][0]['receivable_open']);
        $this->assertEquals(1000.0, $jan['pairs'][0]['payable_open']);
        $this->assertEquals(700.0, $jan['eliminated']);
        $this->assertEquals(-300.0, $jan['pairs'][0]['difference']);                                     // shown, not eliminated
        $byAccount = collect($jan['lines'])->keyBy('group_account_id');
        $this->assertEquals(700.0, $byAccount[$this->code(self::HOME, '2000')]['debit']);
        $this->assertSame(self::SISTER, $byAccount[$this->code(self::HOME, '2000')]['member_company_id']);
        $this->assertEquals(700.0, $byAccount[$this->code(self::HOME, '1100')]['credit']);
        $this->assertNull($byAccount[$this->code(self::HOME, '1100')]['member_company_id']);

        $feb = $svc->buildProposal(self::HOME, self::SISTER, 'elimination_balance', '2031-02-01', '2031-02-28');
        $this->assertEquals(0.0, $feb['pairs'][0]['difference']);
        $this->assertEquals(700.0, $feb['eliminated']);

        $before = DB::table('journal_entries')->count();
        $this->propose('elimination_balance', '2031-01-01', '2031-01-31')->assertSessionHasNoErrors();
        $id = $this->lastAdjustment()->id;
        $this->login($this->staff());
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.post', $id))->assertSessionHasNoErrors();
        $this->assertSame('posted', DB::table('group_adjustments')->where('id', $id)->value('status'));
        $this->assertSame($before, DB::table('journal_entries')->count(), 'Proposing and posting an elimination must not create journals.');
    }

    public function test_unexplained_documents_notes_and_foreign_currency_are_left_out(): void
    {
        $this->group();
        $good = $this->sale(self::HOME, self::HOME_CUSTOMER, '2031-01-10', [$this->code(self::HOME, '4100') => 100]);
        $goodBill = $this->buy(self::SISTER, self::SISTER_VENDOR, '2031-01-10', [$this->code(self::SISTER, '5100') => 100]);
        $this->link('sales_invoice', $good, 'purchase_invoice', $goodBill);
        $odd = $this->sale(self::HOME, self::HOME_CUSTOMER, '2031-01-11', [$this->code(self::HOME, '4100') => 50]);
        $oddBill = $this->buy(self::SISTER, self::SISTER_VENDOR, '2031-01-11', [$this->code(self::SISTER, '5100') => 50]);
        DB::table('purchase_invoices')->where('id', $oddBill)->update(['balance_amount' => 40]);           // balance not explained by any payment
        $this->link('sales_invoice', $odd, 'purchase_invoice', $oddBill);
        $this->link('credit_note', 999001, 'debit_note', 999002);                                          // a linked note
        $p = app(GroupConsolidation::class)->buildProposal(self::HOME, self::SISTER, 'elimination_balance', '2031-01-01', '2031-01-31');
        $this->assertEquals(100.0, $p['eliminated']);
        $reasons = implode(' | ', array_column($p['excluded'], 'reason'));
        $this->assertStringContainsString('do not explain today', $reasons);
        $this->assertStringContainsString('linked note', $reasons);
        $this->assertCount(2, $p['excluded']);

        $this->propose('elimination_balance', '2031-01-01', '2031-01-31', self::USD)->assertSessionHasErrors('kind');   // not in the group currency
    }

    public function test_trade_elimination_allocates_proportionally_and_flags_stock(): void
    {
        $this->group();
        $r1 = $this->newAccount(self::HOME, 'E2C-R1', '4100');
        $r2 = $this->newAccount(self::HOME, 'E2C-R2', '4100');
        $r3 = $this->newAccount(self::HOME, 'E2C-R3', '4100');
        $sale = $this->sale(self::HOME, self::HOME_CUSTOMER, '2031-01-10', [$r1 => 40, $r2 => 40, $r3 => 40], 6);
        $bill = $this->buy(self::SISTER, self::SISTER_VENDOR, '2031-01-12', [$this->code(self::SISTER, '5100') => 70, $this->code(self::SISTER, '1200') => 30], 6);
        $this->link('sales_invoice', $sale, 'purchase_invoice', $bill);
        $outside = $this->sale(self::HOME, self::HOME_CUSTOMER, '2031-02-10', [$r1 => 5]);
        $outsideBill = $this->buy(self::SISTER, self::SISTER_VENDOR, '2031-02-10', [$this->code(self::SISTER, '5100') => 5]);
        $this->link('sales_invoice', $outside, 'purchase_invoice', $outsideBill);

        $p = app(GroupConsolidation::class)->buildProposal(self::HOME, self::SISTER, 'elimination_trade', '2031-01-01', '2031-01-31');
        $this->assertCount(1, $p['pairs'], 'Trade of another period is ignored.');
        $this->assertEquals(120.0, $p['pairs'][0]['seller_net']);                                          // tax left out
        $this->assertEquals(100.0, $p['pairs'][0]['buyer_net']);
        $this->assertEquals(100.0, $p['eliminated']);
        $this->assertEquals(20.0, $p['pairs'][0]['difference']);
        $this->assertTrue($p['flags']['unrealised_stock_profit'] ?? false);
        $lines = collect($p['lines']);
        $this->assertEquals(100.0, round($lines->sum('debit'), 2));
        $this->assertEquals(100.0, round($lines->sum('credit'), 2));
        $byAccount = $lines->keyBy('group_account_id');
        // 100 over three equal weights: 33.33 each, the odd cent on the lowest account id.
        $this->assertEquals(33.34, $byAccount[min($r1, $r2, $r3)]['debit']);
        $this->assertEquals(33.33, $byAccount[max($r1, $r2, $r3)]['debit']);
        $this->assertEquals(70.0, $byAccount[$this->code(self::HOME, '5100')]['credit']);
        $this->assertEquals(30.0, $byAccount[$this->code(self::HOME, '1200')]['credit']);
        $this->assertSame([10 => 33.34, 11 => 33.33, 12 => 33.33], GroupConsolidation::allocate(100, [10 => 1, 11 => 1, 12 => 1]));
    }

    public function test_one_active_proposal_and_stale_after_a_source_change(): void
    {
        $this->group();
        $sale = $this->sale(self::HOME, self::HOME_CUSTOMER, '2031-01-10', [$this->code(self::HOME, '4100') => 200]);
        $bill = $this->buy(self::SISTER, self::SISTER_VENDOR, '2031-01-10', [$this->code(self::SISTER, '5100') => 200]);
        $link = $this->link('sales_invoice', $sale, 'purchase_invoice', $bill);
        $this->propose('elimination_balance', '2031-01-01', '2031-01-31')->assertSessionHasNoErrors();
        $id = $this->lastAdjustment()->id;
        $this->propose('elimination_balance', '2031-01-01', '2031-01-31')->assertSessionHasErrors('kind');          // one active proposal

        // A late payment dated in the period changes the source: the draft becomes stale and cannot be posted.
        $this->pay(self::HOME, 'sale', $sale, 50, '2031-01-25');
        $approver = $this->staff();
        $this->login($approver);
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.post', $id))->assertSessionHasErrors('adjustment');
        $this->login(self::HOME);
        $this->get(route('double-entry.group-reporting.consolidation'))->assertOk();
        $this->assertSame('stale', DB::table('group_adjustments')->where('id', $id)->value('status'));
        $this->propose('elimination_balance', '2031-01-01', '2031-01-31')->assertSessionHasErrors('kind');          // still the active one
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.discard', $id))->assertSessionHasNoErrors();
        $this->propose('elimination_balance', '2031-01-01', '2031-01-31')->assertSessionHasNoErrors();
        $this->assertEquals(150.0, json_decode($this->lastAdjustment()->source, true)['eliminated']);

        // Cancelling the E2a link stales the new draft too.
        DB::table('intercompany_document_links')->where('id', $link)->update(['status' => 'cancelled', 'active' => null, 'updated_at' => now()->addSecond()]);
        app(GroupConsolidation::class)->refreshProposals(self::HOME);
        $this->assertSame('stale', $this->lastAdjustment()->status);
    }

    // ------------------------------------------------------------------ E2c-3: consolidated statements

    private function statement(string $report, string $from = '2031-01-01', string $to = '2031-01-31'): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => $report, 'from_date' => $from, 'to_date' => $to]))->assertOk()->json();
    }

    private function rowNamed(array $json, string $start): ?array
    {
        return collect($json['rows'])->first(fn ($r) => str_starts_with((string) ($r['account'] ?? ''), $start));
    }

    public function test_statements_balance_eliminate_and_list_partial_reasons(): void
    {
        $this->group();
        $sale = $this->sale(self::HOME, self::HOME_CUSTOMER, '2031-01-10', [$this->code(self::HOME, '4100') => 400]);
        $bill = $this->buy(self::SISTER, self::SISTER_VENDOR, '2031-01-12', [$this->code(self::SISTER, '5100') => 400]);
        $this->link('sales_invoice', $sale, 'purchase_invoice', $bill);

        $pos = $this->statement('consolidated-financial-position');
        $keys = array_column($pos['columns'], 'key');
        $this->assertContains('m'.self::SISTER, $keys, json_encode($pos['rows']));
        $this->assertContains('adj', $keys);
        $this->assertContains('prior', $keys);
        $check = $this->rowNamed($pos, 'Check: assets minus');
        $this->assertEquals(0.0, $check['total'], json_encode(array_column($pos['rows'], 'account')));
        $this->assertSame(0.0, (float) ($check['m'.self::SISTER] ?? 1), 'The sister company is included and balances on its own.');
        $this->assertStringNotContainsString('left out', collect($pos['columns'])->firstWhere('key', 'm'.self::SISTER)['label']);
        $text = json_encode($pos['rows']);
        $this->assertStringContainsString('is left out: its translation is Partial', $text, 'The USD company has no rates.');
        $this->assertStringContainsString('not eliminated yet', $text);
        $this->assertStringContainsString('Pro-forma combined statement', json_encode($pos['notes']));
        $this->assertSame(__('Draft: not closed'), collect($pos['summary'])->firstWhere('label', __('Close status'))['value']);

        // Eliminate and post: the receivable and payable drop out of the total; the statement still balances.
        $receivableBefore = $this->rowNamed($pos, '1100')['total'];
        $this->propose('elimination_balance', '2031-01-01', '2031-01-31')->assertSessionHasNoErrors();
        $id = $this->lastAdjustment()->id;
        $this->login($this->staff());
        $this->post(route('double-entry.group-reporting.consolidation.adjustments.post', $id))->assertSessionHasNoErrors();
        $after = $this->statement('consolidated-financial-position');
        $this->assertEquals(round($receivableBefore - 400, 2), $this->rowNamed($after, '1100')['total']);
        $this->assertEquals(-400.0, $this->rowNamed($after, '1100')['adj']);
        $this->assertEquals(0.0, $this->rowNamed($after, 'Check: assets minus')['total']);
        $this->assertStringNotContainsString('balances with', json_encode($after['rows']));

        // Income statement: profit agrees with the profit in equity; trade not yet eliminated is listed.
        $inc = $this->statement('consolidated-income-statement');
        $this->assertEquals(0.0, $this->rowNamed($inc, 'Check: profit for the period minus')['total']);
        $this->assertStringContainsString('Intercompany trade with', json_encode($inc['rows']));
        $this->assertNotNull($this->rowNamed($inc, '4100')['_drill']['home'] ?? null, 'Home figures drill to the home ledger.');
        $this->assertStringContainsString('/translation/'.self::SISTER, $this->rowNamed($inc, '5100')['_link']['m'.self::SISTER] ?? '');
    }

    public function test_statements_title_ownership_switch_and_revoke(): void
    {
        $this->group();
        // Only SISTER selected: with 100% ownership confirmed before the period it is "Consolidated".
        setSetting(GroupReporting::SELECTION, json_encode([self::HOME, self::SISTER]), self::HOME);
        Cache::forget('company_settings_'.self::HOME);
        $this->post(route('double-entry.group-reporting.consolidation.ownership'), ['member_company_id' => self::SISTER, 'percent' => 100, 'effective_from' => '2030-01-01', 'evidence' => 'Register'])
            ->assertSessionHasNoErrors();
        $pos = $this->statement('consolidated-financial-position');
        $this->assertSame('Consolidated', collect($pos['summary'])->firstWhere('label', 'Statement')['value'], json_encode($pos['rows']));

        // Ownership effective only after the period start: pro-forma.
        $pro = $this->statement('consolidated-financial-position', '2029-01-01', '2029-12-31');
        $this->assertSame('Pro-forma combined statement', collect($pro['summary'])->firstWhere('label', 'Statement')['value']);

        // Excel keeps text that looks like a formula as text.
        DB::table('chart_of_accounts')->where('id', $this->code(self::HOME, '1100'))->update(['account_name' => '=HYPERLINK("http://x")']);
        $this->sale(self::HOME, self::HOME_CUSTOMER, '2031-01-10', [$this->code(self::HOME, '4100') => 10]);
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'consolidated-financial-position', 'from_date' => '2031-01-01', 'to_date' => '2031-01-31']))->assertOk();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $found = false;
        foreach ($sheet->getRowIterator() as $row) {
            $cell = $sheet->getCell('A'.$row->getRowIndex());
            if (str_contains((string) $cell->getValue(), 'HYPERLINK')) {
                $found = true;
                $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $cell->getDataType());
            }
        }
        $this->assertTrue($found, 'The account line is in the Excel file.');
        $this->get(route('double-entry.reports.finance.print', ['report' => 'consolidated-financial-position', 'from_date' => '2031-01-01', 'to_date' => '2031-01-31']))
            ->assertOk()->assertSee('Consolidated Statement of Financial Position');

        // Revoked: the member column and its links disappear.
        $this->login(self::SISTER);
        GroupReportingGrant::where('created_by', self::SISTER)->where('grantee_company_id', self::HOME)->whereNull('revoked_at')->get()
            ->each(fn ($g) => $this->post(route('double-entry.group-reporting.grants.revoke', $g->id))->assertRedirect());
        $this->login(self::HOME);
        $revoked = $this->statement('consolidated-financial-position');
        $this->assertNotContains('m'.self::SISTER, array_column($revoked['columns'], 'key'));
        $this->assertStringNotContainsString('/translation/'.self::SISTER, json_encode($revoked['rows']));

        // Switched off: no figures.
        $this->put(route('double-entry.group-reporting.translation.settings'), ['enabled' => false, 'cta_account_id' => null])->assertSessionHasNoErrors();
        $this->assertSame([], $this->statement('consolidated-income-statement')['rows']);
    }
}
