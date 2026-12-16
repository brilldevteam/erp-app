<?php

namespace App\Services\Audit;

use App\Models\Setting;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Workdo\Account\Models\AccountType;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\CompanyCurrencyRate;
use Workdo\Account\Models\Customer;
use Workdo\Account\Models\ExpenseCategories;
use Workdo\Account\Models\RevenueCategories;
use Workdo\Account\Models\Vendor;
use Workdo\Assets\Models\Asset;
use Workdo\Assets\Models\AssetDepreciation;
use Workdo\BudgetPlanner\Models\Budget;
use Workdo\BudgetPlanner\Models\BudgetPeriod;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\Pos\Models\PosBillingCounter;
use Workdo\ProductService\Models\ProductServiceCategory;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceTax;
use Workdo\ProductService\Models\ProductServiceUnit;
use Workdo\ProductService\Models\Recipe;
use Workdo\ProductService\Models\StockMovement;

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
            // Stock is not listed here: a change by hand is a stock_adjustment, every other change belongs to its document.
            ProductServiceItem::class => [
                'type' => 'product',
                'number' => 'name',
                'fields' => ['name', 'sku', 'type', 'category_id', 'unit', 'tax_ids', 'sale_price', 'purchase_price', 'description', 'long_description', 'is_active'],
            ],
            ProductServiceTax::class => ['type' => 'tax', 'number' => 'tax_name', 'fields' => ['tax_name', 'rate']],
            ProductServiceUnit::class => ['type' => 'product_unit', 'number' => 'unit_name', 'fields' => ['unit_name']],
            ProductServiceCategory::class => ['type' => 'product_category', 'number' => 'name', 'fields' => ['name', 'color']],
            Recipe::class => [
                'type' => 'recipe',
                'fields' => ['product_id', 'yield_quantity', 'is_active', 'notes'],
                'lines' => ['items' => ['ingredient_id', 'quantity', 'unit', 'waste_percent']],
            ],
            StockMovement::class => [
                'type' => 'stock_adjustment',
                'fields' => ['product_id', 'warehouse_id', 'quantity', 'unit_cost', 'total_cost', 'reason', 'notes', 'movement_date'],
            ],
            Warehouse::class => [
                'type' => 'warehouse',
                'number' => 'name',
                'fields' => ['name', 'address', 'city', 'zip_code', 'phone', 'email', 'is_active'],
            ],
            Asset::class => [
                'type' => 'asset',
                'number' => 'name',
                'fields' => ['name', 'category_id', 'serial_code', 'purchase_date', 'supported_date', 'quantity', 'unit_price', 'purchase_cost',
                    'warranty_period', 'location_id', 'vendor_id', 'purchase_voucher_no', 'description'],
            ],
            // The accumulated amount and the book value are missing on purpose: they grow with every day.
            AssetDepreciation::class => [
                'type' => 'asset_depreciation',
                'fields' => ['asset_id', 'depreciation_method', 'useful_life_years', 'salvage_value', 'depreciation_start_date', 'annual_depreciation', 'notes'],
            ],
            PosBillingCounter::class => [
                'type' => 'billing_counter',
                'number' => 'code',
                'fields' => ['name', 'code', 'status', 'description', 'bank_account_id'],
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
