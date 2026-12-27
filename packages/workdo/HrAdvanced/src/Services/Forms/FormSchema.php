<?php

namespace Workdo\HrAdvanced\Services\Forms;

use Illuminate\Support\Carbon;

/**
 * Reads and validates against a form version's schema JSON. Pure functions, no database.
 *
 * Section data shape (hra_form_requests.data[sectionKey]): {fieldKey: value, ..., items: {itemKey: {status, remarks, value}}}.
 * Fields with a `source` are lookups (filled from the employee master) and never appear in data.
 */
class FormSchema
{
    public const FIELD_TYPES = ['text', 'textarea', 'date', 'number', 'money', 'select', 'yes_no_na', 'returned_status', 'checkbox', 'employee', 'leave'];
    /** The section filled by the requester and signed by the employee at submit. */
    public const REQUEST = 'request';
    /** Sections no user edits (employee lookup block, system result block). */
    public const READONLY_TYPES = ['lookup', 'result'];

    public static function sections(array $schema): array
    {
        return array_values($schema['sections'] ?? []);
    }

    public static function section(array $schema, string $key): ?array
    {
        foreach (self::sections($schema) as $section) {
            if (($section['key'] ?? null) === $key) {
                return $section;
            }
        }

        return null;
    }

    /** Fields a user types in (lookup fields excluded). */
    public static function inputFields(array $section): array
    {
        return array_values(array_filter($section['fields'] ?? [], fn ($f) => empty($f['source'])));
    }

    /** True when somebody fills this section by hand. */
    public static function isEditable(array $section): bool
    {
        return !in_array($section['type'] ?? '', self::READONLY_TYPES, true)
            && (self::inputFields($section) !== [] || !empty($section['items']));
    }

    /** Approver sections that have required input fields (one-tap approve cannot satisfy them). */
    public static function sectionsNeedingInput(array $schema): array
    {
        $out = [];
        foreach (self::sections($schema) as $section) {
            if (in_array($section['type'] ?? '', self::READONLY_TYPES, true) || ($section['key'] ?? '') === self::REQUEST) {
                continue;
            }
            foreach (self::inputFields($section) as $field) {
                if (!empty($field['required'])) {
                    $out[] = $section['key'];
                    break;
                }
            }
        }

        return $out;
    }

    public static function optionValues(array $field): array
    {
        return array_map(fn ($o) => (string) $o['value'], $field['options'] ?? []);
    }

    /**
     * Cleans and validates one section's input.
     * @return array{0: array, 1: array<string,string>} [clean values, errors keyed by field key (or items.<key>)]
     */
    public static function clean(array $section, array $input, bool $enforceRequired, array $current = []): array
    {
        $values = [];
        $errors = [];
        foreach (self::inputFields($section) as $field) {
            $key = $field['key'];
            $present = array_key_exists($key, $input);
            $raw = $present ? $input[$key] : ($current[$key] ?? null);
            [$value, $error] = self::cleanValue($field, $raw);
            if ($error) {
                $errors[$key] = $error;
                continue;
            }
            $values[$key] = $value;
            if ($enforceRequired && !empty($field['required']) && ($value === null || $value === '' || $value === false)) {
                $errors[$key] = __('This field is required.');
            }
        }

        if (!empty($section['items'])) {
            $statuses = array_map(fn ($s) => (string) $s['value'], $section['item_statuses'] ?? []);
            $inItems = is_array($input['items'] ?? null) ? $input['items'] : [];
            $curItems = is_array($current['items'] ?? null) ? $current['items'] : [];
            $items = [];
            foreach ($section['items'] as $item) {
                $k = $item['key'];
                $raw = is_array($inItems[$k] ?? null) ? $inItems[$k] : (is_array($curItems[$k] ?? null) ? $curItems[$k] : []);
                $status = isset($raw['status']) && $raw['status'] !== '' ? (string) $raw['status'] : null;
                if ($status !== null && !in_array($status, $statuses, true)) {
                    $errors['items.' . $k] = __('Choose a valid status.');
                    continue;
                }
                $remarks = isset($raw['remarks']) ? mb_substr(trim((string) $raw['remarks']), 0, 1000) : null;
                $value = null;
                if (!empty($section['item_value']) && isset($raw['value']) && $raw['value'] !== '') {
                    if (!is_numeric($raw['value']) || (float) $raw['value'] < 0) {
                        $errors['items.' . $k] = __('Enter an amount of zero or more.');
                        continue;
                    }
                    $value = round((float) $raw['value'], 2);
                }
                if ($enforceRequired && $status === null) {
                    $errors['items.' . $k] = __('Choose a status for every item.');
                }
                $items[$k] = ['status' => $status, 'remarks' => $remarks === '' ? null : $remarks, 'value' => $value];
            }
            $values['items'] = $items;
        }

        return [$values, $errors];
    }

    /** @return array{0: mixed, 1: ?string} */
    private static function cleanValue(array $field, mixed $raw): array
    {
        $type = $field['type'] ?? 'text';
        if (is_string($raw)) {
            $raw = trim($raw);
        }
        if ($type === 'checkbox') {
            return [filter_var($raw, FILTER_VALIDATE_BOOLEAN), null];
        }
        if ($raw === null || $raw === '') {
            return [null, null];
        }
        if (is_array($raw) || is_object($raw)) {
            return [null, __('The value is not valid.')];
        }
        switch ($type) {
            case 'date':
                if (!is_string($raw) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
                    return [null, __('Enter a valid date.')];
                }
                try {
                    $date = Carbon::createFromFormat('Y-m-d', $raw);
                } catch (\Throwable) {
                    return [null, __('Enter a valid date.')];
                }
                if (!$date || $date->format('Y-m-d') !== $raw || $date->year < 1900 || $date->year > 2200) {
                    return [null, __('Enter a valid date.')];
                }

                return [$raw, null];
            case 'number':
            case 'money':
                if (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > 999999999) {
                    return [null, __('Enter a number of zero or more.')];
                }

                return [round((float) $raw, 2), null];
            case 'employee':
            case 'leave':
                return ctype_digit((string) $raw) && (int) $raw > 0 ? [(int) $raw, null] : [null, __('The selection is not valid.')];
            case 'yes_no_na':
                return in_array((string) $raw, ['yes', 'no', 'na'], true) ? [(string) $raw, null] : [null, __('Choose a valid option.')];
            case 'returned_status':
                return in_array((string) $raw, ['returned_yes', 'returned_no', 'damaged', 'missing', 'na'], true) ? [(string) $raw, null] : [null, __('Choose a valid option.')];
            case 'select':
                if (!empty($field['options'])) {
                    return in_array((string) $raw, self::optionValues($field), true) ? [(string) $raw, null] : [null, __('Choose a valid option.')];
                }
                if (($field['options_source'] ?? null) === 'airport') {
                    return ctype_digit((string) $raw) ? [(int) $raw, null] : [null, __('The selection is not valid.')];
                }

                return [mb_substr((string) $raw, 0, 255), null];
            case 'textarea':
                return [mb_substr((string) $raw, 0, 4000), null];
            default:
                return [mb_substr((string) $raw, 0, 255), null];
        }
    }

    /** Canonical JSON of a value (keys sorted recursively): what the data hash covers. */
    public static function canonical(mixed $value): string
    {
        $sort = function ($v) use (&$sort) {
            if (is_array($v)) {
                $isList = array_is_list($v);
                if (!$isList) {
                    ksort($v);
                }
                foreach ($v as $k => $item) {
                    $v[$k] = $sort($item);
                }
            }

            return $v;
        };

        return json_encode($sort($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }
}
