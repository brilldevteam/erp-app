<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImportRequest extends FormRequest
{
    public const MAX_KB = 5120;

    /** A failed upload goes back to the import page (never to the POST address). */
    protected $redirectRoute = 'hra.import.index';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', new \Workdo\HrAdvanced\Services\Import\XlsxFileRule(), 'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream', 'max:' . self::MAX_KB],
            'create_masters' => ['nullable', 'boolean'],
            'include_cancelled' => ['nullable', 'boolean'],
            'import_type' => ['nullable', 'in:staff,leave'],
        ];
    }
}
