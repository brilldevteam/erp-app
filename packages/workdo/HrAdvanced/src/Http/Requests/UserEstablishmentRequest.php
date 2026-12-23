<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserEstablishmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'establishment_ids' => ['present', 'array', 'max:200'],
            'establishment_ids.*' => ['integer', 'distinct', Rule::exists('hra_establishments', 'id')->where('created_by', creatorId())],
        ];
    }
}
