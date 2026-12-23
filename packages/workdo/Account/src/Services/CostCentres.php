<?php

namespace Workdo\Account\Services;

use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\CostCentre;

class CostCentres
{
    public static function filter(mixed $value): ?CostCentreFilter
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value === 'none') {
            return new CostCentreFilter(none: true);
        }
        if (!is_string($value) || !ctype_digit($value) || (int) $value < 1 || !CostCentre::forCompany()->whereKey((int) $value)->exists()) {
            return new CostCentreFilter(invalid: true);
        }

        return new CostCentreFilter(id: (int) $value);
    }

    public static function options(?int $keepId = null, array $keepIds = []): array
    {
        $keepIds = array_values(array_unique(array_filter([$keepId, ...$keepIds])));

        return CostCentre::forCompany()
            ->where(fn ($query) => $query->active()->when($keepIds, fn ($query) => $query->orWhereIn('id', $keepIds)))
            ->orderBy('code')->get(['id', 'code', 'name', 'is_active'])->toArray();
    }

    public static function reportOptions(): array
    {
        return CostCentre::forCompany()->orderBy('code')->get(['id', 'code', 'name', 'is_active'])->toArray();
    }

    public static function resolve($requested, ?int $storedId = null): ?int
    {
        if ($requested === null || $requested === '') {
            return null;
        }
        if (!filter_var($requested, FILTER_VALIDATE_INT)) {
            throw ValidationException::withMessages(['cost_centre_id' => __('The selected cost centre is not available.')]);
        }
        $centre = CostCentre::forCompany()->find((int) $requested);
        if (!$centre || (!$centre->is_active && $centre->id !== $storedId)) {
            throw ValidationException::withMessages(['cost_centre_id' => __('The selected cost centre is not available.')]);
        }

        return $centre->id;
    }

    public static function carries(ChartOfAccount|int $account): bool
    {
        $account = is_int($account) || !array_key_exists('created_by', $account->getAttributes()) || !array_key_exists('account_type_id', $account->getAttributes())
            ? ChartOfAccount::where('created_by', creatorId())->find(is_int($account) ? $account : $account->id)
            : $account;
        if (!$account || (int) $account->created_by !== (int) creatorId()) {
            return false;
        }
        $account->loadMissing('accountType.category');
        $category = $account->accountType?->category?->type;
        $code = (int) $account->account_code;
        $category ??= match (true) {
            $code >= 4000 && $code < 5000 => 'revenue',
            $code >= 5000 && $code < 7000 => 'expenses',
            default => null,
        };

        return in_array($category, ['revenue', 'expenses'], true);
    }

    public static function forLine(ChartOfAccount|int $account, ?int $centreId): ?int
    {
        if (!$centreId || !self::carries($account)) {
            return null;
        }
        if (!CostCentre::forCompany()->whereKey($centreId)->exists()) {
            throw ValidationException::withMessages(['cost_centre_id' => __('The selected cost centre is not available.')]);
        }

        return $centreId;
    }
}
