<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Support\Str;

/** Turns audit records into words for the screen, the PDF and the Excel file, in the language of the user. */
class AuditPresenter
{
    /** Columns that hold 0 or 1, besides every is_ column. */
    private const YES_NO = ['same_as_billing', 'converted_to_invoice'];

    /** Columns whose value is a code such as partially_paid. */
    private const CODES = ['status', 'order_status', 'billing_status', 'type', 'discount_type', 'document_discount_type', 'payment_mode', 'gender',
        'employment_type', 'normal_balance', 'account_type', 'budget_type', 'depreciation_method', 'permissions', 'roles', 'record_type', 'action', 'source'];

    /** Petty cash stores numbers as codes. */
    private const NUMBER_CODES = [
        'petty_cash_fund' => ['status' => ['Draft', 'Approved']],
        'petty_cash_request' => ['status' => ['Pending', 'Approved', 'Rejected', 'Draft', 'Returned']],
        'petty_cash_reimbursement' => ['status' => ['Pending', 'Approved', 'Rejected']],
        'petty_cash_expense' => ['status' => ['Pending', 'Approved', 'Rejected'], 'type' => ['Reimbursement', 'Petty Cash']],
    ];

    /** Field names that would not read well when made from the column name. */
    private const FIELDS = [
        'categorie_id' => 'Category', 'pettycash_id' => 'Petty Cash Fund', 'pettycash_number' => 'Fund Number', 'mobile_no' => 'Mobile Number',
        'is_enable_login' => 'Login Allowed', 'is_disable' => 'Login Disabled', 'is_active' => 'Active', 'is_bulk' => 'Bulk Request', 'iban' => 'IBAN',
        'sku' => 'SKU', 'cr_number' => 'CR Number', 'qid_number' => 'QID Number', 'gl_account_id' => 'GL Account', 'terms' => 'Terms and Conditions',
        'parent_quotation_id' => 'Earlier Version', 'invoice_id' => 'Invoice', 'original_pos_id' => 'POS Sale', 'base_amount' => 'Amount in Company Currency',
        'user' => 'Login', 'items' => 'Lines', 'lines' => 'Lines',
        'pos_date' => 'Sale Date', 'original_pos_item_id' => 'Original Sale Line', 'line_no' => 'Line Number', 'is_payroll_paid' => 'Payroll Paid',
        'chart_of_account_id' => 'Account', 'converted_to_invoice' => 'Converted to Invoice', 'preferred_currency_code' => 'Preferred Currency',
        'nationality_code' => 'Nationality',
    ];

    /** The filters in the record of an export. */
    private const EXPORT_FIELDS = ['format', 'records', 'from', 'to', 'timezone', 'user_id', 'type', 'action', 'number', 'source'];

    public function __construct(private AuditLabels $labels = new AuditLabels()) {}

