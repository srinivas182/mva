<?php

namespace App\Http\Requests\Auth;

use App\Services\Security\BotCheck;
use App\Services\Security\Passkeys;
use App\Services\Security\StaffSignIns;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        app(BotCheck::class)->form($this); // Sprint 26A: human check when set up

        // Sprint 26A: an account under attack from many networks is locked, whatever the password.
        $guard = app(StaffSignIns::class);
        if ($guard->locked((string) $this->string('email'))) {
            throw ValidationException::withMessages(['email' => 'Too many wrong passwords for this account. Please try again in 15 minutes.']);
        }

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());
            $guard->failed((string) $this->string('email'), $this->ip());

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        // Sprint 26B: an account that must use its passkey cannot get in with the password alone.
        $user = Auth::user();
        if ($user && Passkeys::requiredFor($user)) {
            Auth::guard('web')->logout();
            throw ValidationException::withMessages(['email' => 'This account signs in with its passkey. Choose "Sign in with a passkey".']);
        }
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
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
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
