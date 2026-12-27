<?php

namespace App\Services\Audit;

use Illuminate\Support\Facades\DB;

/**
 * The names behind the ids in an audit record: ['customer_id' => [105 => 'Name']]. Only rows of the same company are
 * read, so an id of another company never shows a name. An id without a name is simply missing in the result.
 */
class AuditLabels
{
    private const USER = ['users', 'name'];

    private const ACCOUNT = ['chart_of_accounts', 'account_code', 'account_name'];

    private const BANK = ['bank_accounts', 'account_name'];

    private const WAREHOUSE = ['warehouses', 'name'];

    private const PURCHASE_INVOICE = ['purchase_invoices', 'invoice_number'];

    private const PETTY_CATEGORY = ['petty_cash_categories', 'name'];

    /** Column => table and the columns that make the name. */
    private const FIELDS = [
        'customer_id' => self::USER, 'vendor_id' => self::USER, 'contact_id' => self::USER, 'user_id' => self::USER, 'employee_id' => self::USER,
        'approved_by' => self::USER, 'voided_by' => self::USER, 'undone_by' => self::USER,
        'salesperson_id' => ['quotation_salespersons', 'name'],
        'account_id' => self::ACCOUNT, 'chart_of_account_id' => self::ACCOUNT, 'gl_account_id' => self::ACCOUNT, 'revenue_account_id' => self::ACCOUNT,
        'cost_centre_id' => ['cost_centres', 'code', 'name'],
        'project_id' => ['finance_projects', 'code', 'name'],
        'parent_account_id' => self::ACCOUNT,
        'account_type_id' => ['account_types', 'name'],
        'period_id' => ['budget_periods', 'period_name'],
        'bank_account_id' => self::BANK, 'from_account_id' => self::BANK, 'to_account_id' => self::BANK,
        'warehouse_id' => self::WAREHOUSE, 'from_warehouse' => self::WAREHOUSE, 'to_warehouse' => self::WAREHOUSE,
        'product_id' => ['product_service_items', 'name'],
        'ingredient_id' => ['product_service_items', 'name'],
        'tax_ids' => ['product_service_taxes', 'tax_name'],
        'location_id' => ['asset_locations', 'name'],
        'asset_id' => ['assets', 'name'],
        'billing_counter_id' => ['pos_billing_counters', 'name'],
        'quotation_id' => ['sales_quotations', 'quotation_number'],
        'parent_quotation_id' => ['sales_quotations', 'quotation_number'],
        'invoice_id' => ['sales_invoices', 'invoice_number'],
        'original_invoice_id' => ['sales_invoices', 'invoice_number'],
        'return_id' => ['sales_invoice_returns', 'return_number'],
        'credit_note_id' => ['credit_notes', 'credit_note_number'],
        'debit_note_id' => ['debit_notes', 'debit_note_number'],
        'retainer_id' => ['sales_retainers', 'retainer_number'],
        'original_pos_id' => ['pos', 'sale_number'],
        'journal_entry_id' => ['journal_entries', 'journal_number'],
        'reversal_of_id' => ['journal_entries', 'journal_number'],
        'payroll_id' => ['payrolls', 'title'],
        'pettycash_id' => ['petty_cashes', 'pettycash_number'],
        'request_id' => ['petty_cash_requests', 'request_number'],
        'reimbursement_id' => ['petty_cash_reimbursements', 'reimbursement_number'],
        'categorie_id' => self::PETTY_CATEGORY,
        'branch_id' => ['branches', 'branch_name'],
        'department_id' => ['departments', 'department_name'],
        'designation_id' => ['designations', 'designation_name'],
        'allowance_type_id' => ['allowance_types', 'name'],
        'deduction_type_id' => ['deduction_types', 'name'],
        'loan_type_id' => ['loan_types', 'name'],
    ];

    /** Columns that point to another table in some document types, or to none (null). */
    private const BY_TYPE = [
        'purchase_return' => ['original_invoice_id' => self::PURCHASE_INVOICE],
        'debit_note' => ['invoice_id' => self::PURCHASE_INVOICE, 'return_id' => ['purchase_returns', 'return_number']],
        'vendor_payment' => ['invoice_id' => self::PURCHASE_INVOICE],
        'account_type' => ['category_id' => ['account_categories', 'name']],
        'product' => ['category_id' => ['product_service_categories', 'name'], 'unit' => ['product_service_units', 'unit_name']],
        'asset' => ['category_id' => ['assets_categories', 'name'], 'vendor_id' => ['vendors', 'company_name']],
        'expense' => ['category_id' => ['expense_categories', 'category_name']],
        'revenue' => ['category_id' => ['revenue_categories', 'category_name']],
        // The employee_id of an employee is the code on the screen, not an id.
        'employee' => ['employee_id' => null, 'shift' => ['shifts', 'shift_name']],
        'petty_cash_request' => ['category_id' => self::PETTY_CATEGORY],
        // CWIP costs point to their own CWIP project; finance lines point to finance_projects (the default).
        'cwip_cost' => ['project_id' => ['cwip_projects', 'number', 'name']],
        'petty_cash_reimbursement' => ['category_id' => self::PETTY_CATEGORY],
    ];

    /** Does the column hold the id of another record? */
    public function pointsToRecord(string $type, string $field): bool
    {
        return isset(((self::BY_TYPE[$type] ?? []) + self::FIELDS)[$field]);
    }

    /** $values: the old and the new values of a record; lines are lists of rows inside them. */
    public function find(string $type, int $companyId, array ...$values): array
    {
        $sources = array_filter((self::BY_TYPE[$type] ?? []) + self::FIELDS);
        $ids = [];
        foreach ($values as $fields) {
            $rows = [$fields];
            foreach ($fields as $value) {
                if (is_array($value)) {
                    $rows = [...$rows, ...array_filter($value, 'is_array')];
                }
            }
            foreach ($rows as $row) {
                foreach (array_intersect_key($row, $sources) as $field => $value) {
                    // tax_ids is a JSON list of ids.
                    foreach ($field === 'tax_ids' ? (array) json_decode((string) $value, true) : [$value] as $id) {
                        if (is_numeric($id) && $id > 0) {
                            $ids[$field][(int) $id] = true;
                        }
                    }
                }
            }
        }

        // One query for each table, also when several columns point to it.
        $tables = [];
        foreach ($ids as $field => $wanted) {
            $tables[$sources[$field][0]] = ($tables[$sources[$field][0]] ?? []) + $wanted;
        }
        $names = [];
        foreach ($ids as $field => $wanted) {
            $table = $sources[$field][0];
            $names[$table] ??= $this->names($sources[$field], $companyId, array_keys($tables[$table]));
        }

        return array_filter(array_map(
            fn ($field) => array_intersect_key($names[$sources[$field][0]], $ids[$field]),
            array_combine(array_keys($ids), array_keys($ids))
        ));
    }

    private function names(array $source, int $companyId, array $ids): array
    {
        $columns = array_slice($source, 1);

        return DB::table($source[0])->whereIn('id', $ids)
            ->where(fn ($query) => $query->where('created_by', $companyId)
                // The owner of the company is a user that the superadmin created.
                ->when($source[0] === 'users', fn ($owner) => $owner->orWhere('id', $companyId)))
            ->get(['id', ...$columns])
            ->mapWithKeys(fn ($row) => [$row->id => trim(implode(' ', array_map(fn ($column) => $row->{$column}, $columns)))])
            ->filter(fn ($name) => $name !== '')->all();
    }
}
