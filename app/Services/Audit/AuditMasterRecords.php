<?php

namespace App\Services\Audit;

use App\Models\Setting;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;
use Workdo\Account\Models\AccountType;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\CompanyCurrencyRate;
use Workdo\Account\Models\CostCentre;
use Workdo\Account\Models\FinanceProject;
use Workdo\Account\Models\Customer;
use Workdo\Account\Models\ExpenseCategories;
use Workdo\Account\Models\RevenueCategories;
use Workdo\Account\Models\Vendor;
use Workdo\Assets\Models\Asset;
use Workdo\Assets\Models\AssetDepreciation;
use Workdo\BudgetPlanner\Models\Budget;
use Workdo\BudgetPlanner\Models\BudgetPeriod;
use Workdo\Hrm\Models\Allowance;
use Workdo\Hrm\Models\Deduction;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\EmployeeSalary;
use Workdo\Hrm\Models\Loan;
use Workdo\Hrm\Models\Overtime;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\Pos\Models\PosBillingCounter;
use Workdo\ProductService\Models\ProductServiceCategory;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceTax;
use Workdo\ProductService\Models\ProductServiceUnit;
use Workdo\ProductService\Models\Recipe;
use Workdo\ProductService\Models\StockMovement;
use Workdo\Quotation\Models\QuotationSalesperson;

