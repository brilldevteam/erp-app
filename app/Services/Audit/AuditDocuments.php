<?php

namespace App\Services\Audit;

use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceReturn;
use App\Models\Transfer;
use Illuminate\Database\Eloquent\Model;
use Workdo\Account\Models\BankReconciliation;
use Workdo\Account\Models\BankTransaction;
use Workdo\Account\Models\BankTransfer;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\CustomerPayment;
use Workdo\Account\Models\DebitNote;
use Workdo\Account\Models\Expense;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\Revenue;
use Workdo\Account\Models\VendorPayment;
use Workdo\Assets\Models\AssetDisposal;
use Workdo\Hrm\Models\Payroll;
use Workdo\Hrm\Models\PayrollEntry;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashCorrection;
use Workdo\PettyCashManagement\Models\PettyCashExpense;
use Workdo\PettyCashManagement\Models\PettyCashReimbursement;
use Workdo\PettyCashManagement\Models\PettyCashRequest;
use Workdo\Pos\Models\Pos;
use Workdo\Pos\Models\PosReturn;
use Workdo\PurchaseOrder\Models\GoodsReceipt;
use Workdo\ProductService\Models\StockCount;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\Quotation\Models\SalesQuotation;
use Workdo\Retainer\Models\SalesRetainer;
use Workdo\Retainer\Models\SalesRetainerPayment;

/**
 * The documents in the audit trail and the fields stored for each. Only listed fields are stored,
 * so a new column is never recorded by accident. Never list passwords, keys or tokens.
 *
 * type: name in the audit trail; number: column with the document number; fields: header columns;
 * lines: relation => columns; restricted: salary data. Master records are listed in AuditMasterRecords.
 */
class AuditDocuments
{
    private const RETURN_FIELDS = ['warehouse_id', 'original_invoice_id', 'reason', 'status', 'currency_code', 'exchange_rate', 'subtotal',
        'discount_amount', 'tax_amount', 'total_amount', 'base_amount', 'notes'];

    private const RETURN_LINES = ['product_id', 'original_invoice_item_id', 'original_quantity', 'return_quantity', 'unit_price', 'discount_amount',
        'tax_percentage', 'tax_amount', 'total_amount', 'reason'];

    private const NOTE_FIELDS = ['invoice_id', 'return_id', 'cost_centre_id', 'reason', 'status', 'currency_code', 'exchange_rate', 'subtotal', 'discount_amount',
        'tax_amount', 'total_amount', 'base_amount', 'applied_amount', 'balance_amount', 'approved_by', 'notes'];

    private const NOTE_LINES = ['product_id', 'quantity', 'unit_price', 'discount_amount', 'tax_percentage', 'tax_amount', 'total_amount'];

    private const PAYMENT_FIELDS = ['payment_number', 'payment_date', 'payment_mode', 'bank_account_id', 'reference_number', 'payment_amount',
        'currency_code', 'exchange_rate', 'base_amount', 'status', 'notes'];

    private const ALLOCATION_LINES = ['invoice_id', 'allocated_amount', 'carrying_base_amount', 'settlement_base_amount', 'exchange_difference'];

    private const ENTRY_FIELDS = ['category_id', 'cost_centre_id', 'project_id', 'bank_account_id', 'chart_of_account_id', 'reference_number', 'amount', 'currency_code', 'exchange_rate',
        'base_amount', 'status', 'description', 'approved_by'];

