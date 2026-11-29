<?php

namespace App\Services\Workspace;

use App\Models\Setting;
use App\Models\User;

/**
 * The company-wide default for the menu: "workspace" (Home of apps, one sidebar per app) or "classic".
 * Stored as one company setting (`workspace_nav_default`), so there is no migration. A person's own choice (kept in
 * their browser) still wins; this only decides what people who have not chosen see. It is a plain word, never a secret.
 */
class WorkspaceDefault
{
    public const KEY = 'workspace_nav_default';

    public const MODES = ['classic', 'workspace'];

    /** Plain (unencrypted) cookie holding the person's own menu choice; it is only a display preference. */
    public const COOKIE = 'wazely_nav';

    /** The company a user belongs to: the company account itself, or the company that created a staff/client user. */
    public static function companyId(User $user): int
    {
        return (int) (in_array($user->type, ['company', 'superadmin'], true) ? $user->id : $user->created_by);
    }

    /** Platform admins and platform support staff have their own menus; the workspace is for company users only. */
    public static function appliesTo(User $user): bool
    {
        return $user->type !== 'superadmin' && ! $user->isPlatformSupport();
    }

    public static function get(User $user): string
    {
        $value = Setting::where('key', self::KEY)->where('created_by', self::companyId($user))->value('value');

        return in_array($value, self::MODES, true) ? $value : 'classic';
    }

    public static function canManage(User $user): bool
    {
        return self::appliesTo($user) && $user->can('edit-system-settings');
    }

    public static function set(User $user, string $mode): void
    {
        setSetting(self::KEY, $mode, self::companyId($user), false);
    }
}
