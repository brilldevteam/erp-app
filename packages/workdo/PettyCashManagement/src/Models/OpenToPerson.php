<?php

namespace Workdo\PettyCashManagement\Models;

use App\Models\User;

/** The same rule the lists use: "manage any" opens the company's records, "manage own" only the person's own. */
trait OpenToPerson
{
    public function isOpenTo(User $user): bool
    {
        if ((int) $this->created_by !== (int) creatorId()) {
            return false;
        }
        if ($user->can('manage-any-' . static::PERMISSION)) {
            return true;
        }

        $people = [(int) $this->creator_id, (int) ($this->getAttributes()['user_id'] ?? 0)];

        return $user->can('manage-own-' . static::PERMISSION) && in_array((int) $user->id, $people, true);
    }
}
