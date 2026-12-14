<?php

namespace Workdo\PettyCashManagement\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Workdo\PettyCashManagement\Services\PettyCashAttachmentService;

/** Bulk petty cash request: the requester and several spending lines (Sithari's review #5). */
class SaveBulkPettyCashRequestRequest extends FormRequest
{
    use ChecksPettyCashInput;

    public const MAX_LINES = 50;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $current = $this->route('pettycashrequest')?->user_id;
        $files = PettyCashAttachmentService::rules();

        return [
            'user_id'                => $this->personRule('petty-cash-requests', $current !== null ? (int) $current : null),
            'request_date'           => 'required|date',
            'remarks'                => 'nullable|string|max:5000',
            'submit'                 => 'nullable|boolean',
            'lines'                  => 'required|array|min:1|max:'.self::MAX_LINES,
            'lines.*.id'             => 'nullable|integer',
            'lines.*.date'           => 'required|date',
            'lines.*.category_id'    => $this->categoryRule(),
            'lines.*.amount'         => $this->amountRule(),
            'lines.*.description'    => 'nullable|string|max:500',
            'lines.*.attachments'    => $files['attachments'],
            'lines.*.attachments.*'  => $files['attachments.*'],
        ];
    }

    public function messages(): array
    {
        $messages = [];
        foreach (PettyCashAttachmentService::messages() as $key => $message) {
            $messages['lines.*.'.$key] = $message;
        }

        return $messages + [
            'lines.required' => __('Add at least one spending line.'),
            'lines.min'      => __('Add at least one spending line.'),
            'lines.max'      => __('A request can have up to :max lines.', ['max' => self::MAX_LINES]),
        ];
    }

    public function attributes(): array
    {
        return [
            'lines.*.date'        => __('line date'),
            'lines.*.category_id' => __('line category'),
            'lines.*.amount'      => __('line amount'),
        ];
    }
}
