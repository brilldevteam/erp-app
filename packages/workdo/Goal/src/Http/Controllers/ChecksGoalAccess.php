<?php

namespace Workdo\Goal\Http\Controllers;

use Illuminate\Support\Facades\Auth;

/** The same rule as the lists: "manage-any" covers the company's records, "manage-own" only those the person made. */
trait ChecksGoalAccess
{
    private function canAccess($record, string $name): bool
    {
        $user = Auth::user();

        return $record->created_by == creatorId()
            && ($user->can("manage-any-$name") || ($user->can("manage-own-$name") && $record->creator_id == $user->id));
    }
}
