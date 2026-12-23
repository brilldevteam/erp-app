<?php

namespace Workdo\HrAdvanced\Services\Forms;

use Illuminate\Validation\ValidationException;

/**
 * The signed data (or signature image) of a form no longer matches its signature hashes at the moment money or status would be posted.
 * A normal validation error for the user; FormRequestService::act records the `integrity_failed` form event after the rollback.
 */
class FormIntegrityException extends ValidationException
{
    /** @var array<int, array{section: string, reason: string}> */
    public array $broken = [];

    public static function for(array $broken): self
    {
        $e = self::withMessages(['form' => __('The signed form data changed after signing. Ask IT to review before approving.')]);
        $e->broken = $broken;

        return $e;
    }
}
