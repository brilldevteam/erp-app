<?php

namespace Workdo\HrAdvanced\Services\Forms;

use App\Models\User;
use Workdo\HrAdvanced\Models\HrFormEvent;
use Workdo\HrAdvanced\Models\HrFormRequest;

/** Append-only access log (hra_form_events): who viewed, printed, downloaded, signed or decided a form, from where. */
class FormEventLogger
{
    public static function log(int $companyId, ?HrFormRequest $form, string $action, ?User $user, array $meta = []): HrFormEvent
    {
        $http = !app()->runningInConsole();

        return HrFormEvent::createForCompany($companyId, [
            'form_request_id' => $form?->id, 'action' => $action, 'user_id' => $user?->id,
            'ip' => $http ? mb_substr((string) request()->ip(), 0, 45) : null,
            'user_agent' => $http ? mb_substr((string) request()->userAgent(), 0, 255) : null,
            'meta' => $meta ?: null,
        ], $user?->id);
    }
}
