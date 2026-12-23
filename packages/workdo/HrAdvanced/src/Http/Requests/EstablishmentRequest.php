<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EstablishmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $ignore = $this->route('establishment');

        return [
            'name_en' => ['required', 'string', 'max:255', Rule::unique('hra_establishments', 'name_en')->where('created_by', creatorId())->ignore($ignore)],
            'name_ar' => ['nullable', 'string', 'max:255'],
            'cr_number' => ['nullable', 'string', 'max:50'],
            'computer_card_number' => ['nullable', 'string', 'max:50'],
            'sponsor_name' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
