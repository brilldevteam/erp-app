<?php

namespace Workdo\Hrm\Http\Requests;

use App\Services\UserCreationService;
use Illuminate\Foundation\Http\FormRequest;
use Workdo\Hrm\Http\Requests\Concerns\ValidatesEmployeeAddress;

class UpdateEmployeeRequest extends FormRequest
{
    use ValidatesEmployeeAddress;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'date_of_birth' => 'required|date',
            'gender' => 'required',
            'shift_id' => ['required', \Illuminate\Validation\Rule::exists('shifts', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'date_of_joining' => 'required|date',
            'employment_type' => 'required',
            'passport_number' => 'nullable|string|max:20',
            // Nationality: optional ISO country code, data only (never filled in from other fields).
            'nationality_code' => ['nullable', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
            'emergency_contact_name' => 'required|max:100',
            'emergency_contact_relationship' => 'required|string    |max:100',
            'emergency_contact_number' => 'required|string|regex:/^\+\d{1,3}\d{9,13}$/',
            'bank_name' => 'required|max:100',
            'account_holder_name' => 'required|max:100',
            'account_number' => 'required|max:50',
            'bank_identifier_code' => 'required|max:50',
            'bank_branch' => 'required|max:100',
            'tax_payer_id' => 'nullable|max:50',
            'basic_salary' => 'required|numeric|min:0|max:99999999.99|decimal:0,2',
            'hours_per_day' => 'required|numeric|min:0|max:24',
            'days_per_week' => 'required|numeric|min:0|max:7',
            'rate_per_hour' => 'required|numeric|min:0',
            'branch_id' => ['required', \Illuminate\Validation\Rule::exists('branches', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'department_id' => ['required', \Illuminate\Validation\Rule::exists('departments', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'designation_id' => ['required', \Illuminate\Validation\Rule::exists('designations', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'documents' => 'nullable|array',
            'documents.*.document_type_id' => ['nullable', \Illuminate\Validation\Rule::exists('employee_document_types', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'documents.*.file' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:2048',
        ];
        $rules += $this->employeeAddressRules();

        // Name, email and mobile of the linked user
        return UserCreationService::withUpdateUserRules($rules, $this->route('employee')?->user_id);
    }
    public function messages(): array
    {
        return [
            'documents.required' => __('At least one document is required.'),
            'documents.*.document_type_id.required' => __('Please select a document type.'),
            'documents.*.file.required' => __('Please upload a document file.'),
            'documents.*.file.mimes' => __('Document must be a PDF, DOC, DOCX, JPG, JPEG, or PNG file.'),
            'documents.*.file.max' => __('Document file size must not exceed 2MB.'),
            // A file over the server upload limit never arrives, so Laravel reports it as 'failed to upload'
            'documents.*.file.uploaded' => __('The document could not be uploaded. It must be 2 MB or smaller.')
        ] + $this->employeeAddressMessages();
    }
}
