<?php

namespace App\Services\Audit;

use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceReturn;
use Illuminate\Database\Eloquent\Model;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\CustomerPayment;
use Workdo\Account\Models\DebitNote;
use Workdo\Account\Models\VendorPayment;
use Workdo\Hrm\Models\PayrollEntry;
use Workdo\Retainer\Models\SalesRetainer;
use Workdo\Retainer\Models\SalesRetainerPayment;

/**
 * The documents in the audit trail and the fields stored for each. Only listed fields are stored,
 * so a new column is never recorded by accident. Never list passwords, keys or tokens.
 *
 * type: name in the audit trail; number: column with the document number; fields: header columns;
 * lines: relation => columns; restricted: salary data.
 */
class AuditDocuments
{
    private const RETURN_FIELDS = ['warehouse_id', 'original_invoice_id', 'reason', 'status', 'currency_code', 'exchange_rate', 'subtotal',
        'discount_amount', 'tax_amount', 'total_amount', 'base_amount', 'notes'];

    private const RETURN_LINES = ['product_id', 'original_invoice_item_id', 'original_quantity', 'return_quantity', 'unit_price', 'discount_amount',
        'tax_percentage', 'tax_amount', 'total_amount', 'reason'];

    private const NOTE_FIELDS = ['invoice_id', 'return_id', 'reason', 'status', 'currency_code', 'exchange_rate', 'subtotal', 'discount_amount',
        'tax_amount', 'total_amount', 'base_amount', 'applied_amount', 'balance_amount', 'approved_by', 'notes'];

    private const NOTE_LINES = ['product_id', 'quantity', 'unit_price', 'discount_amount', 'tax_percentage', 'tax_amount', 'total_amount'];

    private const PAYMENT_FIELDS = ['payment_number', 'payment_date', 'payment_mode', 'bank_account_id', 'reference_number', 'payment_amount',
        'currency_code', 'exchange_rate', 'base_amount', 'status', 'notes'];

    private const ALLOCATION_LINES = ['invoice_id', 'allocated_amount', 'carrying_base_amount', 'settlement_base_amount', 'exchange_difference'];

    private static function definitions(): array
    {
        return [
            SalesInvoice::class => [
                'type' => 'sales_invoice',
                'number' => 'invoice_number',
                'fields' => ['invoice_number', 'quotation_id', 'sales_order_reference', 'invoice_date', 'due_date', 'customer_id', 'salesperson_id',
                    'warehouse_id', 'type', 'status', 'revenue_account_id', 'currency_code', 'exchange_rate', 'subtotal', 'discount_amount', 'tax_amount',
                    'total_amount', 'base_amount', 'paid_amount', 'balance_amount', 'payment_terms', 'subject', 'notes'],
                'lines' => ['items' => ['product_id', 'item_name', 'description', 'quantity', 'unit_price', 'discount_type', 'discount_value',
                    'discount_amount', 'tax_percentage', 'tax_amount', 'total_amount']],
            ],
            PurchaseInvoice::class => [
                'type' => 'purchase_invoice',
                'number' => 'invoice_number',
                'fields' => ['invoice_number', 'supplier_invoice_number', 'purchase_order_number', 'purchase_order_reference', 'invoice_date', 'due_date',
                    'vendor_id', 'project_contract_id', 'warehouse_id', 'status', 'currency_code', 'exchange_rate', 'subtotal', 'discount_amount',
                    'tax_amount', 'total_amount', 'base_amount', 'paid_amount', 'debit_note_applied', 'balance_amount', 'payment_terms', 'notes'],
                'lines' => ['items' => ['product_id', 'item_name', 'account_id', 'description', 'unit', 'quantity', 'unit_price', 'discount_type',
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
                'lines' => ['items' => self::NOTE_LINES],
            ],
            DebitNote::class => [
                'type' => 'debit_note',
                'number' => 'debit_note_number',
                'fields' => ['debit_note_number', 'debit_note_date', 'vendor_id', ...self::NOTE_FIELDS],
                'lines' => ['items' => self::NOTE_LINES],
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
            PayrollEntry::class => [
                'type' => 'payroll_entry',
                'fields' => ['payroll_id', 'employee_id', 'basic_salary', 'total_allowances', 'total_deductions', 'total_loans', 'gross_pay', 'net_pay', 'status'],
                'restricted' => true,
            ],
        ];
    }

    public static function for(Model $document): array
    {
        $definition = self::definitions()[$document::class]
            ?? throw new \LogicException($document::class.' is not listed in AuditDocuments.');

        return $definition + ['number' => null, 'lines' => [], 'restricted' => false];
    }
}
