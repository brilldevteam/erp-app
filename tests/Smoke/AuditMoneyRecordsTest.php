<?php

namespace Tests\Smoke;

use App\Events\UpdateUser;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\AccountType;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\Customer;
use Workdo\Account\Models\ExpenseCategories;
use Workdo\Account\Models\RevenueCategories;
use Workdo\Account\Models\Vendor;
use Workdo\BudgetPlanner\Models\Budget;
use Workdo\BudgetPlanner\Models\BudgetAllocation;
use Workdo\BudgetPlanner\Models\BudgetPeriod;
use Workdo\PettyCashManagement\Models\PettyCashCategory;

/** Customers, vendors, accounts, bank accounts, categories, rates and budgets leave an audit record for every change. */
class AuditMoneyRecordsTest extends TestCase
{
    use AuditAssertions, DatabaseTransactions;

    private const COMPANY = 4;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
    }

    private function account(string $code): int
    {
        return DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $code)->value('id');
    }

    /** Create, save again without a change, change and delete one record through its screen. */
    private function lifecycle(string $type, string $class, string $route, array $values, array $change): void
    {
        $this->ok($this->post(route("{$route}.store"), $values));
        $this->assertSame(["{$type} created"], $this->recorded(), $type);
        $record = $class::findOrFail($this->last($type)->document_id);

        $this->ok($this->put(route("{$route}.update", $record), $values));
        $this->assertSame([], $this->recorded(), "{$type}: saving without a change");

        $this->ok($this->put(route("{$route}.update", $record), $change + $values));
        $this->assertSame(["{$type} changed"], $this->recorded(), $type);
        $this->assertEqualsCanonicalizing(array_keys($change), array_keys($this->last($type)->new_values), $type);
        foreach ($change as $field => $value) {
            $this->assertEquals([$values[$field], $value], [$this->last($type)->old_values[$field], $this->last($type)->new_values[$field]], "{$type} {$field}");
        }

        $this->ok($this->delete(route("{$route}.destroy", $record)));
        $this->assertSame(["{$type} deleted"], $this->recorded(), $type);
        $this->assertNull($class::find($record->id));
        $this->assertNull($this->last($type)->new_values);
        $this->assertNotEmpty($this->last($type)->document_number);
    }

    public function test_customer_and_vendor(): void
    {
        $address = ['name' => 'Audit', 'address_line_1' => 'Street 1', 'city' => 'Doha', 'state' => 'Doha', 'country' => 'Qatar', 'zip_code' => '00000'];
        foreach (['customer' => Customer::class, 'vendor' => Vendor::class] as $type => $class) {
            $values = ['company_name' => 'Audit Party', 'contact_person_name' => 'Audit Person', 'contact_person_email' => "audit.{$type}@example.test",
                'billing_address' => $address, 'shipping_address' => $address, 'same_as_billing' => true, 'portal_access_enabled' => false,
                'preferred_currency_code' => 'QAR', 'payment_terms' => '30 days'];
            $this->ok($this->post(route("account.{$type}s.store"), $values));
            $this->assertSame(["{$type} created"], $this->recorded());
            $party = $class::findOrFail($this->last($type)->document_id);
            $this->assertSame([$party->{"{$type}_code"}, 'Audit Party'], [$this->last($type)->document_number, $this->last($type)->new_values['company_name']]);
            $this->assertSame([$party->user_id => 'Audit Party'], $this->last($type)->labels['user_id']);
            $this->assertEquals(0, $this->last($type)->new_values['user'][0]['is_enable_login']);

            $this->ok($this->put(route("account.{$type}s.update", $party), $values));
            $this->assertSame([], $this->recorded());

            // Opening the login is part of the same record, and the password is nowhere in it.
            $open = ['payment_terms' => '60 days', 'portal_access_enabled' => true, 'password' => 'audit-secret', 'password_confirmation' => 'audit-secret'];
            $this->ok($this->put(route("account.{$type}s.update", $party), $open + $values));
            // The change of access also has its own record on the login itself.
            $this->assertSame($type < 'user' ? ["{$type} changed", 'user changed'] : ['user changed', "{$type} changed"], $this->recorded());
            $access = $this->last('user');
            $this->assertEqualsCanonicalizing(['email', 'is_enable_login', 'is_disable', 'password'], array_keys($access->new_values));
            $this->assertSame('(hidden)', $access->new_values['password']);
            $log = $this->last($type);
            $this->assertSame($access->batch_id, $log->batch_id);
            $this->assertEqualsCanonicalizing(['payment_terms', 'user'], array_keys($log->new_values));
            $this->assertEquals([0, 1], [$log->old_values['user'][0]['is_enable_login'], $log->new_values['user'][0]['is_enable_login']]);
            $this->assertStringNotContainsString('audit-secret', json_encode($log));
            $this->assertStringNotContainsString(json_encode($party->fresh()->user->password), json_encode($log));

            // Changing the linked user changes the contact person of the party.
            $user = User::findOrFail($party->user_id);
            $user->update(['name' => 'New Contact']);
            UpdateUser::dispatch(new Request(), $user);
            $this->assertSame(["{$type} changed"], $this->recorded());
            $this->assertSame('New Contact', $this->last($type)->new_values['contact_person_name']);

            $this->ok($this->delete(route("account.{$type}s.destroy", $party)));
            $this->assertSame($type < 'user' ? ["{$type} deleted", 'user changed'] : ['user changed', "{$type} deleted"], $this->recorded());
            $this->assertEquals(1, $this->last($type)->old_values['user'][0]['is_enable_login']);
            $this->assertNull($class::find($party->id));
        }
    }

    public function test_accounts_types_and_bank_accounts(): void
    {
        $type = AccountType::where('created_by', self::COMPANY)->orderBy('id')->firstOrFail();
        $this->lifecycle('account', ChartOfAccount::class, 'account.chart-of-accounts', [
            'account_code' => '5987', 'account_name' => 'Audit account', 'normal_balance' => 'debit', 'opening_balance' => 0, 'current_balance' => 0,
            'is_active' => true, 'description' => null, 'account_type_id' => $type->id, 'parent_account_id' => null,
        ], ['account_name' => 'Audit account 2', 'is_active' => false]);

        $this->lifecycle('account_type', AccountType::class, 'account.account-types', [
            'category_id' => $type->category_id, 'name' => 'Audit type', 'code' => 'AUD', 'normal_balance' => '0', 'description' => null, 'is_active' => true,
        ], ['name' => 'Audit type 2']);

        $bank = ['account_number' => '555566667777', 'account_name' => 'Audit bank', 'bank_name' => 'Bank', 'branch_name' => null, 'account_type' => '0',
            'currency_code' => 'QAR', 'payment_gateway' => null, 'opening_balance' => 0, 'current_balance' => 0, 'iban' => null, 'swift_code' => null,
            'routing_number' => null, 'is_active' => true, 'gl_account_id' => $this->account('1000')];
        $this->lifecycle('bank_account', BankAccount::class, 'account.bank-accounts', $bank, ['bank_name' => 'Other bank', 'opening_balance' => 25]);

        $this->ok($this->post(route('account.bank-accounts.store'), $bank));
        $account = BankAccount::findOrFail($this->last('bank_account')->document_id);
        $this->assertSame('****7777', $this->last('bank_account')->new_values['account_number']);
        $this->mark();
        $this->ok($this->put(route('account.bank-accounts.update', $account), ['account_number' => '111122227777'] + $bank));
        $this->assertSame(['bank_account changed'], $this->recorded());
        $this->assertSame([['account_number' => '****7777'], ['account_number' => '****7777']], [$this->last('bank_account')->old_values, $this->last('bank_account')->new_values]);
    }

    public function test_a_refused_deletion_leaves_no_record(): void
    {
        $used = DB::table('journal_entry_items')->where('created_by', self::COMPANY)->value('account_id');
        $this->delete(route('account.chart-of-accounts.destroy', $used))->assertSessionHas('error');
        $this->assertSame([], $this->recorded());
        $this->assertNotNull(ChartOfAccount::find($used));
    }

    public function test_categories(): void
    {
        foreach (['revenue' => [RevenueCategories::class, '4100'], 'expense' => [ExpenseCategories::class, '5200']] as $kind => [$class, $code]) {
            $this->lifecycle("{$kind}_category", $class, "account.{$kind}-categories", ['category_name' => 'Audit', 'category_code' => 'AUDIT-X',
                'gl_account_id' => null, 'description' => null, 'is_active' => true], ['gl_account_id' => $this->account($code)]);
        }
        $this->lifecycle('petty_cash_category', PettyCashCategory::class, 'petty-cash-management.petty-cash-categories',
            ['name' => 'Audit', 'account_id' => $this->account('5200')], ['name' => 'Audit 2']);
    }

    public function test_currency_rates_and_exchange_accounts(): void
    {
        $rate = ['currency_code' => 'usd', 'exchange_rate' => 3.5, 'effective_date' => '2031-01-01', 'is_active' => true];
        $this->ok($this->post(route('account.currency-rates.store'), $rate));
        $this->assertSame(['currency_rate created'], $this->recorded());
        $this->ok($this->post(route('account.currency-rates.store'), ['exchange_rate' => 3.64] + $rate));
        $this->assertSame(['currency_rate changed'], $this->recorded());
        $this->assertEquals([3.5, 3.64], [$this->last('currency_rate')->old_values['exchange_rate'], $this->last('currency_rate')->new_values['exchange_rate']]);
        $this->ok($this->delete(route('account.currency-rates.destroy', $this->last('currency_rate')->document_id)));
        $this->assertSame(['currency_rate deleted'], $this->recorded());

        company_setting('exchangeGainAccountId', self::COMPANY); // fills the cache of the settings
        $accounts = ['gain_account_id' => $this->account('4100'), 'loss_account_id' => $this->account('5200')];
        $this->ok($this->put(route('account.currency-rates.exchange-accounts'), $accounts));
        $this->assertSame(['setting created', 'setting created'], $this->recorded());
        $this->assertSame((string) $accounts['gain_account_id'], company_setting('exchangeGainAccountId', self::COMPANY));
        $this->ok($this->put(route('account.currency-rates.exchange-accounts'), ['gain_account_id' => $this->account('4200')] + $accounts));
        $this->assertSame(['setting changed'], $this->recorded());
        $this->assertSame('exchangeGainAccountId', $this->last('setting')->document_number);
    }

    public function test_budgets(): void
    {
        $period = ['period_name' => 'Audit period', 'financial_year' => '2031', 'start_date' => '2031-01-01', 'end_date' => '2031-12-31'];
        $this->ok($this->post(route('budget-planner.budget-periods.store'), $period));
        $this->assertSame(['budget_period created'], $this->recorded());
        $periodId = $this->last('budget_period')->document_id;
        $this->ok($this->put(route('budget-planner.budget-periods.update', $periodId), ['period_name' => 'Audit period 2', 'status' => 'draft'] + $period));
        $this->ok($this->post(route('budget-planner.budget-periods.approve', $periodId)));
        $this->ok($this->post(route('budget-planner.budget-periods.active', $periodId)));
        $this->assertSame(['budget_period activated', 'budget_period approved', 'budget_period changed'], $this->recorded());

        $ids = [];
        foreach (['One', 'Two'] as $name) {
            $this->ok($this->post(route('budget-planner.budgets.store'), ['budget_name' => $name, 'period_id' => $periodId, 'budget_type' => 'operational']));
            $ids[] = $this->last('budget')->document_id;
        }
        [$one, $two] = $ids;
        $this->assertSame([$periodId => 'Audit period 2'], $this->last('budget')->labels['period_id']);
        $this->ok($this->put(route('budget-planner.budgets.update', $two), ['budget_name' => 'Two b', 'period_id' => $periodId, 'budget_type' => 'operational']));
        $this->ok($this->post(route('budget-planner.budgets.approve', $two)));
        $this->ok($this->post(route('budget-planner.budgets.active', $two)));
        $this->assertSame(['budget activated', 'budget approved', 'budget changed', 'budget created', 'budget created'], $this->recorded());

        // An allocation is a line of its budget.
        $line = ['budget_id' => $one, 'account_id' => $this->account('5200'), 'allocated_amount' => 500];
        $this->ok($this->post(route('budget-planner.budget-allocations.store'), $line));
        $this->assertSame(['budget changed'], $this->recorded());
        $log = $this->last('budget');
        $this->assertEquals(['approved', 500, [], 500], [$log->new_values['status'], $log->new_values['total_budget_amount'], $log->old_values['allocations'],
            $log->new_values['allocations'][0]['allocated_amount']]);
        $allocation = BudgetAllocation::where('budget_id', $one)->firstOrFail();
        $this->ok($this->put(route('budget-planner.budget-allocations.update', $allocation), ['budget_id' => $two, 'allocated_amount' => 300] + $line));
        $this->assertSame(['budget changed', 'budget changed'], $this->recorded());
        $this->assertEquals([0, 300], [Budget::find($one)->total_budget_amount, Budget::find($two)->total_budget_amount]);
        $this->ok($this->put(route('budget-planner.budget-allocations.update', $allocation), ['budget_id' => $two, 'allocated_amount' => 200] + $line));
        $this->assertSame(['budget changed'], $this->recorded());
        $this->ok($this->delete(route('budget-planner.budget-allocations.destroy', $allocation)));
        $this->assertSame(['budget changed'], $this->recorded());

        $this->ok($this->post(route('budget-planner.budgets.close', $two)));
        $this->assertSame(['budget closed'], $this->recorded());
        $this->ok($this->post(route('budget-planner.budget-periods.close', $periodId)));
        $this->assertSame(['budget closed', 'budget_period closed'], $this->recorded());

        // The database deletes the budgets of a period; each still gets its record.
        $this->ok($this->delete(route('budget-planner.budget-periods.destroy', $periodId)));
        $this->assertSame(['budget deleted', 'budget deleted', 'budget_period deleted'], $this->recorded());
        $this->assertSame(0, Budget::whereIn('id', $ids)->count() + BudgetPeriod::whereKey($periodId)->count());

        $this->ok($this->delete(route('budget-planner.budgets.destroy', $this->make(Budget::class, ['budget_name' => 'Draft', 'status' => 'draft',
            'period_id' => $this->make(BudgetPeriod::class, $period + ['status' => 'active'])->id, 'budget_type' => 'operational', 'total_budget_amount' => 0]))));
        $this->assertSame(['budget deleted'], $this->recorded());
    }
}
