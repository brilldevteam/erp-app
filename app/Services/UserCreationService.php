<?php

namespace App\Services;

use App\Services\Audit\AuditTrail;
use App\Events\CreateUser;
use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Exception;
use Spatie\Permission\Models\Role;

class UserCreationService
{
    /**
     * User rules, the email is unique within the company.
     * Create: no user id, with password. Edit: pass the user id so its own email is allowed, no password.
     */
    public static function rules(?int $userId = null, bool $withPassword = true): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            // Unique across all companies: login finds the account by email alone.
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'mobile_no' => 'nullable|string|regex:/^\+\d{1,3}\d{9,13}$/',
        ];
        if ($withPassword) {
            $rules['password'] = 'required|confirmed|min:6';
        }

        return $rules;
    }

    public static function withUpdateUserRules(array $rules, ?int $userId): array
    {
        return array_merge($rules, self::rules($userId, false));
    }

    public static function isNewUser(Request $request): bool
    {
        return $request->input('user_mode') === 'new';
    }

    public static function withNewUserRules(array $rules, Request $request, string $userField = 'user_id'): array
    {
        if (self::isNewUser($request)) {
            unset($rules[$userField]);
            $rules = array_merge($rules, self::rules());
        }
        $rules['user_mode'] = 'nullable|in:existing,new';

        return $rules;
    }

    /**
     * The current company's role with the given name
     */
    public static function companyRole(string $name): ?Role
    {
        return Role::where('name', $name)->where('created_by', creatorId())->first();
    }

    public static function create(array $data, Role $role, ?Request $eventRequest = null): User
    {
        $emailVerified = $data['email_verified'] ?? admin_setting('enableEmailVerification') !== 'on';

        $user = new User();
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->mobile_no = $data['mobile_no'] ?? null;
        $user->password = Hash::make($data['password']);
        $user->type = $role->name;
        $user->is_enable_login = $data['is_enable_login'] ?? true;
        $user->lang = company_setting('defaultLanguage') ?? 'en';
        $user->email_verified_at = $emailVerified ? now() : null;
        if (!empty($data['avatar'])) {
            $user->avatar = $data['avatar'];
        }
        $user->creator_id = Auth::id();
        $user->created_by = creatorId();
        app(AuditTrail::class)->created(function () use ($user, $role) {
            $user->save();
            $user->assignRole($role);

            return $user;
        });

        if ($eventRequest) {
            // Dispatch event for packages to handle their fields
            CreateUser::dispatch($eventRequest, $user);
        }

        return $user;
    }

    /**
     * Create the user from the "New" option fields.
     * Throws an Exception with a readable message, the calling controller handles it.
     */
    public static function createFromRequest(Request $request, string $roleName): User
    {
        $checkUser = canCreateUser();
        if (!$checkUser['can_create']) {
            throw new Exception($checkUser['message']);
        }
        $role = self::companyRole($roleName);
        if (!$role) {
            throw new Exception(__('The required role is not available.'));
        }

        $user = self::create([
            'name' => $request->input('name'),
            'email' => $request->input('email'),
            'mobile_no' => $request->input('mobile_no'),
            'password' => $request->input('password'),
        ], $role, $request);

        // Welcome and verification mails; a mail failure never stops the save, its message is shown next to the success message
        if ($mailError = self::sendNewUserMails($user, $request->input('password'))) {
            session()->flash('error', $mailError);
        }

        return $user;
    }

    /**
     * Keep the linked user in sync with the name, email and mobile edited on a module form
     */
    public static function updateUser(?User $user, array $data): void
    {
        if (!$user) {
            return;
        }

        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->mobile_no = $data['mobile_no'] ?? null;
        app(AuditTrail::class)->record($user, 'changed', fn () => $user->save());
    }

    /**
     * Send the welcome and verification mails.
     * Returns the error message when a mail could not be sent, null when all went fine.
     */
    public static function sendNewUserMails(User $user, string $password): ?string
    {
        try {
            if (company_setting('New User') == 'on') {
                $message = EmailTemplate::sendEmailTemplate('New User', [$user->email], [
                    'name' => $user->name,
                    'email' => $user->email,
                    'password' => $password,
                ]);
                if (empty($message['is_success']) && !empty($message['error'])) {
                    return $message['error'];
                }
            }

            if (is_null($user->email_verified_at) && admin_setting('enableEmailVerification') === 'on') {
                SetConfigEmail(creatorId());
                $user->sendEmailVerificationNotification();
            }
        } catch (\Throwable $e) {
            return __('Mail not sent: :error', ['error' => $e->getMessage()]);
        }

        return null;
    }
}
