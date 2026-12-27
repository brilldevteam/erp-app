<?php

namespace Workdo\Assets\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DisposeAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'disposal_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'disposal_type' => ['required', 'in:sold,scrapped'],
            'proceeds' => ['required_if:disposal_type,sold', 'nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'disposal_date.before_or_equal' => __('The disposal date cannot be in the future.'),
            'proceeds.required_if' => __('Enter the sale amount. Use 0 if nothing was received.'),
        ];
    }
}
