<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Rules\TenantAccountingCustomer;
use App\Support\SalesItemTypes;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Quotation\Models\SalesQuotation;

class StoreSalesInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'invoice_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:invoice_date',
            'customer_id' => ['required', 'integer', new TenantAccountingCustomer(creatorId())],
            'salesperson_id' => ['nullable', 'integer', Rule::exists('quotation_salespersons', 'id')->where(fn ($query) => $query->where('created_by', creatorId())->where('is_active', true))],
            'quotation_id' => ['nullable', 'integer', Rule::exists('sales_quotations', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'document_template_id' => ['nullable', 'integer', Rule::exists('document_templates', 'id')->where(fn ($query) => $query->where('company_id', creatorId())->where('type', 'invoice'))],
            'type' => ['required', Rule::in($this->allowedTypes())],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'revenue_account_id' => ['nullable', 'integer', Rule::in(ChartOfAccount::salesRevenueOptions(creatorId())->pluck('id')->all())],
            'cost_centre_id' => 'nullable|integer',
            'payment_terms' => 'nullable|string|max:255',
            'subject' => 'nullable|string|max:500',
            'notes' => 'nullable|string',
            'currency_code' => 'required|string|size:3',
            'exchange_rate' => 'required|numeric|gt:0',
            'line_amounts_are_base_currency' => 'sometimes|accepted',
            'sales_order_reference' => 'nullable|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.product_id' => ['nullable', 'integer', 'min:1', Rule::exists('product_service_items', 'id')->where(fn ($query) => $query->where('created_by', creatorId())->where('is_active', true))],
            'items.*.item_name' => 'required_without:items.*.product_id|nullable|string|max:255',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.description' => 'nullable|string|max:20000',
            'items.*.discount_type' => 'nullable|in:percentage,fixed',
            'items.*.discount_value' => 'nullable|numeric|min:0',
            'items.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
            'items.*.tax_percentage' => 'nullable|numeric|min:0|max:100',
            'items.*.taxes' => 'nullable|array',
            'items.*.taxes.*.tax_name' => 'required_with:items.*.taxes|string',
            'items.*.taxes.*.tax_rate' => 'required_with:items.*.taxes|numeric|min:0',
            // Shakir #51 (C1a 8b): a line's project must belong to this company; active status is checked when the line is saved.
            'items.*.project_id' => ['nullable', 'integer', Rule::exists('finance_projects', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
        ];
    }

    /** The types this person may create, plus the type of the quotation being invoiced. */
    private function allowedTypes(): array
    {
        $quotation = $this->filled('quotation_id')
            ? SalesQuotation::where('created_by', creatorId())->with('items.product')->find($this->integer('quotation_id'))
            : null;

        return array_filter([...SalesItemTypes::allowed($this->user()), $quotation?->invoiceType()]);
    }

    public function messages(): array
    {
        return [
            'customer_id.exists' => __('Selected customer does not exist.'),
            'items.required' => __('At least one item is required.'),
            'items.*.product_id.min' => __('Please select a product for each item.'),
            'items.*.quantity.min' => __('Quantity must be at least 1.'),
            'items.*.unit_price.min' => __('Unit price must be 0 or greater.')
        ];
    }
}
