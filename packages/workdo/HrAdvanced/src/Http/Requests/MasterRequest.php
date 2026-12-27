<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Workdo\HrAdvanced\Models\HrMaster;

class MasterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $ignore = $this->route('master');
        // On update the type cannot change: it comes from the stored row, not from the request.
        $type = $ignore ? \Workdo\HrAdvanced\Models\HrMaster::forCompany(creatorId())->where('id', $ignore)->value('type') : $this->input('type');

        return [
            'type' => [$ignore ? 'nullable' : 'required', Rule::in(HrMaster::TYPES)],
            'name_en' => ['required', 'string', 'max:255', Rule::unique('hra_masters', 'name_en')->where('created_by', creatorId())->where('type', $type)->ignore($ignore)],
            'name_ar' => ['nullable', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:30', Rule::unique('hra_masters', 'code')->where('created_by', creatorId())->where('type', $type)->ignore($ignore)],
            'establishment_id' => ['nullable', Rule::exists('hra_establishments', 'id')->where('created_by', creatorId())],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
