<?php

namespace Workdo\Assets\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|max:100',
            'purchase_date' => 'required|date',
            'supported_date' => 'nullable|date',
            'serial_code' => 'required|max:50',
            'quantity' => 'required|integer|min:1|max:2147483647',
            'unit_price' => 'required|numeric|min:0|max:99999999.99',
            'purchase_cost' => 'required|numeric|min:0|max:99999999.99',
            'warranty_period' => 'nullable|max:50',
            'description' => 'nullable',
            'image' => 'nullable|string|max:255',
            'location_id' => ['nullable', Rule::exists('asset_locations', 'id')->where('created_by', creatorId())],
            'category_id' => ['required', Rule::exists('assets_categories', 'id')->where('created_by', creatorId())],
            // Supplier must be a vendor of the same company; optional for older assets.
            'vendor_id' => ['nullable', 'integer', Rule::exists('vendors', 'id')->where('created_by', creatorId())],
            'cost_centre_id' => ['nullable', 'integer'],
            'purchase_voucher_no' => 'nullable|string|max:100',
        ];
    }
}