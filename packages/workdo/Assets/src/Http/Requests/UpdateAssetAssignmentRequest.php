<?php

namespace Workdo\Assets\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAssetAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'asset_id' => ['required', Rule::exists('assets', 'id')->where('created_by', creatorId())],
            'user_id' => ['required', Rule::exists('users', 'id')->where('created_by', creatorId())],
            'assigned_date' => 'required|date',
            'expected_return_date' => 'nullable|date|after:assigned_date',
            'condition_on_assignment' => 'required|in:excellent,good,fair,poor',
            'assignment_notes' => 'nullable|string|max:1000',
        ];
    }
}