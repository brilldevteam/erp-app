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
use Workdo\Account\Models\JournalEntryItem;
use Workdo\DoubleEntry\Models\IfrsLine;
use Workdo\DoubleEntry\Models\IfrsMappingRule;
use Workdo\DoubleEntry\Services\IfrsMapping;

/**
 * Finance phase 2 D4d + E3 (PROVISIONAL): default IFRS mapping rules and audit lead sheets. Checks: manual beats rule,
 * longer prefix beats a category rule, equal-rank rules on different lines are a conflict, codes compare as strings,
 * accounts with sub-accounts are never mapped, the preview and lead sheets reconcile to the ledger, the year-end
 * closing journal has its own column, chart opening balances are reported but not added, and rules stay in their
 * company behind the permission and the switch.
 */
class IfrsRulesLeadSheetsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const PERIOD = ['from_date' => '2026-01-01', 'to_date' => '2026-12-31'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(User::findOrFail(self::COMPANY));
        DB::table('ifrs_mapping_rules')->where('created_by', self::COMPANY)->delete();
        DB::table('ifrs_account_mappings')->where('created_by', self::COMPANY)->delete();
        setSetting(IfrsMapping::ENABLED, 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        app(IfrsMapping::class)->addStarterLines(self::COMPANY);
    }

    protected function tearDown(): void
    {
        foreach ([self::COMPANY, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
        }
        parent::tearDown();
    }

    private function login(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function account(string $code, int $company = self::COMPANY): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', $code)->value('id');
    }

    private function line(string $code): int
    {
        return (int) IfrsLine::where('created_by', self::COMPANY)->where('code', $code)->value('id');
    }

    private function rule(array $data)
    {
        return $this->post(route('double-entry.ifrs-mapping.rules.store'), $data);
    }

    private function report(string $key): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => $key] + self::PERIOD))->assertOk()->json();
    }

    private function find(array $rows, string $field, string $value): ?array
    {
        foreach ($rows as $row) {
            if (($row[$field] ?? null) === $value) {
                return $row;
            }
        }

        return null;
    }

    public function test_rule_priority_manual_conflict_and_parent_accounts(): void
    {
        $this->rule(['category' => 'assets', 'ifrs_line_id' => $this->line('SFP-TR'), 'priority' => 100])->assertSessionHasNoErrors();
        $this->rule(['code_prefix' => '12', 'ifrs_line_id' => $this->line('SFP-INV'), 'priority' => 100])->assertSessionHasNoErrors();
        $this->rule(['code_prefix' => '41', 'ifrs_line_id' => $this->line('PL-REV'), 'priority' => 50])->assertSessionHasNoErrors();
        $this->rule(['code_prefix' => '41', 'category' => 'revenue', 'ifrs_line_id' => $this->line('PL-OI'), 'priority' => 50])->assertSessionHasNoErrors();
        $this->rule(['code_prefix' => '42', 'ifrs_line_id' => $this->line('PL-OI'), 'priority' => 10])->assertSessionHasNoErrors();
        $this->rule(['code_prefix' => '42', 'ifrs_line_id' => $this->line('PL-REV'), 'priority' => 10])->assertSessionHasErrors('priority');
        $this->rule(['ifrs_line_id' => $this->line('PL-REV')])->assertSessionHasErrors('code_prefix');
        $this->rule(['category' => 'revenue', 'ifrs_line_id' => $this->line('SFP-INV')])->assertSessionHasErrors('category');

        $resolved = app(IfrsMapping::class)->resolve(self::COMPANY);
        $this->assertSame([$this->line('SFP-INV'), 'rule'], [$resolved[$this->account('1200')]['line'], $resolved[$this->account('1200')]['source']], 'longer prefix wins');
        $this->assertSame($this->line('SFP-TR'), $resolved[$this->account('1350')]['line'], 'category rule');
        $this->assertSame([$this->line('PL-OI'), 'rule'], [$resolved[$this->account('4200')]['line'], $resolved[$this->account('4200')]['source']]);
        // '41' plus revenue outranks plain '41' only by category, so the two '41' rules are not tied: revenue+prefix wins.
        $this->assertSame($this->line('PL-OI'), $resolved[$this->account('4100')]['line']);
        $this->assertSame('unmapped', $resolved[$this->account('2000')]['source'], 'no rule for liabilities');

        // A true tie: same priority, same prefix length, both without a category, different lines.
        IfrsMappingRule::create(['code_prefix' => '51', 'ifrs_line_id' => $this->line('PL-COS'), 'priority' => 5, 'created_by' => self::COMPANY]);
        IfrsMappingRule::create(['code_prefix' => '51', 'ifrs_line_id' => $this->line('PL-ADMIN'), 'priority' => 5, 'created_by' => self::COMPANY]);
        $this->assertSame('conflict', app(IfrsMapping::class)->resolve(self::COMPANY)[$this->account('5104')]['source']);

        $this->put(route('double-entry.ifrs-mapping.accounts.map'), ['account_id' => $this->account('1200'), 'ifrs_line_id' => $this->line('SFP-CASH')])->assertSessionHasNoErrors();
        $this->assertSame('manual', app(IfrsMapping::class)->resolve(self::COMPANY)[$this->account('1200')]['source'], 'manual wins');

        DB::table('chart_of_accounts')->where('id', $this->account('1350'))->update(['parent_account_id' => $this->account('2000')]);
        $this->assertSame('parent', app(IfrsMapping::class)->resolve(self::COMPANY)[$this->account('2000')]['source']);
        $this->put(route('double-entry.ifrs-mapping.accounts.map'), ['account_id' => $this->account('2000'), 'ifrs_line_id' => $this->line('SFP-TP')])->assertSessionHasErrors('account_id');

        $data = $this->report('ifrs-statements-preview');
        $this->assertNotNull($this->find($data['rows'], 'source', 'Rules conflict'), 'conflict listed as not mapped');
        $check = $this->find($data['rows'], 'line', 'Mapped lines, not mapped accounts and profit to date, less the trial balance (0 when nothing is dropped)');
        $this->assertEqualsWithDelta(0, $check['debit_credit'], 0.001);
        $this->assertArrayHasKey('prior', $this->find($data['rows'], 'code', 'SFP-INV'));
    }

    public function test_lead_sheets_reconcile_and_show_the_year_end_close_separately(): void
    {
        $this->rule(['category' => 'assets', 'ifrs_line_id' => $this->line('SFP-TR'), 'priority' => 100])->assertSessionHasNoErrors();
        $this->rule(['category' => 'revenue', 'ifrs_line_id' => $this->line('PL-REV'), 'priority' => 100])->assertSessionHasNoErrors();
        $close = JournalEntry::create(['journal_date' => '2026-12-31', 'entry_type' => 'automatic', 'reference_type' => 'year_end_close', 'reference_id' => 0,
            'description' => 'E3 close', 'total_debit' => 77, 'total_credit' => 77, 'status' => 'posted', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        JournalEntryItem::create(['journal_entry_id' => $close->id, 'account_id' => $this->account('4100'), 'description' => 'E3', 'debit_amount' => 77, 'credit_amount' => 0, 'created_by' => self::COMPANY]);
        JournalEntryItem::create(['journal_entry_id' => $close->id, 'account_id' => $this->account('3200'), 'description' => 'E3', 'debit_amount' => 0, 'credit_amount' => 77, 'created_by' => self::COMPANY]);

        $data = $this->report('audit-lead-sheets');
        $row = $this->find($data['rows'], 'code', '4100');
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta(77, $row['close'], 0.001, 'closing journal in its own column');
        $this->assertEqualsWithDelta(0, $row['opening'], 0.001, 'income opens at zero');
        $this->assertEqualsWithDelta($row['opening'] + $row['debit'] - $row['credit'] + $row['close'], $row['closing'], 0.001);
        foreach (['Balance sheet lead sheets less ledger balances from journals (0 when they agree)', 'Income and expense lead sheets less period movement (0 when they agree)'] as $label) {
            $this->assertEqualsWithDelta(0, $this->find($data['rows'], 'account', $label)['closing'], 0.001, $label);
        }

        // The statement line on the lead sheet equals the preview line.
        $preview = $this->report('ifrs-statements-preview');
        $lineAmount = null;
        $inSheet = false;
        foreach ($data['rows'] as $r) {
            $inSheet = $inSheet || ($r['code'] ?? null) === 'SFP-TR';
            if ($inSheet && array_key_exists('line_amount', $r)) {
                $lineAmount = $r['line_amount'];
                break;
            }
        }
        $this->assertEqualsWithDelta($this->find($preview['rows'], 'code', 'SFP-TR')['amount'], $lineAmount, 0.001);

        // A chart opening balance is reported, not added.
        DB::table('chart_of_accounts')->where('id', $this->account('1350'))->update(['opening_balance' => 25, 'normal_balance' => 'debit']);
        $data = $this->report('audit-lead-sheets');
        $this->assertEqualsWithDelta(25, $this->find($data['rows'], 'account', 'Chart of accounts opening balances not in journals (not added to the lead sheets)')['closing'], 0.001);
        $this->assertEqualsWithDelta(0, $this->find($data['rows'], 'account', 'Balance sheet lead sheets less ledger balances from journals (0 when they agree)')['closing'], 0.001);

        $this->get(route('double-entry.reports.finance.print', ['report' => 'audit-lead-sheets'] + self::PERIOD))->assertOk()->assertSee('Year-end closing journal');
        $this->get(route('double-entry.reports.finance.excel', ['report' => 'audit-lead-sheets'] + self::PERIOD))->assertOk();
    }

    public function test_rules_stay_in_their_company_behind_permission_and_switch(): void
    {
        $this->rule(['category' => 'assets', 'ifrs_line_id' => $this->line('SFP-TR')])->assertSessionHasNoErrors();
        $rule = IfrsMappingRule::where('created_by', self::COMPANY)->firstOrFail();
        $this->assertTrue(DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'ifrs_mapping_rule')->where('action', 'created')->exists());

        $this->login(User::findOrFail(self::OTHER));
        setSetting(IfrsMapping::ENABLED, 'on', self::OTHER);
        Cache::forget('company_settings_'.self::OTHER);
        $this->delete(route('double-entry.ifrs-mapping.rules.destroy', $rule->id))->assertNotFound();
        $this->rule(['category' => 'assets', 'ifrs_line_id' => $this->line('SFP-TR')])->assertSessionHasErrors('ifrs_line_id');
        $this->assertSame([], array_filter(app(IfrsMapping::class)->resolve(self::OTHER), fn ($r) => $r['source'] === 'rule'));

        $id = DB::table('users')->insertGetId(['name' => 'IFRS Staff', 'email' => 'd4d-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo(['manage-double-entry-reports']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff->fresh());
        $this->rule(['category' => 'assets', 'ifrs_line_id' => $this->line('SFP-TR')])->assertForbidden();

        $this->login(User::findOrFail(self::COMPANY));
        setSetting(IfrsMapping::ENABLED, 'off', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $this->rule(['category' => 'assets', 'ifrs_line_id' => $this->line('SFP-TR')])->assertForbidden();
        $this->assertSame([], $this->report('audit-lead-sheets')['rows'], 'switched off: nothing shown');
    }
}