/**
 * The master records in the audit trail, in the same form as the documents in AuditDocuments. More is possible here:
 * masked: columns of which only the last 4 digits are stored; hidden: columns of which only the fact of a change is
 * stored; sets: relation => name column, of which only the added and removed names are stored; person: the relation to
 * the user whose name is part of the number; company: the column with the company when it is not created_by.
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
                'fields' => ['customer_code', ...self::PARTY_FIELDS, 'electronic_address', 'electronic_address_scheme', 'credit_limit', 'responsible_user_id'],
                'lines' => self::PARTY_LOGIN,
            ],
            Vendor::class => [
                'type' => 'vendor',
                'number' => 'vendor_code',
                'fields' => ['vendor_code', ...self::PARTY_FIELDS, 'allow_bill_before_receipt'],
                'lines' => self::PARTY_LOGIN,
            ],
            QuotationSalesperson::class => ['type' => 'salesperson', 'number' => 'name', 'fields' => ['name', 'email', 'is_active']],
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
            CostCentre::class => ['type' => 'cost_centre', 'number' => 'code', 'fields' => ['code', 'name', 'description', 'is_active']],
            FinanceProject::class => ['type' => 'finance_project', 'number' => 'code', 'fields' => ['code', 'name', 'description', 'status', 'taskly_project_id']],
            \Workdo\DoubleEntry\Models\IfrsLine::class => ['type' => 'ifrs_line', 'number' => 'code', 'fields' => ['statement', 'section', 'code', 'name', 'presentation', 'sort_order']],
            \Workdo\DoubleEntry\Models\IfrsAccountMapping::class => ['type' => 'ifrs_mapping', 'fields' => ['account_id', 'ifrs_line_id']],
            \Workdo\DoubleEntry\Models\IfrsMappingRule::class => ['type' => 'ifrs_mapping_rule', 'fields' => ['category', 'code_prefix', 'ifrs_line_id', 'priority']],
            \Workdo\DoubleEntry\Models\FxRevaluationRate::class => ['type' => 'fx_revaluation_rate', 'number' => 'currency_code', 'fields' => ['rate_date', 'currency_code', 'rate', 'notes']],
            \Workdo\DoubleEntry\Models\FxRevaluationReview::class => ['type' => 'fx_revaluation_review', 'number' => 'document_number', 'fields' => ['document_type', 'document_id', 'document_number', 'reason', 'snapshot']],
            \Workdo\DoubleEntry\Models\FinanceLoan::class => ['type' => 'finance_loan', 'number' => 'number', 'fields' => ['lender', 'reference', 'principal', 'annual_rate', 'start_date', 'first_payment_date', 'instalments', 'frequency', 'method', 'liability_account_id', 'interest_account_id', 'bank_account_id', 'drawdown_journal_id', 'status', 'cancel_reason', 'notes']],
            \Workdo\Account\Models\StatementEmailLog::class => ['type' => 'statement_email', 'number' => 'recipient', 'fields' => ['customer_id', 'recipient', 'start_date', 'end_date', 'status']],
            \Workdo\DoubleEntry\Models\ReportSchedule::class => ['type' => 'report_schedule', 'number' => 'name', 'fields' => ['name', 'report', 'period', 'frequency', 'run_day', 'recipient_ids', 'is_active']],
            \Workdo\DoubleEntry\Models\CloseChecklistTask::class => ['type' => 'close_checklist_task', 'number' => 'name', 'fields' => ['name', 'description', 'owner_id', 'due_days', 'sort', 'is_active']],
            \Workdo\DoubleEntry\Models\CloseChecklistItem::class => ['type' => 'close_checklist_item', 'number' => 'month', 'fields' => ['task_id', 'month', 'task_name', 'status', 'evidence', 'evidence_link', 'month_closed_at_completion', 'completed_by', 'completed_at', 'undone_at', 'undone_by', 'undo_reason']],
            \Workdo\DoubleEntry\Models\CollectionTarget::class => ['type' => 'collection_target', 'number' => 'month', 'fields' => ['user_id', 'month', 'amount']],
            \Workdo\DoubleEntry\Models\FinanceLoanPayment::class => ['type' => 'finance_loan_payment', 'number' => 'reference', 'fields' => ['loan_id', 'payment_date', 'amount', 'reference', 'journal_id', 'notes']],
            \Workdo\DoubleEntry\Models\CwipProject::class => ['type' => 'cwip_project', 'number' => 'number', 'fields' => ['name', 'cwip_account_id', 'asset_account_id', 'asset_category_id', 'expected_completion_date', 'status', 'cancel_reason', 'notes']],
            \Workdo\DoubleEntry\Models\GroupReportingGrant::class => ['type' => 'group_reporting_grant', 'fields' => ['grantee_company_id', 'notes', 'revoked_at']],
            \Workdo\DoubleEntry\Models\CwipCost::class => ['type' => 'cwip_cost', 'fields' => ['project_id', 'source_type', 'source_id', 'source_line_id', 'source_amount', 'notes']],
            \Workdo\DoubleEntry\Models\PeriodSchedule::class => ['type' => 'period_schedule', 'number' => 'number', 'fields' => ['type', 'source_type', 'source_line_id', 'source_amount', 'amount', 'start_date', 'end_date', 'method', 'balance_account_id', 'pl_account_id', 'status', 'cancel_reason', 'notes']],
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
            \Workdo\Account\Models\VendorBankAccount::class => [
                'type' => 'vendor_bank_account',
                'number' => 'bank_name',
                'fields' => ['vendor_id', 'bank_name', 'account_name', 'swift_code', 'currency_code', 'is_active', 'entered_by', 'trusted_by', 'trusted_at'],
                'masked' => ['account_number', 'iban'],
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
                'sets' => ['roles' => 'name'],
                'hidden' => ['password'],
                // The owner of a company is a user created by the superadmin.
                'company' => $record instanceof User && in_array($record->type, ['company', 'superadmin'], true) ? 'id' : 'created_by',
            ],
            Role::class => ['type' => 'role', 'number' => 'label', 'fields' => ['name', 'label'], 'sets' => ['permissions' => 'name']],
            Employee::class => [
                'type' => 'employee',
                'number' => 'employee_id',
                'person' => 'user',
                'fields' => ['employee_id', 'user_id', 'gender', 'nationality_code', 'date_of_joining', 'employment_type', 'shift', 'branch_id', 'department_id', 'designation_id'],
                'hidden' => ['date_of_birth', 'passport_number', 'qid_number', 'saudi_identity_number', 'tax_payer_id', 'address_line_1', 'address_line_2',
                    'city', 'state', 'country', 'country_code', 'postal_code', 'zone_number', 'street_number', 'building_number', 'street_name', 'district',
                    'secondary_number', 'emergency_contact_name', 'emergency_contact_relationship', 'emergency_contact_number', 'bank_name',
                    'account_holder_name', 'account_number', 'bank_identifier_code', 'bank_branch'],
            ],
            EmployeeSalary::class => [
                'type' => 'employee_salary',
                'number' => 'employee_id',
                'person' => 'user',
                'fields' => ['basic_salary', 'hours_per_day', 'days_per_week', 'rate_per_hour'],
                'restricted' => true,
            ],
            Allowance::class => [
                'type' => 'allowance',
                'person' => 'user',
                'fields' => ['employee_id', 'allowance_type_id', 'type', 'amount'],
                'restricted' => true,
            ],
            Deduction::class => [
                'type' => 'deduction',
                'person' => 'employee',
                'fields' => ['employee_id', 'deduction_type_id', 'type', 'amount'],
                'restricted' => true,
            ],
            Loan::class => [
                'type' => 'loan',
                'person' => 'employee',
                'fields' => ['title', 'employee_id', 'loan_type_id', 'type', 'amount', 'start_date', 'end_date', 'reason'],
                'restricted' => true,
            ],
            Overtime::class => [
                'type' => 'overtime',
                'person' => 'employee',
                'fields' => ['title', 'employee_id', 'total_days', 'hours', 'rate', 'start_date', 'end_date', 'notes', 'status'],
                'restricted' => true,
            ],
        ] + ($record instanceof Setting && AuditSettings::listed((string) $record->key) ? [
            Setting::class => ['type' => 'setting', 'number' => 'key', 'fields' => ['value']],
        ] : []);
    }
}
