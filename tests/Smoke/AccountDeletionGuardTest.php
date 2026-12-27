<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\AccountType;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\ChartOfAccount;

/** Accounts, account types, bank accounts and party logins that carry history are not deleted, and inactive accounts stay in the reports. */
class AccountDeletionGuardTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function usedAccount(): ChartOfAccount
    {
        return ChartOfAccount::where('created_by', self::COMPANY)->where('is_system_account', 0)->where('is_active', 1)
            ->whereBetween('account_code', ['5000', '5999'])->whereHas('journalEntryItems')->withCount('journalEntryItems')
            ->orderByDesc('journal_entry_items_count')->firstOrFail();
    }

    private function newAccount(array $extra = []): ChartOfAccount
    {
        return ChartOfAccount::create($extra + ['account_code' => '59'.random_int(100000, 999999), 'account_name' => 'Guard test', 'level' => 1,
            'normal_balance' => 'debit', 'opening_balance' => 0, 'current_balance' => 0, 'is_active' => 1, 'is_system_account' => 0,
            'account_type_id' => $this->usedAccount()->account_type_id, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
    }

    private function deleteAccount(ChartOfAccount $account)
    {
        return $this->from('/account/chart-of-accounts')->delete(route('account.chart-of-accounts.destroy', $account->id));
    }

    public function test_an_account_with_journals_keeps_its_lines(): void
    {
        $account = $this->usedAccount();
        $lines = DB::table('journal_entry_items')->count();

        $this->deleteAccount($account)->assertSessionHas('error');

        $this->assertNotNull(ChartOfAccount::find($account->id));
        $this->assertSame($lines, DB::table('journal_entry_items')->count());
    }

    public function test_parent_system_and_opening_balance_accounts_are_kept_and_an_unused_account_is_deleted(): void
    {
        $parent = $this->newAccount();
        $child = $this->newAccount(['parent_account_id' => $parent->id, 'level' => 2]);
        $system = $this->newAccount(['is_system_account' => 1]);
        $opening = $this->newAccount(['opening_balance' => 25]);

        foreach ([$parent, $system, $opening] as $account) {
            $this->deleteAccount($account)->assertSessionHas('error');
            $this->assertNotNull(ChartOfAccount::find($account->id));
        }

        $this->deleteAccount($child)->assertSessionHas('success');
        $this->assertNull(ChartOfAccount::find($child->id));
        $this->deleteAccount($parent)->assertSessionHas('success');
    }

    public function test_an_account_type_in_use_is_kept_and_an_unused_one_is_deleted(): void
    {
        $used = AccountType::findOrFail($this->usedAccount()->account_type_id);
        DB::table('account_types')->where('id', $used->id)->update(['is_system_type' => 0]);
        $accounts = ChartOfAccount::count();
        $this->from('/account/account-types')->delete(route('account.account-types.destroy', $used->id))
            ->assertSessionHas('error', 'This account type cannot be deleted because accounts use it.');
        $this->assertSame($accounts, ChartOfAccount::count());

        $free = $used->replicate()->fill(['code' => 'GT'.random_int(100, 999), 'name' => 'Guard test type', 'is_system_type' => 0]);
        $free->created_by = self::COMPANY;
        $free->save();
        $this->from('/account/account-types')->delete(route('account.account-types.destroy', $free->id))->assertSessionHas('success');
        $this->assertNull(AccountType::find($free->id));
    }

    public function test_a_bank_account_with_history_is_kept_and_an_unused_one_is_deleted(): void
    {
        $used = BankAccount::where('created_by', self::COMPANY)
            ->whereIn('id', DB::table('bank_transactions')->select('bank_account_id'))->firstOrFail();
        $counts = fn () => array_map(fn ($table) => DB::table($table)->count(),
            ['bank_transactions', 'customer_payments', 'vendor_payments', 'expenses', 'revenues', 'bank_transfers']);
        $before = $counts();
        $this->from('/account/bank-accounts')->delete(route('account.bank-accounts.destroy', $used->id))->assertSessionHas('error');
        $this->assertNotNull(BankAccount::find($used->id));
        $this->assertSame($before, $counts());

        $free = $used->replicate()->fill(['account_number' => 'GT'.random_int(100000, 999999), 'account_name' => 'Guard test']);
        $free->save();
        $this->from('/account/bank-accounts')->delete(route('account.bank-accounts.destroy', $free->id))->assertSessionHas('success');
        $this->assertNull(BankAccount::find($free->id));
    }

    public function test_the_login_of_a_deleted_customer_keeps_its_invoices(): void
    {
        $userId = (int) DB::table('sales_invoices')->where('created_by', self::COMPANY)
            ->whereIn('customer_id', DB::table('customers')->select('user_id'))->value('customer_id');
        DB::table('customers')->where('user_id', $userId)->delete();
        $invoices = DB::table('sales_invoices')->count();

        $this->from('/users')->delete(route('users.destroy', $userId))->assertSessionHas('error');

        $this->assertNotNull(User::find($userId));
        $this->assertSame($invoices, DB::table('sales_invoices')->count());
    }

    public function test_making_accounts_inactive_does_not_change_any_report(): void
    {
        $read = function () {
            $this->refreshReports();
            $result = [];
            $period = 'from_date=2026-01-01&to_date=2026-12-31&as_of_date=2026-12-15';
            foreach (['management-summary', 'income-statement-comparative', 'cash-flow-indirect', 'changes-in-equity', 'ap-reconciliation', 'ar-reconciliation',
                'cash-position', 'bank-reconciliation', 'inventory-reconciliation', 'reconciliation-summary', 'asset-disposals', 'payment-run'] as $key) {
                $result[$key] = $this->getJson("/double-entry/reports/finance/{$key}?{$period}")->assertOk()->json();
            }
            $result['trial'] = app(\Workdo\DoubleEntry\Services\TrialBalanceService::class)->generateTrialBalance('2026-01-01', '2026-12-31')['accounts'];
            $result['profit'] = app(\Workdo\DoubleEntry\Services\ProfitLossService::class)->generateProfitLoss('2026-01-01', '2026-12-31')['net_profit'];
            $result['income'] = app(\Workdo\DoubleEntry\Services\BalanceSheetService::class)->calculateNetIncome('2026-12-31');
            $result['balances'] = collect(app(\Workdo\DoubleEntry\Services\BalanceSheetService::class)->calculateAllAccountBalances('2026-12-31'))
                ->filter(fn ($row) => abs((float) $row->current_balance) >= 0.005)->pluck('current_balance', 'account_code')->all();

            return json_decode(json_encode($result), true);
        };

        $before = $read();
        $ids = ChartOfAccount::where('created_by', self::COMPANY)->whereHas('journalEntryItems')->pluck('id');
        $this->assertGreaterThan(20, $ids->count());
        ChartOfAccount::whereIn('id', $ids)->update(['is_active' => 0]);

        $after = $read();
        foreach ($before as $name => $value) {
            $this->assertEquals($value, $after[$name], "{$name} changed when accounts became inactive");
        }
    }

    /** Report helpers keep the account list for one request; a test makes several requests in one process. */
    private function refreshReports(): void
    {
        app()->forgetInstance(\Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper::class);
        app()->forgetScopedInstances();
    }
}
