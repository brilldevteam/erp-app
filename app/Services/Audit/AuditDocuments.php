<?php

namespace App\Services\Audit;

use App\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Model;
use Workdo\Hrm\Models\PayrollEntry;

/**
 * The documents in the audit trail and the fields stored for each. Only listed fields are stored,
 * so a new column is never recorded by accident. Never list passwords, keys or tokens.
 *
 * type: name in the audit trail; number: column with the document number; fields: header columns;
 * lines: relation => columns; restricted: salary data.
 */
class AuditDocuments
{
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
