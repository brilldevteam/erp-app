<?php

namespace Workdo\HrAdvanced\Services\Security;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Workdo\HrAdvanced\Models\HrSetting;
use Workdo\HrAdvanced\Models\HrTwoFactor;
use Workdo\HrAdvanced\Services\AuditLogger;

/**
 * Two-step sign-in (authenticator app) for the HR Advanced module. The roles that must use it are COMPANY DATA
 * (hra_settings), never hard-coded: the plan names "HR, payroll and GM roles", the role names are a placeholder until the company
 * confirms them. The company owner is not locked out unless the owner's role name is in the list.
 *
 * What it protects: every /hr-advanced page and action (middleware EnforceHrTwoFactor). The ERP sign-in itself is unchanged.
 */
class TwoFactorService
{
    public const SESSION_KEY = 'hra_two_factor_verified_at';
    public const KEY_REQUIRED = 'two_factor_required';
    public const KEY_ROLES = 'two_factor_roles';
    public const KEY_HOURS = 'two_factor_session_hours';
    public const DEFAULTS = [self::KEY_REQUIRED => '1', self::KEY_ROLES => 'hr, payroll, general_manager', self::KEY_HOURS => '8'];
    public const RECOVERY_CODES = 8;

    public function __construct(private Google2FA $g2fa)
    {
    }

    // ------------------------------------------------------------ settings

    public function required(int $companyId): bool
    {
        return (string) HrSetting::get($companyId, self::KEY_REQUIRED, self::DEFAULTS[self::KEY_REQUIRED]) === '1';
    }

    /** @return string[] lower-case role names */
    public function roles(int $companyId): array
    {
        $raw = (string) HrSetting::get($companyId, self::KEY_ROLES, self::DEFAULTS[self::KEY_ROLES]);

        return array_values(array_unique(array_filter(array_map(fn ($r) => mb_strtolower(trim($r)), preg_split('/[,;\n]+/', $raw) ?: []))));
    }

    public function sessionHours(int $companyId): int
    {
        $h = (int) HrSetting::get($companyId, self::KEY_HOURS, self::DEFAULTS[self::KEY_HOURS]);

        return $h >= 1 && $h <= 72 ? $h : 8;
    }

    public function saveSettings(int $companyId, array $data, ?int $userId): void
    {
        HrSetting::put($companyId, self::KEY_REQUIRED, !empty($data['required']) ? '1' : '0', true, $userId);
        HrSetting::put($companyId, self::KEY_ROLES, implode(', ', $this->normaliseRoles((string) ($data['roles'] ?? ''))), true, $userId);
        HrSetting::put($companyId, self::KEY_HOURS, (string) max(1, min(72, (int) ($data['hours'] ?? 8))), true, $userId);
    }

