<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Auth\LoginRequest as BrowserLoginRequest;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A sign-in from the mobile app, limited like the one on the website.
 */
class LoginRequest extends BrowserLoginRequest
{
    protected function prepareForValidation(): void
    {
        // Phone keyboards like to start with a capital letter.
        if (is_string($this->input('login'))) {
            $this->merge(['login' => Str::lower(trim($this->input('login')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'login.required' => 'Enter your username.',
            'password.required' => 'Enter your password.',
        ];
    }

    /**
     * The account these credentials belong to, without starting a browser
     * session.
     *
     * @throws ValidationException
     */
    public function account(): User
    {
        $this->ensureIsNotRateLimited();

        $login = $this->string('login')->toString();
        $user = User::query()->where(filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username', $login)->first();

        if (! $user || ! $user->is_active || ! Hash::check($this->string('password')->toString(), $user->password)) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        RateLimiter::clear($this->throttleKey());

        if (! $user->canUseApp()) {
            throw ValidationException::withMessages(['login' => 'This account cannot use the app. Please sign in on the website.']);
        }

        return $user;
    }
}
