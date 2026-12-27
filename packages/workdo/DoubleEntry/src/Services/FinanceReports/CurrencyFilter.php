<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Services\CurrencyConversionService;

/**
 * C1b (#63): optional document-currency filter for the sales, credit-note and payments-made registers.
 * It selects documents by their own currency; amounts in company currency still cover only those documents.
 * A document without a currency code is in the company currency.
 */
class CurrencyFilter
{
    /** Validated filter value: '' for all currencies, otherwise a three-letter code. */
    public static function value(mixed $input): string
    {
        $value = is_string($input) ? strtoupper(trim($input)) : 'invalid';
        if ($value !== '' && !preg_match('/^[A-Z]{3}$/', $value)) {
            throw ValidationException::withMessages(['currency' => __('The selected currency is not available.')]);
        }

        return $value;
    }

    public static function apply(Builder $query, string $column, string $value): Builder
    {
        if ($value === '') {
            return $query;
        }
        if ($value === app(CurrencyConversionService::class)->baseCurrency()) {
            return $query->where(fn ($q) => $q->where($column, $value)->orWhereNull($column)->orWhere($column, ''));
        }

        return $query->where($column, $value);
    }

    /** Currencies this company has used on the three registers, company currency first. */
    public static function options(): array
    {
        $base = app(CurrencyConversionService::class)->baseCurrency();
        $used = collect(['sales_invoices', 'credit_notes', 'vendor_payments'])
            ->flatMap(fn ($table) => DB::table($table)->where('created_by', creatorId())->whereNotNull('currency_code')->where('currency_code', '<>', '')->distinct()->pluck('currency_code'))
            ->map(fn ($code) => strtoupper((string) $code))->unique()->reject(fn ($code) => $code === $base)->sort()->values();

        return [$base, ...$used];
    }

    public static function note(string $value): ?string
    {
        return $value === '' ? null : __('Currency: :currency. Only documents in this currency are shown; company-currency totals cover these documents only.', ['currency' => $value]);
    }
}
