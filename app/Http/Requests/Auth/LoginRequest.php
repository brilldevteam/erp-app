<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Models\User;

class LoginRequest extends FormRequest
{
    /**
     * Maximum login attempts before rate limiting
     */
    const MAX_LOGIN_ATTEMPTS = 5;
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
    public function rules(): array
    {
        $rules = [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];

        // Add reCAPTCHA validation if enabled and add-on is active
        if (admin_setting('recaptcha_enabled') === 'on' && Module_is_active('GoogleCaptcha')) {
            $rules['recaptcha_token'] = ['required', 'recaptcha'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'email.required' => __('Email address is required.'),
            'email.string' => __('Email must be a valid string.'),
            'email.email' => __('Please enter a valid email address.'),
            'password.required' => __('Password is required.'),
            'password.string' => __('Password must be a valid string.'),
            'recaptcha_token.required' => __('Please complete the reCAPTCHA verification.'),
            'recaptcha_token.recaptcha' => __('reCAPTCHA verification failed. Please try again.'),
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        // Portal users must remain explicitly enabled and linked to a party
        // whose saved contact email matches the login identity.
        $user = Auth::user();
        if ($user && (!$user->is_enable_login || (bool) $user->is_disable || !$this->hasValidPartyPortalAccess($user))) {
            Auth::logout();
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => __('Your account has been disabled. Please contact the administrator.'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    private function hasValidPartyPortalAccess(User $user): bool
    {
        if ($user->type === 'client' && $user->hasRole('production-client')) {
            return $this->hasValidProductionClientAccess($user);
        }

        $table = match ($user->type) {
            'client' => 'customers',
            'vendor' => 'vendors',
            default => null,
        };

        if (!$table) {
            return true;
        }

        $partyEmail = DB::table($table)
            ->where('user_id', $user->id)
            ->value('contact_person_email');

        $partyEmail = strtolower(trim((string) $partyEmail));
        $userEmail = strtolower(trim((string) $user->email));

        return $partyEmail !== ''
            && $partyEmail === $userEmail
            && !str_ends_with($userEmail, '@import.local');
    }

    private function hasValidProductionClientAccess(User $user): bool
    {
        $userEmail = strtolower(trim((string) $user->email));

        if ($userEmail === '' || str_ends_with($userEmail, '@import.local')) {
            return false;
        }

        return DB::table('project_clients')
            ->join('projects', 'projects.id', '=', 'project_clients.project_id')
            ->where('project_clients.client_id', $user->id)
            ->where('projects.category', 'production')
            ->where('projects.created_by', $user->created_by)
            ->exists();
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_LOGIN_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        $email = $this->string('email');
        if (empty($email)) {
            $email = 'unknown';
        }
        return Str::transliterate(Str::lower($email).'|'.$this->ip());
    }
}
