<?php

namespace Workdo\Account\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Workdo\Account\Services\FinanceProjects;

/** Adding or changing a finance project. Codes are unique within the company; a Taskly project links to one finance project only. */
class FinanceProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => is_string($this->code) ? trim($this->code) : $this->code,
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'taskly_project_id' => $this->taskly_project_id ?: null,
        ]);
    }

    public function rules(): array
    {
        $current = $this->route('financeProject');
        $tasklyIds = array_keys(app(FinanceProjects::class)->tasklyOptions());

        return [
            'code' => ['required', 'string', 'max:20',
                Rule::unique('finance_projects', 'code')->where('created_by', creatorId())->ignore($current?->id)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['active', 'closed'])],
            'taskly_project_id' => ['nullable', 'integer', Rule::in($tasklyIds),
                Rule::unique('finance_projects', 'taskly_project_id')->where('created_by', creatorId())->ignore($current?->id)],
        ];
    }

    public function messages(): array
    {
        return [
            'code.unique' => __('A project with this code already exists.'),
            'taskly_project_id.in' => __('The selected Taskly project is not available.'),
            'taskly_project_id.unique' => __('This Taskly project is already linked to another finance project.'),
        ];
    }
}
