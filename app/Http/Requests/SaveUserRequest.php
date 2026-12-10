<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\Person;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * An account being added or changed. Only the area fields that belong to the
 * chosen role are kept.
 */
class SaveUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['name', 'username', 'email'] as $field) {
            if (is_string($this->input($field))) {
                $value = Str::squish($this->input($field));
                $this->merge([$field => $field === 'name' ? $value : Str::lower($value)]);
            }
        }

        if ($this->has('purok')) {
            $this->merge(['purok' => Person::purokName($this->input('purok'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $account = $this->route('user');
        $of = fn (UserRole ...$roles): string => 'exclude_unless:role,'.implode(',', array_column($roles, 'value'));

        return [
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/', Rule::unique(User::class)->ignore($account)],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($account)],
            // There is only one administrator, so no other account can be given that role.
            'role' => [
                'required',
                $account?->isAdministrator()
                    ? Rule::enum(UserRole::class)
                    : Rule::enum(UserRole::class)->except([UserRole::Administrator]),
            ],
            'district' => [$of(UserRole::DistrictCoordinator), 'required', 'integer', Rule::in([1, 2])],
            'municipality_id' => [
                $of(UserRole::MunicipalCoordinator, UserRole::BarangayCoordinator, UserRole::PurokPresident),
                'required',
                'integer',
                Rule::exists('municipalities', 'id'),
            ],
            'barangay_id' => [
                $of(UserRole::BarangayCoordinator, UserRole::PurokPresident),
                'required',
                'integer',
                Rule::exists('barangays', 'id')->where('municipality_id', $this->integer('municipality_id')),
            ],
            'purok' => [$of(UserRole::PurokPresident), 'required', ...Person::PUROK_RULES],
            'password' => [$account === null ? 'required' : 'nullable', 'string', Password::defaults()],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter the full name.',
            'username.required' => 'Enter a username.',
            'username.regex' => 'Use only letters, numbers, dots, dashes and underscores, without spaces.',
            'username.unique' => 'This username is already taken.',
            'email.unique' => 'This email address belongs to another account.',
            'role.required' => 'Choose a role.',
            'role.Illuminate\\Validation\\Rules\\Enum' => 'The system has only one administrator. Choose another role.',
            'district.required' => 'Choose a district.',
            'municipality_id.required' => 'Choose a municipality.',
            'barangay_id.required' => 'Choose a barangay.',
            'barangay_id.exists' => 'Choose a barangay of that municipality.',
            'purok.required' => 'Enter the purok.',
            'purok.regex' => Person::PUROK_HINT,
            'password.required' => 'Enter a password.',
        ];
    }

    /**
     * Nobody can lock themselves out, so there is always an administrator.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->user()->is($this->route('user'))) {
                    return;
                }

                if ($this->input('role') !== UserRole::Administrator->value) {
                    $validator->errors()->add('role', 'You cannot remove your own administrator role.');
                }

                if (! $this->boolean('is_active')) {
                    $validator->errors()->add('is_active', 'You cannot deactivate your own account.');
                }
            },
        ];
    }
}
