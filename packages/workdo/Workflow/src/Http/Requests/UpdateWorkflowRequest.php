<?php

namespace Workdo\Workflow\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWorkflowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'module' => 'required|string|max:100',
            'submodule' => 'required|string|max:100',
            'is_active' => 'boolean',
            'conditions' => 'required|array|min:1|max:50',
            'conditions.*.field' => 'required|string|max:100',
            'conditions.*.operator' => 'required|in:=,!=,>,<,>=,<=',
            'conditions.*.value' => 'required|string|max:255',
            'actions' => 'required|array',
            'actions.types' => 'required|array|min:1',
            'actions.types.*' => 'required|distinct|in:Email,Twilio,Telegram,Slack,WhatsAppAPI',
            'actions.configs' => 'required|array',
        ];
    }
}
