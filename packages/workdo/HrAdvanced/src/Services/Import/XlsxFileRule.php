<?php

namespace Workdo\HrAdvanced\Services\Import;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An .xlsx upload: the name ends in .xlsx and the content is a zip package (starts with "PK"). It replaces "mimes:xlsx" because some PHP builds
 * (for example PHP for Windows without the full magic file) report a real workbook as application/octet-stream, which "mimes:xlsx" then refuses.
 * Whether the zip is really a workbook is decided when it is read; an unreadable file is reported as unreadable_file.
 */
class XlsxFileRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ok = $value instanceof \Illuminate\Http\UploadedFile && $value->isValid()
            && strtolower((string) $value->getClientOriginalExtension()) === 'xlsx';
        if ($ok) {
            $head = @file_get_contents($value->getRealPath(), false, null, 0, 4);
            $ok = $head !== false && str_starts_with($head, "PK\x03\x04");
        }
        if (!$ok) {
            $fail(__('The :attribute must be a file of type: :values.', ['attribute' => __('file'), 'values' => 'xlsx']));
        }
    }
}
