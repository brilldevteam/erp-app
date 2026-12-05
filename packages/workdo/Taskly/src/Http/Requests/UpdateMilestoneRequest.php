<?php

namespace Workdo\Taskly\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMilestoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'milestone_id' => 'required',
            'title' => 'required|string|max:255',
            'cost' => 'required|numeric|min:0',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'status' => 'required|in:Incomplete,Ongoing,Complete',
            // An Ongoing milestone must have its progress set (1-99%); Incomplete is 0% and Complete is 100%.
            'progress' => $this->input('status') === 'Ongoing' ? 'required|integer|min:1|max:99' : 'required|integer|min:0|max:100',
            'summary' => 'nullable|string',
        ];
    }

    public function messages(): array
    {
        return [
            'progress.min' => __('Set the progress of an ongoing milestone (1-99%).'),
            'progress.max' => __('Set the progress of an ongoing milestone (1-99%).'),
        ];
    }
}
