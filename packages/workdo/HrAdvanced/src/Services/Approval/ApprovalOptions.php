<?php

namespace Workdo\HrAdvanced\Services\Approval;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Dropdown data for the approval screens. Everything is limited to one company. */
class ApprovalOptions
{
    /** Active login users of the company (the owner and the users it created): [{id, name}]. */
    public static function users(int $companyId, bool $activeOnly = true): array
    {
        return User::query()
            ->where(fn ($q) => $q->where('id', $companyId)->orWhere('created_by', $companyId))
            ->when($activeOnly, fn ($q) => $q->where('is_disable', 0)->where('is_enable_login', 1))
            ->orderBy('name')->limit(1000)->get(['id', 'name'])
            ->map(fn ($u) => ['id' => (int) $u->id, 'name' => $u->name])->all();
    }

    public static function isCompanyUser(int $companyId, int $userId): bool
    {
        return User::query()->where('id', $userId)->where(fn ($q) => $q->where('id', $companyId)->orWhere('created_by', $companyId))->exists();
    }

    /** Company roles: [{id, name, label}]. */
    public static function roles(int $companyId): array
    {
        return DB::table('roles')->where('created_by', $companyId)->orderBy('name')->get(['id', 'name', 'label'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'label' => $r->label ?: $r->name])->all();
    }

    public static function userName(?int $userId): ?string
    {
        return $userId ? User::where('id', $userId)->value('name') : null;
    }
}
