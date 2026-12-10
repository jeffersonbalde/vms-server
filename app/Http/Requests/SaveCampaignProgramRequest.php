<?php

namespace App\Http\Requests;

use App\Models\Barangay;
use App\Models\Person;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * A campaign program being added or corrected.
 */
class SaveCampaignProgramRequest extends FormRequest
{
    /** The longest name a program may have. */
    public const NAME_LIMIT = 150;

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::squish($this->input('name'))]);
        }

        if ($this->has('purok')) {
            $this->merge(['purok' => Person::purokName($this->input('purok'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $inArea = function (string $attribute, mixed $value, Closure $fail): void {
            if (! Barangay::query()->withinAreaOf($this->user())->whereKey($value)->exists()) {
                $fail('Choose a barangay in your area.');
            }
        };

        return [
            // A name starts with a letter or a number, so a pasted list can never turn it into a formula.
            'name' => ['required', 'string', 'max:'.self::NAME_LIMIT, 'regex:/^[\pL\pN]/u'],
            // Programs may be planned ahead, but not by years.
            'held_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.now()->addYears(2)->toDateString()],
            'barangay_id' => ['bail', 'required', 'integer', $inArea],
            // Left empty when the program is for the whole barangay.
            'purok' => ['nullable', ...Person::PUROK_RULES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Write the name of the program.',
            'name.max' => 'Use '.self::NAME_LIMIT.' characters or fewer.',
            'name.regex' => 'Start the name with a letter or a number.',
            'held_on.required' => 'Enter the date.',
            'held_on.date_format' => 'Enter a valid date.',
            'held_on.after_or_equal' => 'Enter a date from the year 2000 onward.',
            'held_on.before_or_equal' => 'That date is too far ahead.',
            'barangay_id.required' => 'Choose a barangay.',
            'purok.max' => 'Use 30 characters or fewer.',
            'purok.regex' => Person::PUROK_HINT,
        ];
    }
}