    /** Record types, for the list and the filter. */
    public static function types(): array
    {
        return [
            'sales_invoice' => __('Sales Invoice'), 'quotation' => __('Quotation'), 'sales_return' => __('Sales Return'), 'credit_note' => __('Credit Note'),
            'customer_payment' => __('Customer Payment'), 'retainer' => __('Retainer'), 'retainer_payment' => __('Retainer Payment'),
            'purchase_invoice' => __('Bill'), 'purchase_order' => __('Purchase Order'), 'goods_receipt' => __('Goods Receipt'), 'stock_count' => __('Stock Count'), 'purchase_return' => __('Purchase Return'),
            'debit_note' => __('Debit Note'), 'vendor_payment' => __('Vendor Payment'),
            'expense' => __('Expense'), 'revenue' => __('Revenue'), 'bank_transfer' => __('Bank Transfer'), 'bank_transaction' => __('Bank Transaction'),
            'bank_reconciliation' => __('Bank Reconciliation'), 'journal_entry' => __('Journal Entry'),
            'petty_cash_fund' => __('Petty Cash Fund'), 'petty_cash_request' => __('Petty Cash Request'),
            'petty_cash_reimbursement' => __('Petty Cash Reimbursement'), 'petty_cash_expense' => __('Petty Cash Expense'), 'petty_cash_correction' => __('Petty Cash Correction'),
            'pos_sale' => __('POS Sale'), 'pos_return' => __('POS Return'), 'stock_transfer' => __('Stock Transfer'), 'stock_adjustment' => __('Stock Adjustment'),
            'opening_stock' => __('Opening Stock'), 'asset_disposal' => __('Asset Disposal'),
            'customer' => __('Customer'), 'vendor' => __('Vendor'), 'salesperson' => __('Salesperson'),
            'account' => __('Account'), 'account_type' => __('Account Type'), 'cost_centre' => __('Cost Centre'), 'finance_project' => __('Project'), 'ifrs_line' => __('IFRS Statement Line'), 'ifrs_mapping' => __('IFRS Account Mapping'), 'ifrs_mapping_rule' => __('IFRS Mapping Rule'), 'period_schedule' => __('Accrual or Deferral Schedule'), 'finance_loan' => __('Loan'), 'finance_loan_payment' => __('Loan Repayment'), 'cwip_project' => __('CWIP Project'), 'cwip_cost' => __('CWIP Cost Line'), 'group_reporting_grant' => __('Group Reporting Access'), 'close_checklist_task' => __('Close Checklist Task'), 'close_checklist_item' => __('Close Checklist Record'), 'report_schedule' => __('Scheduled Report Email'), 'statement_email' => __('Customer Statement Email'), 'fx_revaluation_rate' => __('FX Closing Rate'), 'fx_revaluation_review' => __('FX Revaluation Review'), 'bank_account' => __('Bank Account'), 'collection_target' => __('Collection Target'), 'vendor_bank_account' => __('Vendor Bank Account'), 'depreciation_posting' => __('Depreciation Posting'), 'asset_category' => __('Asset Category'), 'gl_budget' => __('Budget'),
            'revenue_category' => __('Revenue Category'), 'expense_category' => __('Expense Category'), 'petty_cash_category' => __('Petty Cash Category'),
            'currency_rate' => __('Currency Rate'), 'budget_period' => __('Budget Period'), 'budget' => __('Budget'), 'year_end_close' => __('Year-End Close'),
            'product' => __('Product or Service'), 'product_category' => __('Product Category'), 'product_unit' => __('Product Unit'), 'tax' => __('Tax'),
            'recipe' => __('Recipe'), 'warehouse' => __('Warehouse'), 'asset' => __('Asset'), 'asset_depreciation' => __('Asset Depreciation'),
            'billing_counter' => __('Billing Counter'),
            'user' => __('User'), 'role' => __('Role'), 'employee' => __('Employee'), 'setting' => __('Company Setting'),
            'payroll' => __('Payroll'), 'payroll_entry' => __('Payslip'), 'employee_salary' => __('Employee Salary'), 'allowance' => __('Allowance'),
            'deduction' => __('Deduction'), 'loan' => __('Loan'), 'overtime' => __('Overtime'),
            'accounting_period' => __('Accounting Period'), 'company_setup' => __('Company Setup'), 'zoho_import' => __('Zoho Import'), 'petty_cash_import' => __('Petty Cash Import'),
            'currency_backfill' => __('Currency Update'), 'audit_trail' => __('Audit Trail'),
        ];
    }

