<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Upload for the ex-staff (Cancelled sheet) import. commit=0 (default) is the dry run. */
class ExitImportRequest extends FormRequest
{
    public const MAX_KB = 5120;

    protected $redirectRoute = 'hra.exits.index';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', new \Workdo\HrAdvanced\Services\Import\XlsxFileRule(), 'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream', 'max:' . self::MAX_KB],
            'commit' => ['nullable', 'boolean'],
        ];
    }
}
