<?php

namespace App\Http\Requests;

use App\Enums\Education;
use App\Enums\IncomeLevel;
use App\Enums\Sector;
use App\Enums\Sex;
use App\Enums\UserRole;
use App\Models\Barangay;
use App\Models\Person;
use App\Services\AffiliationLevels;
use App\Services\GovernmentPrograms;
use App\Services\VoterRegistrar;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateVoterRequest extends FormRequest
{
    private const OLDEST_AGE = 120;

    protected function prepareForValidation(): void
    {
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
        $earliest = now()->subYears(self::OLDEST_AGE + 1)->toDateString();

        return [
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['present', 'nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'sex' => ['required', Rule::enum(Sex::class)],
            'birthdate' => ['present', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today', "after:{$earliest}"],
            'recorded_age' => ['present', 'nullable', 'required_without:birthdate', 'integer', 'between:0,'.self::OLDEST_AGE],
            'contact_number' => ['present', 'nullable', 'string', 'max:30'],
            'barangay_id' => [
                'bail',
                'required',
                'integer',
                Rule::exists('barangays', 'id'),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! Barangay::query()->withinAreaOf($this->user())->whereKey($value)->exists()) {
                        $fail('Choose a barangay in your area.');
                    }
                },
            ],
            'purok' => [
                'bail',
                'required',
                ...Person::PUROK_RULES,
                Rule::when($this->user()->role === UserRole::PurokPresident, [Rule::in([$this->user()->purok])]),
            ],
            'income_level' => ['present', 'nullable', Rule::enum(IncomeLevel::class)],
            'education' => ['present', 'nullable', Rule::enum(Education::class)],
            'government_program' => ['present', 'nullable', 'integer', Rule::in(array_column(app(GovernmentPrograms::class)->options(), 'value'))],
            'affiliation' => ['present', 'nullable', Rule::in(app(AffiliationLevels::class)->values())],
            'sectors' => ['sometimes', 'array'],
            'sectors.*' => ['string', Rule::in(Sector::storedValues())],
            'is_active_voter' => ['required', 'boolean'],
            'uses_social_media' => ['required', 'boolean'],
            'is_leader' => ['required', 'boolean'],
            'has_consent' => ['required', 'boolean'],
            'different_person' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.required' => 'Enter the first name.',
            'last_name.required' => 'Enter the last name.',
            'recorded_age.required_without' => 'Enter a birthdate or an age.',
            'barangay_id.required' => 'Choose a barangay.',
            'purok.required' => 'Enter the purok.',
            'purok.regex' => Person::PUROK_HINT,
            'purok.in' => 'You can only record people of your own purok.',
        ];
    }

    /**
     * A change must not contradict the family connections already recorded,
     * and a new name must not already belong to someone else on the list.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var Person $person */
                $person = $this->route('person');
                $sex = $this->enum('sex', Sex::class);

                if ($sex !== $person->sex) {
                    $column = $sex === Sex::Female ? 'father_id' : 'mother_id';

                    if (Person::query()->where($column, $person->id)->exists()) {
                        $validator->errors()->add('sex', 'This person is recorded as a '.($column === 'father_id' ? 'father' : 'mother').'. Remove that link before changing the sex.');
                    }
                }

                $age = $this->filled('birthdate')
                    ? (int) Carbon::parse($this->string('birthdate')->toString())->age
                    : $this->integer('recorded_age');

                if ($person->spouse_id !== null && $age < Person::VOTING_AGE) {
                    $validator->errors()->add($this->filled('birthdate') ? 'birthdate' : 'recorded_age', 'This person has a spouse on record. Remove that link before recording an age under 18.');
                }
            },
            function (Validator $validator): void {
                /** @var Person $person */
                $person = $this->route('person');

                if ($validator->errors()->isNotEmpty() || $this->boolean('different_person') || ! $this->renames($person)) {
                    return;
                }

                $matches = app(VoterRegistrar::class)->possibleDuplicates(
                    $this->user(),
                    $this->string('first_name')->toString(),
                    $this->input('middle_name'),
                    $this->string('last_name')->toString(),
                    $person,
                );

                if ($matches->isNotEmpty()) {
                    $validator->errors()->add('different_person', 'This name is already on the list. Check the record, or confirm that this is a different person.');
                }
            },
        ];
    }

    /** Whether the first or last name now differs from the one on record. */
    private function renames(Person $person): bool
    {
        $same = fn (?string $recorded, ?string $typed): bool => mb_strtolower(trim((string) $recorded)) === mb_strtolower(trim((string) $typed));

        return ! $same($person->first_name, $this->input('first_name')) || ! $same($person->last_name, $this->input('last_name'));
    }
}
