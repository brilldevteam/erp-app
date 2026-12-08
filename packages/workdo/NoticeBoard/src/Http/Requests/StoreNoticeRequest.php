<?php

namespace Workdo\NoticeBoard\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreNoticeRequest extends FormRequest
{
    use ChecksNoticeInput;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title'                  => 'required|string|max:255',
            'description'            => 'required|string|max:100000',
            'start_date'             => 'required|date|date_format:Y-m-d|after_or_equal:today',
            'expiry_date'            => 'nullable|date|date_format:Y-m-d|after_or_equal:start_date',
            'priority'               => 'required|in:normal,urgent,critical',
            'require_acknowledgment' => 'boolean',
            'target_type'            => 'required|in:all,department,role,specific_users',
            'allow_comments'         => 'boolean',
        ] + $this->targetRules() + $this->attachmentRules();
    }
}
