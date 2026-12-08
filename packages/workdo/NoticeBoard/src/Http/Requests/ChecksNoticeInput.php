<?php

namespace Workdo\NoticeBoard\Http\Requests;

use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Illuminate\Validation\Rule;

/** Audience and attachments must belong to the signed-in user's own company. */
trait ChecksNoticeInput
{
    private function targetRules(): array
    {
        $rule = match ($this->input('target_type')) {
            'department' => Module_is_active('Hrm') ? Rule::exists('departments', 'id')->where('created_by', creatorId()) : 'prohibited',
            'role' => Rule::exists('roles', 'id')->where('created_by', creatorId()),
            'specific_users' => Rule::exists('users', 'id')->where('created_by', creatorId())->whereNotIn('type', ['client', 'vendor']),
            default => 'prohibited',
        };

        return [
            'target_ids'   => $this->input('target_type') === 'all' ? 'nullable|array|max:0' : 'required|array|min:1|max:1000',
            'target_ids.*' => ['integer', 'distinct', $rule],
        ];
    }

    private function attachmentRules(): array
    {
        return [
            'attachments'   => 'nullable|array|max:20',
            'attachments.*' => ['string', 'max:500', function ($attribute, $value, $fail) {
                $path = (string) parse_url((string) $value, PHP_URL_PATH);
                if (!Media::where('file_name', basename($path))->where('created_by', creatorId())->exists()) {
                    $fail(__('Choose files from your own media library.'));
                }
            }],
        ];
    }
}