    /** Actions, for the list and the filter. */
    public static function actions(): array
    {
        return [
            'created' => __('Created'), 'changed' => __('Changed'), 'deleted' => __('Deleted'), 'submitted' => __('Submitted'), 'approved' => __('Approved'),
            'rejected' => __('Rejected'), 'returned' => __('Returned'), 'posted' => __('Posted'), 'reverted_to_draft' => __('Back to Draft'),
            'sent' => __('Sent'), 'accepted' => __('Accepted'), 'issued' => __('Issued'), 'closed' => __('Closed'), 'cancelled' => __('Cancelled'),
            'completed' => __('Completed'), 'failed' => __('Failed'), 'converted_to_invoice' => __('Converted to Invoice'), 'received' => __('Received'),
            'conversion_undone' => __('Conversion Undone'), 'payment_applied' => __('Payment Applied'), 'applied' => __('Applied'),
            'deposit_applied' => __('Deposit Applied'), 'cleared' => __('Cleared'), 'reconciled' => __('Reconciled'), 'undone' => __('Undone'),
            'reversed' => __('Reversed'), 'voided' => __('Voided'), 'processed' => __('Processed'), 'paid' => __('Paid'),
            'payslip_deleted' => __('Payslip Deleted'), 'spending_added' => __('Spending Added'), 'spending_returned' => __('Spending Returned'), 'spending_corrected' => __('Spending Corrected'), 'corrected' => __('Corrected'),
            'stock_deleted' => __('Stock Deleted'), 'activated' => __('Activated'), 'set' => __('Set'), 'imported' => __('Imported'),
            'password_changed' => __('Password Changed'), 'password_reset' => __('Password Reset'), 'transferred' => __('Transferred'),
            'promoted' => __('Promoted'), 'set_up' => __('Set Up'), 'opened' => __('Opened'), 'exported' => __('Exported'), 'reopened' => __('Reopened'),
        ];
    }

    public static function sources(): array
    {
        return ['screen' => __('Screen'), 'import' => __('Import'), 'api' => __('Mobile App'), 'system' => __('System')];
    }

    public function type(string $type): string
    {
        return self::types()[$type] ?? __(Str::headline($type));
    }

    public function action(string $action): string
    {
        return self::actions()[$action] ?? __(Str::headline($action));
    }

    public function source(string $source): string
    {
        return self::sources()[$source] ?? __(Str::headline($source));
    }

    public function field(string $field): string
    {
        return __(self::FIELDS[$field] ?? Str::headline(preg_replace('/_ids?$/', '', $field)));
    }

    /**
     * What changed, in the order of the form. One entry for each field:
     * value: old, new; set: removed, added (lists); lines: columns, rows [state: same|removed|added, cells].
     */
    public function changes(AuditLog $log, array $names): array
    {
        [$old, $new] = [$log->old_values ?? [], $log->new_values ?? []];
        // The database does not keep the order of the fields.
        $fields = $this->inOrder(array_keys($old + $new), $log->document_type === 'audit_trail' ? self::EXPORT_FIELDS : AuditDocuments::fieldNames($log->document_type));

        $changes = [];
        foreach ($fields as $field) {
            [$before, $after] = [$old[$field] ?? null, $new[$field] ?? null];
            $change = ['field' => $field, 'label' => $this->field($field)];
            if ($this->isRows($before) || $this->isRows($after)) {
                $changes[] = $change + ['kind' => 'lines'] + $this->lines($log->document_type, $before ?? [], $after ?? [], $names);
            } elseif (is_array($before) || is_array($after)) {
                $changes[] = $change + ['kind' => 'set', 'removed' => $this->members($field, $before), 'added' => $this->members($field, $after)];
            } elseif ($before === AuditTrail::HIDDEN || $after === AuditTrail::HIDDEN) {
                $changes[] = $change + ['kind' => 'value', 'old' => $before === null ? null : __('Not shown'), 'new' => $after === null ? null : __('Not shown')];
            } else {
                $changes[] = $change + ['kind' => 'value', 'old' => $this->value($log->document_type, $field, $before, $names),
                    'new' => $this->value($log->document_type, $field, $after, $names)];
            }
        }

        return $changes;
    }

    /** The old and the new side of a record as text, one field on each line, for PDF and Excel. */
    public function texts(AuditLog $log, array $names, int $limit): array
    {
        $sides = ['old' => [], 'new' => []];
        foreach ($this->changes($log, $names) as $change) {
            foreach (['old' => 'removed', 'new' => 'added'] as $side => $state) {
                $text = match ($change['kind']) {
                    'value' => (string) $change[$side],
                    'set' => implode(', ', $change[$state]),
                    'lines' => implode('', array_map(
                        fn ($row) => "\n- ".implode(', ', array_filter(array_map(
                            fn ($column, $cell) => $cell === null ? null : "{$column}: {$cell}", $change['columns'], $row['cells']))),
                        array_filter($change['rows'], fn ($row) => $row['state'] === $state)
                    )),
                };
                if ($text !== '') {
                    $sides[$side][] = $change['label'].': '.$text;
                }
            }
        }

        return array_map(function ($lines) use ($limit) {
            $text = implode("\n", $lines);

            return mb_strlen($text) > $limit ? mb_substr($text, 0, $limit).'… '.__('(shortened)') : $text;
        }, $sides);
    }

