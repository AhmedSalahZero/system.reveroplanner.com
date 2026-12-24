<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\SetsLocaleFromRequest;
use App\Services\Auth\EmailVerificationService;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /** Wrong passwords allowed from one internet address (a whole office may share one), and for how long they count. */
    private const ADDRESS_TRIES = 30;

    private const ADDRESS_SECONDS = 600;

    use SetsLocaleFromRequest;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email'    => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'locale'   => ['nullable', 'string', 'in:en,ar'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->applyRequestLocale();
    }

    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());
            RateLimiter::hit($this->addressKey(), self::ADDRESS_SECONDS);

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        $user = Auth::user();

        if ($user && ! $user->hasVerifiedEmail()) {
            Auth::logout();

            $this->applyRequestLocale(
                $this->input('locale') ?: $user->language
            );

            $codeSent = app(EmailVerificationService::class)->sendForLogin($user);

            throw ValidationException::withMessages([
                'needs_verification'     => '1',
                'verification_code_sent' => $codeSent ? '1' : '0',
            ]);
        }

        if ($user && ! $user->is_active) {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => __('errors.account_suspended'),
            ]);
        }

        if ($user && ! $user->isSuperAdmin() && ! $user->company?->isActive()) {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => __('errors.company_suspended'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    public function ensureIsNotRateLimited(): void
    {
        $key = match (true) {
            RateLimiter::tooManyAttempts($this->throttleKey(), 5) => $this->throttleKey(),
            RateLimiter::tooManyAttempts($this->addressKey(), self::ADDRESS_TRIES) => $this->addressKey(),
            default => null,
        };
        if ($key === null) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($key);

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }

    /** Wrong passwords from one internet address, whoever they were for. A right one does not clear it. */
    private function addressKey(): string
    {
        return 'login-address|'.$this->ip();
    }
}
