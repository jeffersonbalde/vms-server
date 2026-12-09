<?php

namespace App\Http\Requests;

use App\Enums\Relation;
use App\Models\Person;
use App\Services\VoterRegistrar;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A new person. The details follow the same rules as an edit.
 */
class StoreVoterRequest extends UpdateVoterRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['first_name', 'middle_name', 'last_name'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => Str::squish($this->input($field))]);
            }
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
            ...Arr::except(parent::rules(), ['is_active_voter', 'is_leader']),
            'has_consent' => ['accepted'],
            'household' => ['required', Rule::in(['new', 'join'])],
            'relative_of' => [
                'exclude_unless:household,join',
                'bail',
                'required',
                'uuid',
                Rule::exists('people', 'uuid')->where(fn ($query) => $query->where('is_placeholder', false)->whereNull('deleted_at')),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! Person::query()->withinAreaOf($this->user())->where('uuid', $value)->exists()) {
                        $fail('Choose a household member in your area.');
                    }
                },
            ],
            'relation' => ['exclude_unless:household,join', 'required', Rule::enum(Relation::class)],
            'also_child_of_spouse' => ['exclude_unless:household,join', 'required', 'boolean'],
            'different_person' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'sex.required' => 'Choose male or female.',
            'has_consent.accepted' => 'Consent is needed before saving.',
            'relative_of.required' => 'Choose a household member.',
            'relation.required' => 'Choose the relationship.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['birthdate', 'recorded_age']) || $this->input('affiliation') !== null) {
                    return;
                }

                $age = $this->filled('birthdate')
                    ? (int) Carbon::parse($this->string('birthdate')->toString())->age
                    : $this->integer('recorded_age');

                if ($age >= Person::VOTING_AGE) {
                    $validator->errors()->add('affiliation', 'Choose an affiliation.');
                }
            },
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['first_name', 'middle_name', 'last_name']) || $this->boolean('different_person')) {
                    return;
                }

                $matches = app(VoterRegistrar::class)->possibleDuplicates(
                    $this->user(),
                    $this->string('first_name')->toString(),
                    $this->input('middle_name'),
                    $this->string('last_name')->toString(),
                );

                if ($matches->isNotEmpty()) {
                    $validator->errors()->add('different_person', 'This name is already on the list. Check the record, or confirm that this is a different person.');
                }
            },
        ];
    }
}