    private function inOrder(array $names, array $order): array
    {
        $order = array_flip($order);
        usort($names, fn ($a, $b) => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));

        return $names;
    }

    /** Is it a list of lines, such as the lines of an invoice? */
    private function isRows(mixed $value): bool
    {
        return is_array($value) && array_is_list($value) && is_array($value[0] ?? null);
    }

    private function lines(string $type, array $old, array $new, array $names): array
    {
        $columns = [];
        foreach ([...$old, ...$new] as $row) {
            $columns += array_filter($row, fn ($value) => $value !== null && $value !== '');
        }
        $columns = $this->inOrder(array_keys($columns), AuditDocuments::lineNames($type));

        // A line has no number that stays, so a line that is equal on both sides is one that did not change.
        $key = function (array $row) {
            ksort($row);

            return json_encode($row);
        };
        $left = array_count_values(array_map($key, $new));
        $rows = [];
        foreach ($old as $row) {
            $same = ($left[$key($row)] ?? 0) > 0;
            if ($same) {
                $left[$key($row)]--;
            }
            $rows[] = [$same ? 'same' : 'removed', $row];
        }
        foreach ($new as $row) {
            if (($left[$key($row)] ?? 0) > 0) {
                $left[$key($row)]--;
                $rows[] = ['added', $row];
            }
        }

        return [
            'columns' => array_map(fn ($column) => $this->field($column), $columns),
            'rows' => array_map(fn ($line) => ['state' => $line[0], 'cells' => array_map(
                fn ($column) => $this->value($type, $column, $line[1][$column] ?? null, $names), $columns)], $rows),
        ];
    }

    /** The members of a list, such as the permissions of a role; a list inside a list keeps its own name. */
    private function members(string $field, mixed $value): array
    {
        $members = [];
        foreach ((array) ($value ?? []) as $name => $member) {
            $text = is_array($member) ? implode(', ', $this->members($field, $member)) : $this->word($field, $member);
            $members[] = is_int($name) ? $text : $this->field($name).': '.$text;
        }

        return $members;
    }

    private function word(string $field, mixed $value): string
    {
        $isCode = in_array($field, self::CODES, true) && is_string($value) && preg_match('/^[a-z][a-z0-9_-]*$/', $value);

        return $isCode ? __(Str::headline($value)) : (string) $value;
    }

    private function value(string $type, string $field, mixed $value, array $names): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        if (is_array($value)) {
            return implode(', ', $this->members($field, $value));
        }
        if (is_bool($value) || str_starts_with($field, 'is_') || in_array($field, self::YES_NO, true)) {
            return $value ? __('Yes') : __('No');
        }
        if (isset(self::NUMBER_CODES[$type][$field][$value])) {
            return __(self::NUMBER_CODES[$type][$field][$value]);
        }
        if ($this->labels->pointsToRecord($type, $field)) {
            $ids = $field === 'tax_ids' ? (array) json_decode((string) $value, true) : [$value];

            return implode(', ', array_map(fn ($id) => $names[$field][$id] ?? (is_numeric($id) ? '#'.$id : (string) $id), $ids)) ?: null;
        }

        $value = (string) $value;
        // Addresses are stored as JSON.
        if (str_starts_with($value, '{') && is_array($parts = json_decode($value, true))) {
            return implode(', ', array_filter($parts, fn ($part) => is_scalar($part) && trim((string) $part) !== '')) ?: null;
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2}) 00:00:00$/', $value, $date)) {
            return $date[1];
        }
        // Descriptions can come from a text editor.
        if (preg_match('/<[a-z\/][^>]*>/i', $value)) {
            $value = trim(html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/li|\/div)[^>]*>/i', "\n", $value)), ENT_QUOTES));
        }

        return $value === '' ? null : $this->word($field, $value);
    }
}