    private static function definitions(Model $document): array
    {
        return [
            SalesInvoice::class => [
                'type' => 'sales_invoice',
                'number' => 'invoice_number',
                'fields' => ['invoice_number', 'quotation_id', 'sales_order_reference', 'invoice_date', 'due_date', 'customer_id', 'salesperson_id',
                    'warehouse_id', 'type', 'status', 'revenue_account_id', 'cost_centre_id', 'currency_code', 'exchange_rate', 'subtotal', 'discount_amount', 'tax_amount',
                    'total_amount', 'base_amount', 'paid_amount', 'balance_amount', 'payment_terms', 'subject', 'notes'],
                'lines' => ['items' => ['product_id', 'item_name', 'project_id', 'description', 'quantity', 'unit_price', 'discount_type', 'discount_value',
                    'discount_amount', 'tax_percentage', 'tax_amount', 'total_amount']],
            ],
            SalesQuotation::class => [
                'type' => 'quotation',
                'number' => 'quotation_number',
                'fields' => ['quotation_number', 'revision_number', 'parent_quotation_id', 'quotation_date', 'due_date', 'customer_id', 'salesperson_id',
                    'warehouse_id', 'type', 'status', 'currency_code', 'exchange_rate', 'subtotal', 'discount_amount', 'tax_amount', 'total_amount',
                    'base_amount', 'converted_to_invoice', 'invoice_id', 'payment_terms', 'subject', 'notes', 'terms'],
                'lines' => ['items' => ['product_id', 'item_name', 'description', 'quantity', 'unit_price', 'discount_type', 'discount_value',
                    'discount_percentage', 'discount_amount', 'tax_percentage', 'tax_amount', 'total_amount']],
            ],
            PurchaseOrder::class => [
                'type' => 'purchase_order',
                'number' => 'purchase_order_number',
                'fields' => ['purchase_order_number', 'vendor_id', 'warehouse_id', 'vendor_reference', 'vendor_quotation_number', 'order_date',
                    'expected_delivery_date', 'order_status', 'billing_status', 'currency_code', 'exchange_rate', 'subtotal', 'line_discount_amount',
                    'document_discount_type', 'document_discount_value', 'document_discount_amount', 'tax_amount', 'shipping_amount',
                    'adjustment_amount', 'total_amount', 'base_amount', 'billing_address', 'delivery_address', 'notes', 'terms'],
                'lines' => [
                    'items' => ['product_id', 'item_name', 'description', 'unit', 'quantity', 'unit_price', 'discount_type', 'discount_value',
                        'discount_amount', 'subtotal', 'tax_amount', 'total_amount'],
                    'approvals' => ['status', 'comment'],
                ],
                'sets' => ['attachments' => 'name', 'bills' => 'invoice_number'],
            ],
            StockCount::class => [
                'type' => 'stock_count',
                'number' => 'count_number',
                'fields' => ['count_number', 'warehouse_id', 'count_date', 'status', 'notes', 'valuation_method', 'posting_mode', 'journal_entry_id',
                    'reversal_journal_id', 'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'reversed_by', 'reversed_at', 'reverse_reason',
                    'cancelled_by', 'cancelled_at', 'cancel_reason'],
                'lines' => ['lines' => ['product_id', 'counted_quantity', 'system_quantity', 'difference', 'unit_cost', 'value']],
            ],
            GoodsReceipt::class => [
                'type' => 'goods_receipt',
                'number' => 'receipt_number',
                'fields' => ['receipt_number', 'type', 'purchase_order_id', 'return_of_id', 'vendor_id', 'warehouse_id', 'receipt_date', 'status',
                    'vendor_reference', 'notes', 'received_by', 'received_at', 'cancelled_by', 'cancelled_at', 'cancel_reason'],
                'lines' => ['items' => ['purchase_order_item_id', 'return_of_item_id', 'product_id', 'item_name', 'unit', 'quantity', 'unit_price']],
            ],
            PurchaseInvoice::class => [
                'type' => 'purchase_invoice',
                'number' => 'invoice_number',
                'fields' => ['invoice_number', 'supplier_invoice_number', 'purchase_order_number', 'purchase_order_reference', 'invoice_date', 'due_date',
                    'vendor_id', 'project_contract_id', 'warehouse_id', 'cost_centre_id', 'status', 'currency_code', 'exchange_rate', 'subtotal', 'discount_amount',
                    'tax_amount', 'total_amount', 'base_amount', 'paid_amount', 'debit_note_applied', 'balance_amount', 'payment_terms', 'notes'],
                'lines' => ['items' => ['product_id', 'item_name', 'account_id', 'cost_centre_id', 'project_id', 'description', 'unit', 'quantity', 'unit_price', 'discount_type',
                    'discount_value', 'discount_amount', 'tax_percentage', 'tax_amount', 'total_amount']],
            ],
            SalesInvoiceReturn::class => [
                'type' => 'sales_return',
                'number' => 'return_number',
                'fields' => ['return_number', 'return_date', 'customer_id', ...self::RETURN_FIELDS],
                'lines' => ['items' => self::RETURN_LINES],
            ],
            PurchaseReturn::class => [
                'type' => 'purchase_return',
                'number' => 'return_number',
                'fields' => ['return_number', 'return_date', 'vendor_id', ...self::RETURN_FIELDS],
                'lines' => ['items' => self::RETURN_LINES],
            ],
            CreditNote::class => [
                'type' => 'credit_note',
                'number' => 'credit_note_number',
                'fields' => ['credit_note_number', 'credit_note_date', 'customer_id', ...self::NOTE_FIELDS],
                'lines' => ['items' => ['item_name', 'project_id', ...self::NOTE_LINES]],
            ],
            DebitNote::class => [
                'type' => 'debit_note',
                'number' => 'debit_note_number',
                'fields' => ['debit_note_number', 'debit_note_date', 'vendor_id', ...self::NOTE_FIELDS],
                'lines' => ['items' => ['item_name', 'account_id', 'project_id', ...self::NOTE_LINES]],
            ],
            CustomerPayment::class => [
                'type' => 'customer_payment',
                'number' => 'payment_number',
                'fields' => ['customer_id', ...self::PAYMENT_FIELDS],
                'lines' => ['allocations' => self::ALLOCATION_LINES, 'creditNoteApplications' => ['credit_note_id', 'applied_amount', 'application_date']],
            ],
            VendorPayment::class => [
                'type' => 'vendor_payment',
                'number' => 'payment_number',
                'fields' => ['vendor_id', ...self::PAYMENT_FIELDS],
                'lines' => ['allocations' => self::ALLOCATION_LINES, 'debitNoteApplications' => ['debit_note_id', 'applied_amount', 'application_date']],
            ],
            SalesRetainer::class => [
                'type' => 'retainer',
                'number' => 'retainer_number',
                'fields' => ['retainer_number', 'retainer_date', 'due_date', 'customer_id', 'warehouse_id', 'status', 'subtotal', 'discount_amount',
                    'tax_amount', 'total_amount', 'paid_amount', 'balance_amount', 'converted_to_invoice', 'invoice_id', 'payment_terms', 'notes'],
                'lines' => ['items' => self::NOTE_LINES],
            ],
            SalesRetainerPayment::class => [
                'type' => 'retainer_payment',
                'number' => 'payment_number',
                'fields' => ['payment_number', 'payment_date', 'customer_id', 'bank_account_id', 'reference_number', 'payment_amount', 'status', 'notes'],
                'lines' => ['allocations' => ['retainer_id', 'allocated_amount']],
            ],
            Expense::class => [
                'type' => 'expense',
                'number' => 'expense_number',
                'fields' => ['expense_number', 'expense_date', 'needs_bank_verification', ...self::ENTRY_FIELDS],
            ],
            Revenue::class => [
                'type' => 'revenue',
                'number' => 'revenue_number',
                'fields' => ['revenue_number', 'revenue_date', ...self::ENTRY_FIELDS],
            ],
            BankTransfer::class => [
                'type' => 'bank_transfer',
                'number' => 'transfer_number',
                'fields' => ['transfer_number', 'transfer_date', 'from_account_id', 'to_account_id', 'transfer_amount', 'transfer_charges', 'reference_number',
                    'description', 'status', 'journal_entry_id', 'currency_code', 'exchange_rate', 'base_amount'],
            ],
            // Only the manual "mark reconciled" is recorded; the line itself belongs to the document that made it.
            BankTransaction::class => [
                'type' => 'bank_transaction',
                'number' => 'reference_number',
                'fields' => ['bank_account_id', 'transaction_date', 'transaction_type', 'amount', 'reconciliation_status'],
            ],
            // The ticked lines are not copied here: they stay in bank_reconciliation_lines, also after an undo.
            BankReconciliation::class => [
                'type' => 'bank_reconciliation',
                'fields' => ['gl_account_id', 'start_date', 'statement_date', 'statement_balance', 'book_balance', 'outstanding_deposits',
                    'outstanding_withdrawals', 'difference', 'difference_reason', 'notes', 'status', 'undone_at', 'undone_by'],
            ],
            JournalEntry::class => [
                'type' => 'journal_entry',
                'number' => 'journal_number',
                'fields' => ['journal_number', 'journal_date', 'entry_type', 'reference_type', 'reference_id', 'reversal_of_id', 'description', 'total_debit', 'total_credit',
                    'status', 'approved_by', 'approved_at', 'last_edited_by', 'currency_code', 'base_currency_code', 'exchange_rate', 'foreign_amount', 'base_amount'],
                'lines' => ['items' => ['account_id', 'contact_id', 'cost_centre_id', 'project_id', 'counterparty_company_id', 'description', 'debit_amount', 'credit_amount']],
                // The journal of a paid salary shows one person's pay.
                'restricted' => $document instanceof JournalEntry && $document->reference_type === 'payroll',
            ],
            PettyCash::class => [
                'type' => 'petty_cash_fund',
                'number' => 'pettycash_number',
                'fields' => ['pettycash_number', 'date', 'opening_balance', 'added_amount', 'corrected_amount', 'total_balance', 'total_expense', 'closing_balance', 'status',
                    'remarks', 'bank_account_id'],
            ],
            PettyCashRequest::class => [
                'type' => 'petty_cash_request',
                'number' => 'request_number',
                'fields' => ['request_number', 'request_date', 'user_id', 'categorie_id', 'requested_amount', 'status', 'is_bulk', 'remarks', 'approved_at',
                    'approved_by', 'approved_amount', 'rejection_reason', 'return_reason'],
                'lines' => ['lines' => ['line_no', 'date', 'category_id', 'amount', 'description', 'transaction_number']],
            ],
            PettyCashExpense::class => [
                'type' => 'petty_cash_expense',
                'fields' => ['pettycash_id', 'request_id', 'request_line_id', 'reimbursement_id', 'type', 'amount', 'remarks', 'status', 'approved_at', 'approved_by'],
            ],
            PettyCashCorrection::class => [
                'type' => 'petty_cash_correction',
                'fields' => ['expense_id', 'pettycash_id', 'amount', 'correction_date', 'reason', 'journal_entry_id', 'user_id'],
            ],
            PettyCashReimbursement::class => [
                'type' => 'petty_cash_reimbursement',
                'number' => 'reimbursement_number',
                'fields' => ['reimbursement_number', 'request_date', 'user_id', 'category_id', 'amount', 'status', 'description', 'receipt_path', 'approved_date',
                    'approved_by', 'approved_amount', 'rejection_reason'],
            ],
            Transfer::class => [
                'type' => 'stock_transfer',
                'fields' => ['from_warehouse', 'to_warehouse', 'product_id', 'quantity', 'date'],
            ],
            AssetDisposal::class => [
                'type' => 'asset_disposal',
                'fields' => ['asset_id', 'active_asset_id', 'disposal_date', 'disposal_type', 'proceeds', 'reason', 'voided_at', 'voided_by'],
            ],
            Pos::class => [
                'type' => 'pos_sale',
                'number' => 'sale_number',
                'fields' => ['sale_number', 'customer_id', 'warehouse_id', 'billing_counter_id', 'pos_date', 'status', 'bank_account_id', 'void_reason',
                    'voided_at', 'voided_by'],
                'lines' => ['items' => ['product_id', 'quantity', 'price', 'subtotal', 'tax_ids', 'tax_amount', 'item_discount_value', 'item_discount_amount',
                    'total_amount'], 'payment' => ['discount', 'amount', 'discount_amount']],
            ],
            PosReturn::class => [
                'type' => 'pos_return',
                'number' => 'return_number',
                'fields' => ['return_number', 'return_date', 'customer_id', 'warehouse_id', 'original_pos_id', 'reason', 'subtotal', 'tax_amount',
                    'discount_amount', 'total_amount', 'status', 'notes'],
                'lines' => ['items' => ['product_id', 'original_pos_item_id', 'original_quantity', 'return_quantity', 'unit_price', 'discount_amount',
                    'tax_amount', 'total_amount', 'reason']],
            ],
            Payroll::class => [
                'type' => 'payroll',
                'fields' => ['title', 'payroll_frequency', 'pay_period_start', 'pay_period_end', 'pay_date', 'notes', 'total_gross_pay', 'total_deductions',
                    'total_net_pay', 'employee_count', 'status', 'is_payroll_paid', 'bank_account_id'],
                'restricted' => true,
            ],
            PayrollEntry::class => [
                'type' => 'payroll_entry',
                'fields' => ['payroll_id', 'employee_id', 'basic_salary', 'total_allowances', 'total_manual_overtimes', 'attendance_overtime_amount',
                    'half_day_deduction', 'absent_day_deduction', 'unpaid_leave_deduction', 'unpaid_holiday_deduction', 'total_deductions', 'total_loans',
                    'gross_pay', 'net_pay', 'status'],
                'restricted' => true,
            ],
        ];
    }

    public static function for(Model $document): array
    {
        $definition = (self::definitions($document) + AuditMasterRecords::definitions($document))[$document::class]
            ?? throw new \LogicException($document::class.' is not listed in AuditDocuments or AuditMasterRecords.');

        return $definition + ['number' => null, 'person' => null, 'lines' => [], 'sets' => [], 'masked' => [], 'hidden' => [], 'company' => 'created_by', 'restricted' => false];
    }

    /** The stored fields of a record type in the order of its form. */
    public static function fieldNames(string $type): array
    {
        $definition = self::ofType($type);

        return array_merge($definition['fields'] ?? [], $definition['masked'] ?? [], $definition['hidden'] ?? [],
            array_keys($definition['lines'] ?? []), array_keys($definition['sets'] ?? []));
    }

    /** The stored columns of its lines, in order. */
    public static function lineNames(string $type): array
    {
        return array_values(array_unique(array_merge([], ...array_values(self::ofType($type)['lines'] ?? []))));
    }

    private static function ofType(string $type): array
    {
        static $definitions = null;
        $definitions ??= array_column(self::definitions(new SalesInvoice()) + AuditMasterRecords::definitions(new SalesInvoice()), null, 'type');

        return $definitions[$type] ?? [];
    }
}
