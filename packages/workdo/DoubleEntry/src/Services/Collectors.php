<?php

namespace Workdo\DoubleEntry\Services;

use App\Models\User;

/** Who can be a customer's Responsible user (collector): the company owner and its active staff. */
class Collectors
{
    /** id => name, ordered by name. */
    public static function options(?int $company = null): array
    {
        $company ??= (int) creatorId();

        return User::where(fn ($q) => $q->where('id', $company)
                ->orWhere(fn ($w) => $w->where('created_by', $company)->whereNotIn('type', ['client', 'customer', 'vendor'])))
            ->where(fn ($q) => $q->whereNull('is_disable')->orWhere('is_disable', 0))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function valid(?int $userId, ?int $company = null): bool
    {
        return $userId === null || array_key_exists($userId, self::options($company));
    }
}