    /** @return string[] */
    private function normaliseRoles(string $raw): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($r) => preg_replace('/[^a-z0-9_\- ]/', '', mb_strtolower(trim($r))), preg_split('/[,;\n]+/', $raw) ?: []))));
    }

    // ------------------------------------------------------------ who must use it

    public static function companyOf(User $user): int
    {
        return (int) ($user->type === 'company' || $user->type === 'superadmin' ? $user->id : ($user->created_by ?: $user->id));
    }

    public function enforcedFor(User $user): bool
    {
        $company = self::companyOf($user);
        if (!$this->required($company)) {
            return false;
        }
        $roles = $this->roles($company);
        if (!$roles) {
            return false;
        }
        $mine = $user->roles->pluck('name')->map(fn ($n) => mb_strtolower((string) $n))->all();

        return (bool) array_intersect($roles, $mine);
    }

    public function record(User $user): ?HrTwoFactor
    {
        return HrTwoFactor::where('user_id', $user->id)->first();
    }

    public function isSetUp(User $user): bool
    {
        return (bool) $this->record($user)?->isConfirmed();
    }

    // ------------------------------------------------------------ session

    public function isVerified(User $user): bool
    {
        $at = session(self::SESSION_KEY);
        if (!is_int($at)) {
            return false;
        }

        return $at > now()->subHours($this->sessionHours(self::companyOf($user)))->getTimestamp();
    }

    public function markVerified(): void
    {
        session([self::SESSION_KEY => now()->getTimestamp()]);
        session()->regenerate();
    }

    public function forget(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    // ------------------------------------------------------------ setup

    /** Starts (or restarts) the set-up: a fresh unconfirmed secret. A confirmed set-up is never replaced here. */
    public function beginSetup(User $user): HrTwoFactor
    {
        $row = $this->record($user);
        if ($row && $row->isConfirmed()) {
            return $row;
        }

        return HrTwoFactor::updateOrCreate(['user_id' => $user->id], [
            'secret' => $this->g2fa->generateSecretKey(32), 'recovery_codes' => null, 'confirmed_at' => null, 'last_used_step' => null,
            'created_by' => self::companyOf($user),
        ]);
    }

    public function otpauthUrl(User $user, HrTwoFactor $row): string
    {
        return $this->g2fa->getQRCodeUrl(config('app.name', 'Wazely ERP'), $user->email, $row->secret);
    }

    public function qrSvg(string $otpauth): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd()));

        return $writer->writeString($otpauth);
    }

    /**
     * Confirms the set-up with the first code. Returns the recovery codes (shown once), or null when the code is wrong.
     * @return string[]|null
     */
    public function confirm(User $user, string $code): ?array
    {
        $row = $this->record($user);
        if (!$row || $row->isConfirmed()) {
            return null;
        }
        $step = $this->acceptCode($row, $code);
        if ($step === null) {
            return null;
        }
        $plain = $this->newRecoveryCodes();
        $row->forceFill(['confirmed_at' => now(), 'last_used_step' => $step, 'last_verified_at' => now(), 'recovery_codes' => array_map(fn ($c) => $this->hashCode($c), $plain)])->save();
        AuditLogger::record('hra_two_factor', $row->id, self::companyOf($user), null, ['two_factor' => [null, 'enabled for ' . $user->email]]);

        return $plain;
    }

    // ------------------------------------------------------------ sign-in step

    /** A 6-digit app code or a recovery code (a recovery code works once). */
    public function verify(User $user, string $input): bool
    {
        $row = $this->record($user);
        if (!$row || !$row->isConfirmed()) {
            return false;
        }
        $input = trim($input);
        if (preg_match('/^\d{6}$/', preg_replace('/\s+/', '', $input) ?? '')) {
            $step = $this->acceptCode($row, $input);
            if ($step === null) {
                return false;
            }
            $row->forceFill(['last_used_step' => $step, 'last_verified_at' => now()])->save();

            return true;
        }

        return $this->useRecoveryCode($row, $input, $user);
    }

    /** Timestamp step of an accepted code, or null. A step that was already used is refused (no replay). */
    private function acceptCode(HrTwoFactor $row, string $code): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $result = $this->g2fa->verifyKeyNewer($row->secret, $code, (int) ($row->last_used_step ?? 0), 1);
        if ($result === false) {
            return null;
        }
        // Claim the step atomically: of two requests with the same code only one updates a row.
        $claimed = HrTwoFactor::where('id', $row->id)->where(fn ($q) => $q->whereNull('last_used_step')->orWhere('last_used_step', '<', (int) $result))->update(['last_used_step' => (int) $result]);
        if ($claimed !== 1) {
            return null;
        }
        $row->last_used_step = (int) $result;

        return (int) $result;
    }

    private function useRecoveryCode(HrTwoFactor $row, string $input, User $user): bool
    {
        $hash = $this->hashCode(strtoupper(preg_replace('/[\s-]+/', '', $input) ?? ''));
        $codes = $row->recovery_codes ?? [];
        foreach ($codes as $i => $stored) {
            if (hash_equals((string) $stored, $hash)) {
                unset($codes[$i]);
                $row->forceFill(['recovery_codes' => array_values($codes), 'last_verified_at' => now()])->save();
                AuditLogger::record('hra_two_factor', $row->id, self::companyOf($user), null, ['recovery_code_used' => [null, count($codes) . ' left']]);

                return true;
            }
        }

        return false;
    }

    /** @return string[] */
    private function newRecoveryCodes(): array
    {
        $codes = [];
        while (count($codes) < self::RECOVERY_CODES) {
            $codes[] = strtoupper(Str::random(10));
        }

        return $codes;
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', strtoupper($code), (string) config('app.key'));
    }

    public function recoveryLeft(User $user): int
    {
        return count($this->record($user)?->recovery_codes ?? []);
    }

    // ------------------------------------------------------------ admin

    /** The company removes someone's set-up (lost phone). They set it up again at the next visit. */
    public function reset(int $companyId, User $target, ?User $actor): bool
    {
        $row = HrTwoFactor::where('user_id', $target->id)->where('created_by', $companyId)->first();
        if (!$row) {
            return false;
        }
        $row->delete();
        AuditLogger::record('hra_two_factor', (int) $row->id, $companyId, null, ['two_factor' => ['enabled', 'reset for ' . $target->email . ' by ' . ($actor?->email ?? 'system')]]);

        return true;
    }

    /** Role names held by people of this company (so another company's role names are never listed). */
    public function companyRoleNames(int $companyId): array
    {
        return DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->join('users', 'users.id', '=', 'model_has_roles.model_id')
            ->where('model_has_roles.model_type', User::class)->where(fn ($q) => $q->where('users.created_by', $companyId)->orWhere('users.id', $companyId))
            ->distinct()->orderBy('roles.name')->pluck('roles.name')->all();
    }

    /** Users of the company that the rule applies to, with their state. */
    public function enforcedUsers(int $companyId): array
    {
        $roles = $this->roles($companyId);
        if (!$this->required($companyId) || !$roles) {
            return [];
        }
        $users = User::query()->where(fn ($q) => $q->where('created_by', $companyId)->orWhere('id', $companyId))
            ->whereHas('roles', fn ($q) => $q->whereIn(DB::raw('lower(name)'), $roles))->with('roles:id,name')->orderBy('name')->limit(500)->get(['id', 'name', 'email']);
        $rows = HrTwoFactor::whereIn('user_id', $users->pluck('id'))->get()->keyBy('user_id');

        return $users->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'roles' => $u->roles->pluck('name')->values()->all(),
            'status' => ($rows[$u->id] ?? null)?->isConfirmed() ? 'on' : (isset($rows[$u->id]) ? 'pending' : 'off'),
            'last_verified_at' => ($rows[$u->id] ?? null)?->last_verified_at?->format('Y-m-d H:i'),
        ])->values()->all();
    }
}
