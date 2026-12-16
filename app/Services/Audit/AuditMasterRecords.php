<?php

namespace App\Services\Audit;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Workdo\Account\Models\AccountType;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\CompanyCurrencyRate;
use Workdo\Account\Models\Customer;
use Workdo\Account\Models\ExpenseCategories;
use Workdo\Account\Models\RevenueCategories;
use Workdo\Account\Models\Vendor;
use Workdo\BudgetPlanner\Models\Budget;
use Workdo\BudgetPlanner\Models\BudgetPeriod;
use Workdo\PettyCashManagement\Models\PettyCashCategory;

/**
 * The master records in the audit trail, in the same form as the documents in AuditDocuments. Two more lists are
 * possible: masked: columns of which only the last 4 digits are stored; hidden: columns of which only the fact of a
 * change is stored. company: the column with the company when it is not created_by.
 */
class AuditMasterRecords
{
    private const PARTY_FIELDS = ['user_id', 'company_name', 'contact_person_name', 'contact_person_email', 'contact_person_mobile', 'tax_number',
        'cr_number', 'payment_terms', 'billing_address', 'shipping_address', 'same_as_billing', 'notes'];

    /** The safe part of the login behind a customer or vendor. */
    private const PARTY_LOGIN = ['user' => ['email', 'is_enable_login', 'preferred_currency_code']];

    private const CATEGORY_FIELDS = ['category_name', 'category_code', 'description', 'gl_account_id', 'is_active'];

    public static function definitions(Model $record): array
    {
        return [
            Customer::class => [
                'type' => 'customer',
                'number' => 'customer_code',
                'fields' => ['customer_code', ...self::PARTY_FIELDS, 'electronic_address', 'electronic_address_scheme'],
                'lines' => self::PARTY_LOGIN,
            ],
            Vendor::class => [
                'type' => 'vendor',
                'number' => 'vendor_code',
                'fields' => ['vendor_code', ...self::PARTY_FIELDS],
                'lines' => self::PARTY_LOGIN,
            ],
            ChartOfAccount::class => [
                'type' => 'account',
                'number' => 'account_code',
                'fields' => ['account_code', 'account_name', 'account_type_id', 'parent_account_id', 'level', 'normal_balance', 'opening_balance',
                    'current_balance', 'is_active', 'description'],
            ],
            AccountType::class => [
                'type' => 'account_type',
                'number' => 'code',
                'fields' => ['category_id', 'name', 'code', 'normal_balance', 'description', 'is_active'],
            ],
            RevenueCategories::class => ['type' => 'revenue_category', 'number' => 'category_code', 'fields' => self::CATEGORY_FIELDS],
            ExpenseCategories::class => ['type' => 'expense_category', 'number' => 'category_code', 'fields' => self::CATEGORY_FIELDS],
            PettyCashCategory::class => ['type' => 'petty_cash_category', 'number' => 'name', 'fields' => ['name', 'account_id']],
            CompanyCurrencyRate::class => [
                'type' => 'currency_rate',
                'number' => 'currency_code',
                'fields' => ['currency_code', 'exchange_rate', 'effective_date', 'is_active'],
            ],
            BudgetPeriod::class => [
                'type' => 'budget_period',
                'number' => 'period_name',
                'fields' => ['period_name', 'financial_year', 'start_date', 'end_date', 'status', 'approved_by'],
            ],
            // The spent amounts are missing on purpose: every posted journal moves them.
            Budget::class => [
                'type' => 'budget',
                'number' => 'budget_name',
                'fields' => ['budget_name', 'period_id', 'budget_type', 'total_budget_amount', 'status', 'approved_by'],
                'lines' => ['allocations' => ['account_id', 'allocated_amount']],
            ],
            BankAccount::class => [
                'type' => 'bank_account',
                'number' => 'account_name',
                // Documents move the balance without a record here. It is listed because the form can change it by hand.
                'fields' => ['account_name', 'bank_name', 'branch_name', 'account_type', 'currency_code', 'payment_gateway', 'opening_balance',
                    'current_balance', 'swift_code', 'routing_number', 'is_active', 'gl_account_id'],
                'masked' => ['account_number', 'iban'],
            ],
            User::class => [
                'type' => 'user',
                'number' => 'name',
                'fields' => ['name', 'email', 'mobile_no', 'type', 'is_enable_login', 'is_disable'],
                'hidden' => ['password'],
                // The owner of a company is a user created by the superadmin.
                'company' => $record instanceof User && in_array($record->type, ['company', 'superadmin'], true) ? 'id' : 'created_by',
            ],
        ] + ($record instanceof Setting && AuditSettings::listed((string) $record->key) ? [
            Setting::class => ['type' => 'setting', 'number' => 'key', 'fields' => ['value']],
        ] : []);
    }
}
