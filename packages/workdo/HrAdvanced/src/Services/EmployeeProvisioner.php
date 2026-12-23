<?php

namespace Workdo\HrAdvanced\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/** Creates the login-disabled user that every HR employee gets. No password is shared and no email is sent. */
class EmployeeProvisioner
{
    /**
     * Seats left on the company's plan for new users (null = unlimited). Same count as the core canCreateUser() helper.
     */
    public static function seatsLeft(int $companyId): ?int
    {
        $company = User::find($companyId);
        if (!$company || (int) $company->total_user === -1) {
            return null;
        }
        $used = User::where('created_by', $companyId)->whereNotIn('type', ['client', 'vendor'])->where('is_disable', 0)->count();

        return max(0, (int) $company->total_user - $used);
    }

    /** Placeholder address used when the person has no email: `<employee_no>@import.local` (made unique across companies). */
    public static function placeholderEmail(string $employeeNo, int $companyId): string
    {
        $local = strtolower(preg_replace('/[^a-z0-9._-]+/i', '-', trim($employeeNo)) ?: 'employee');
        $local = trim($local, '-.') ?: 'employee';
        foreach (["{$local}@import.local", "{$local}.{$companyId}@import.local"] as $email) {
            if (!User::where('email', $email)->exists()) {
                return $email;
            }
        }

        return "{$local}.{$companyId}." . Str::lower(Str::random(6)) . '@import.local';
    }

    public static function isPlaceholder(?string $email): bool
    {
        return $email !== null && str_ends_with(strtolower($email), '@import.local');
    }

    public static function createLoginDisabledUser(int $companyId, string $name, string $employeeNo, ?string $email = null, ?string $mobile = null, ?int $creatorId = null): User
    {
        $user = new User();
        $user->forceFill([
            'name' => $name,
            'email' => $email ?: self::placeholderEmail($employeeNo, $companyId),
            'mobile_no' => $mobile,
            'password' => Hash::make(Str::random(48)),
            'type' => 'staff',
            'is_enable_login' => false,
            'lang' => 'en',
            'creator_id' => $creatorId ?? $companyId,
            'created_by' => $companyId,
        ])->save();

        $role = Role::where('name', 'staff')->where('created_by', $companyId)->first();
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }
}
