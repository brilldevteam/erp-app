<?php

namespace Workdo\Hrm\Http\Requests\Concerns;

use App\Support\CountryAddressValidation;
use Illuminate\Validation\Rule;

/**
 * Employee address rules. Qatar uses zone / street / building and QID,
 * Saudi Arabia uses the national address and National ID / Iqama,
 * every other country keeps the normal address lines.
 */
trait ValidatesEmployeeAddress
{
    public const EMPLOYEE_ADDRESS_EXTRA_FIELDS = [
        'country_code', 'zone_number', 'street_number', 'building_number',
        'street_name', 'district', 'secondary_number', 'qid_number', 'saudi_identity_number',
    ];

    protected function prepareForValidation(): void
    {
        $normalized = CountryAddressValidation::normalize([
            'country' => $this->input('country'),
            'country_code' => $this->input('country_code'),
        ]);
        $this->merge(['country_code' => $normalized['country_code'] !== '' ? $normalized['country_code'] : null]);
    }

    protected function employeeAddressRules(): array
    {
        $code = fn () => strtoupper((string) $this->input('country_code'));
        $isQatar = fn () => $code() === 'QA';
        $isSaudi = fn () => $code() === 'SA';
        $isOther = fn () => !in_array($code(), ['QA', 'SA'], true);

        return [
            'country' => 'required|string|max:100',
            'country_code' => ['nullable', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'address_line_1' => [Rule::requiredIf($isOther), 'nullable', 'string', 'max:255'],
            'address_line_2' => 'nullable|string|max:255',
            'city' => [Rule::requiredIf(fn () => !$isQatar()), 'nullable', 'string', 'max:100'],
            'state' => [Rule::requiredIf($isOther), 'nullable', 'string', 'max:100'],
            'postal_code' => [Rule::requiredIf(fn () => !$isQatar()), 'nullable', 'string', 'max:20', Rule::when($isSaudi, ['regex:/^\d{5}$/'])],
            'zone_number' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'street_number' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'building_number' => [Rule::requiredIf($isSaudi), 'nullable', 'string', 'max:20', Rule::when($isQatar, ['regex:/^\d+$/']), Rule::when($isSaudi, ['regex:/^\d{4}$/'])],
            'street_name' => [Rule::requiredIf($isSaudi), 'nullable', 'string', 'max:255'],
            'district' => [Rule::requiredIf($isSaudi), 'nullable', 'string', 'max:255'],
            'secondary_number' => [Rule::requiredIf($isSaudi), 'nullable', 'string', 'regex:/^\d{4}$/'],
            'qid_number' => ['nullable', 'string', 'regex:/^\d{11}$/'],
            'saudi_identity_number' => ['nullable', 'string', 'regex:/^[12]\d{9}$/'],
        ];
    }

    protected function employeeAddressMessages(): array
    {
        return [
            'qid_number.regex' => __('QID No. must be exactly 11 digits.'),
            'saudi_identity_number.regex' => __('National ID / Iqama No. must be 10 digits and start with 1 or 2.'),
            'zone_number.regex' => __('This field must contain only numbers.'),
            'street_number.regex' => __('This field must contain only numbers.'),
            'building_number.regex' => __('Building Number must contain only numbers (4 digits for Saudi Arabia).'),
            'secondary_number.regex' => __('Secondary Number must be exactly 4 digits.'),
            'postal_code.regex' => __('Postal Code must be exactly 5 digits.'),
        ];
    }
}
