<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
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
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['bail', 'required', 'string', 'email', 'max:255'],
            'password' => \App\Support\PasswordPolicy::existingRules(),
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

        // A new login attempt replaces its previous pending flow. Close its binding
        // before locking the new account (which may belong to another user).
        if ($this->session()->has(\App\Services\SessionRegistry::KEY)) {
            app(\App\Services\SessionRegistry::class)->endCurrent($this);
        }
        $this->session()->forget([\App\Services\SessionRegistry::KEY, 'mfa']);

        // Serialize credential verification with account deactivation.
        $authenticated = DB::transaction(function () {
            $credentials = [...$this->only('email', 'password'), 'deactivated_at' => null,
                fn ($query) => $query->where('password_reset_required', false)->lockForUpdate()];
            $provider = Auth::guard('web')->getProvider();
            $user = $provider->retrieveByCredentials($credentials);
            if ($user && \App\Support\MfaState::needed($user)
                && (\App\Support\MfaState::active($user) || \App\Support\AccountState::baseUsable($user))) {
                if (!$provider->validateCredentials($user, $credentials)) return false;
                $provider->rehashPasswordIfRequired($user, $credentials);
                app(\App\Services\Mfa::class)->begin($this, $user);
                return true;
            }
            return Auth::attempt($credentials, false);
        });

        if (!$authenticated) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => 'A bejelentkezés nem sikerült. Ellenőrizd az e-mail-címedet és a jelszavadat.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());
        $this->session()->flash('auth_error_type', 'warning');

        throw ValidationException::withMessages([
            'email' => 'Túl sok bejelentkezési kísérlet. Próbáld újra '.$seconds.' másodperc múlva.',
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return 'login-pair:'.hash_hmac('sha256', Str::lower((string) $this->string('email')).'|'.$this->ip(), config('app.key'));
    }

    public function messages(): array
    {
        return ['email.*' => 'Adj meg érvényes, legfeljebb 255 karakteres e-mail-címet.',
            'password.*' => 'Adj meg érvényes szöveges jelszót.'];
    }
}
