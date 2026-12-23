<?php

namespace Workdo\HrAdvanced\Services\Exit;

use App\Models\User;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrExitEvent;

/** Writes the append-only trail of an exit case (hra_exit_events). Never throws into the caller's business action. */
class ExitEventLogger
{
    public static function log(HrExitCase|int $case, string $action, ?User $actor = null, ?string $note = null, array $meta = []): void
    {
        try {
            $case = $case instanceof HrExitCase ? $case : HrExitCase::findOrFail($case);
            $http = !app()->runningInConsole() && $actor !== null;
            HrExitEvent::createForCompany((int) $case->created_by, [
                'exit_case_id' => $case->id, 'action' => $action, 'actor_user_id' => $actor?->id,
                'note' => $note !== null ? mb_substr($note, 0, 2000) : null, 'meta' => $meta ?: null,
                'ip' => $http ? mb_substr((string) request()->ip(), 0, 45) : null,
            ], $actor?->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
