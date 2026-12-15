<?php

namespace Workdo\Pos\Support;

/** Permissions of the restaurant part of POS. Used by the seeder and by the migration that grants them. */
class RestaurantPermissions
{
    public static function all(): array
    {
        return [
            ['name' => 'manage-pos-tables', 'module' => 'pos-tables', 'label' => 'Manage Pos Tables'],
            ['name' => 'manage-pos-kitchen', 'module' => 'pos-kitchen', 'label' => 'Manage Pos Dine-in Orders'],
            ['name' => 'view-pos-kitchen-screen', 'module' => 'pos-kitchen', 'label' => 'View Pos Kitchen Screen'],
        ];
    }
}
