<?php

namespace App\Http\Requests\Auth;

use App\Support\Tenancy\CurrentSchool;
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
     * The resolved rate limiting throttle key.
     */
    protected ?string $throttleKey = null;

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

        $credentials = $this->credentials();

        if ($credentials === null || ! Auth::attempt($credentials, $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey(), self::LOCKOUT_SECONDS);

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        Auth::user()->forceFill(['last_login_at' => now()])->saveQuietly();
    }

    /** Lock out for 15 minutes after 5 failed attempts. */
    public const LOCKOUT_SECONDS = 900;

    /**
     * Credentials scoped to the host: on a school host only that school's
     * users can sign in; on the back office host only platform admins.
     * The public platform site has no login.
     *
     * @return array<string, mixed>|null
     */
    protected function credentials(): ?array
    {
        $context = app(CurrentSchool::class);
        $credentials = [
            'email' => Str::lower($this->string('email')),
            'password' => $this->string('password')->toString(),
            'is_active' => true,
        ];

        if ($context->check()) {
            return $credentials + ['school_id' => $context->id()];
        }

        if ($context->isPlatform()) {
            return $credentials + ['school_id' => null, 'is_platform_admin' => true];
        }

        return null;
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
        if ($this->throttleKey !== null) {
            return $this->throttleKey;
        }

        $email = $this->input('email');

        $credentials = $this->credentials();

        $user = is_string($email) && $email !== '' && $credentials !== null
            ? Auth::getProvider()->retrieveByCredentials(array_diff_key($credentials, ['password' => true]))
            : null;

        return $this->throttleKey = $user
            ? 'user:'.$user->getAuthIdentifier().'|'.$this->ip()
            : Str::transliterate($this->getHost().'|'.Str::lower($this->string('email')).'|'.$this->ip());
    }
}
