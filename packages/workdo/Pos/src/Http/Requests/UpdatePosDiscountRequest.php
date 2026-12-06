<?php

namespace Workdo\Pos\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePosDiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $discountValueRule = $this->input('discount_type') === 'percentage'
            ? 'required|numeric|min:0.01|max:100'
            : 'required|numeric|min:0.01';

        return [
            'name'              => 'required|string|max:255',
            'discount_type'     => 'required|in:percentage,fixed',
            'discount_value'    => $discountValueRule,
            'min_quantity'      => 'nullable|integer|min:1',
            'start_date'        => 'required|date',
            'end_date'          => 'required|date|after_or_equal:start_date',
            'is_active'         => 'nullable|boolean',
            'product_ids'       => 'nullable|array',
            // Only this company's products and categories.
            'product_ids.*'     => ['integer', \Illuminate\Validation\Rule::exists('product_service_items', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'category_id'       => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('product_service_categories', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($this->input('discount_type') === 'fixed') {
                $discountValue = (float) $this->input('discount_value');
                $minPrice = null;
                
                if (!empty($this->input('product_ids'))) {
                    $minPrice = \Workdo\ProductService\Models\ProductServiceItem::where('created_by', creatorId())->whereIn('id', $this->input('product_ids'))->min('sale_price');
                } elseif (!empty($this->input('category_id'))) {
                    $minPrice = \Workdo\ProductService\Models\ProductServiceItem::where('created_by', creatorId())->where('category_id', $this->input('category_id'))->min('sale_price');
                }
                
                if ($minPrice !== null && $discountValue > $minPrice) {
                    $validator->errors()->add(
                        'discount_value',
                        __('The fixed discount amount cannot exceed the minimum selected product price of :price.', ['price' => $minPrice])
                    );
                }
            }
        });
    }
}
