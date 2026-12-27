<?php

namespace App\Http\Requests;

use App\Rules\ValidProjectContractForVendor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Http\Requests\Concerns\ValidatesBillLines;

class UpdatePurchaseInvoiceRequest extends FormRequest
{
    use ValidatesBillLines;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'invoice_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:invoice_date',
            'currency_code' => 'required|string|size:3',
            'exchange_rate' => 'required|numeric|gt:0',
            'line_amounts_are_base_currency' => 'sometimes|accepted',
            'supplier_invoice_number' => 'nullable|string|max:255',
            'purchase_order_number' => 'nullable|string|max:255',
            'vendor_id' => ['required', 'integer', Rule::exists('users', 'id')->where(fn ($query) => $query->where('created_by', creatorId())->where('type', 'vendor'))],
            'project_contract_id' => ['nullable', 'integer', new ValidProjectContractForVendor($this->input('vendor_id'))],
            'cost_centre_id' => 'nullable|integer',
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'payment_terms' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.id' => 'nullable|integer',
            'items.*.product_id' => ['nullable', 'integer', 'min:1', Rule::exists('product_service_items', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'items.*.item_name' => 'required_without:items.*.product_id|nullable|string|max:255',
            'items.*.description' => 'nullable|string|max:20000',
            'items.*.unit' => 'nullable|string|max:50',
            'items.*.account_id' => $this->lineAccountRule(),
            'items.*.cost_centre_id' => 'nullable|integer',
            'items.*.project_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('finance_projects', 'id')->where('created_by', creatorId())],
            'items.*.quantity' => 'required|numeric|gt:0',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount_type' => 'nullable|in:percentage,fixed',
            'items.*.discount_value' => 'nullable|numeric|min:0',
            'items.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
            'items.*.tax_percentage' => 'nullable|numeric|min:0|max:100',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,csv,txt|max:10240'
        ];
    }

    public function messages(): array
    {
        return [
            'vendor_id.exists' => __('Selected vendor does not exist.'),
            'project_contract_id.integer' => __('The selected project contract is invalid.'),
            'items.required' => __('At least one item is required.'),
            'items.*.product_id.min' => __('Please select a product for each item.'),
            'items.*.quantity.min' => __('Quantity must be at least 1.'),
            'items.*.unit_price.min' => __('Unit price must be 0 or greater.'),
            'attachments.*.mimes' => __('Attachments must be PDF, image, document, spreadsheet, CSV, or text files.'),
            'attachments.*.max' => __('Each attachment must not exceed 10 MB.')
        ];
    }
}
