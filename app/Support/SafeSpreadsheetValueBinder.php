<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Excel exports write data typed by users (customer names, descriptions, references). PhpSpreadsheet's default binder
 * stores any text that starts with "=" as a formula, so a name like =HYPERLINK(...) would run when the file is opened.
 * This binder stores such text as plain text. Numbers, dates and booleans are typed as before. Registered for every
 * export in AppServiceProvider. No export in this application writes a formula on purpose.
 */
class SafeSpreadsheetValueBinder extends DefaultValueBinder
{
    public static function dataTypeForValue(mixed $value): string
    {
        if (is_string($value) && str_starts_with($value, '=')) {
            return DataType::TYPE_STRING;
        }

        return parent::dataTypeForValue($value);
    }
}
