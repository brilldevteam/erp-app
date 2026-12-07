<?php

namespace App\Support;

use App\Models\User;

/** Which kinds of invoice and quotation a person may create. Keep in step with resources/js/utils/sales-item-types.ts. */
class SalesItemTypes
{
    /** @return list<string> */
    public static function allowed(?User $user): array
    {
        $types = array_values(array_filter(['product', 'service'], fn ($type) => $user?->canAny(["manage-{$type}s", "create-{$type}s"])));

        // Roles with neither (older sales roles) keep both.
        return $types ?: ['product', 'service'];
    }

    public static function allows(?User $user, ?string $type): bool
    {
        return $type === null || in_array($type, self::allowed($user), true);
    }
}
