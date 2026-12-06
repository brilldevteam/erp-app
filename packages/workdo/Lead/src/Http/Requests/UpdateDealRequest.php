<?php

namespace Workdo\Lead\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDealRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'          => 'required|string|max:255',
            'price'         => 'numeric|min:0',
            'pipeline_id'   => 'required|integer|exists:pipelines,id',
            'stage_id'      => 'required|integer|exists:deal_stages,id',
            'phone'         => 'nullable|string|regex:/^\\+\\d{1,3}\\d{9,13}$/',
            'sources'       => 'nullable|array',
            'sources.*'     => 'integer|exists:sources,id',
            'products'      => 'nullable|array',
            'products.*'    => 'integer|exists:product_service_items,id',
            'notes'         => 'nullable|string',
            'clients'       => 'nullable|array',
            'clients.*'     => 'integer|exists:users,id',
        ];
    }

    public function prepareForValidation()
    {
        if ($this->has('sources')) {
            $this->merge([
                'sources' => array_map('intval', array_filter($this->sources ?? []))
            ]);
        }

        if ($this->has('products')) {
            $this->merge([
                'products' => array_map('intval', array_filter($this->products ?? []))
            ]);
        }

        if ($this->has('clients')) {
            $this->merge([
                'clients' => array_map('intval', array_filter($this->clients ?? []))
            ]);
        }
    }
}
