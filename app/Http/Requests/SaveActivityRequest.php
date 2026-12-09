<?php

namespace App\Http\Requests;

use App\Models\Barangay;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A campaign activity being recorded or corrected.
 */
class SaveActivityRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['description', 'person_in_charge'] as $field) {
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
        $inArea = function (string $attribute, mixed $value, Closure $fail): void {
            if (! Barangay::query()->withinAreaOf($this->user())->whereKey($value)->exists()) {
                $fail('Choose a barangay in your area.');
            }
        };

        return [
            'type' => ['required', Rule::in(['ours', 'opponent'])],
            // Activities may be planned ahead, but not by years.
            'held_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.now()->addYears(2)->toDateString()],
            'description' => ['required', 'string', 'max:255'],
            'barangay_id' => ['bail', 'required', 'integer', $inArea],
            'person_in_charge' => ['nullable', 'string', 'max:100'],
            'attendees' => ['nullable', 'integer', 'between:0,1000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Choose whose activity it is.',
            'held_on.required' => 'Enter the date.',
            'held_on.date_format' => 'Enter a valid date.',
            'held_on.after_or_equal' => 'Enter a date from the year 2000 onward.',
            'held_on.before_or_equal' => 'That date is too far ahead.',
            'description.required' => 'Describe the activity.',
            'barangay_id.required' => 'Choose a barangay.',
            'attendees.integer' => 'Enter the number of attendees in digits.',
            'attendees.between' => 'Enter a number from 0 to 1,000,000.',
        ];
    }
}
