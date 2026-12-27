<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoanImportRequest extends FormRequest
{
    public const MAX_KB = 5120;

    /** A failed upload goes back to the loans page (never to the POST address). */
    protected $redirectRoute = 'hra.loans.index';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', new \Workdo\HrAdvanced\Services\Import\XlsxFileRule(), 'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream', 'max:' . self::MAX_KB],
        ];
    }
}
