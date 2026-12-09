<?php

namespace App\Http\Requests;

use App\Services\GovernmentPrograms;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * The name of a government program being added or renamed.
 */
class SaveProgramRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::squish($this->input('name'))]);
        }
    }

    /**
     * A name starts with a letter or a number, so it can never turn into a
     * formula when a list is pasted into a spreadsheet.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.GovernmentPrograms::NAME_LIMIT, 'regex:/^[\pL\pN]/u'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Give the program a name.',
            'name.max' => 'A name can have up to :max characters.',
            'name.regex' => 'A name has to start with a letter or a number.',
        ];
    }

    /**
     * Every program needs a name of its own, and there is a limit to how many
     * can be kept.
     *
     * @return list<callable(Validator): void>
     */
    public function after(GovernmentPrograms $programs): array
    {
        return [function (Validator $validator) use ($programs): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $renaming = $this->route('program');

            if ($renaming === null && count($programs->all()) >= GovernmentPrograms::MAX_PROGRAMS) {
                $validator->errors()->add('name', 'There can be up to '.GovernmentPrograms::MAX_PROGRAMS.' programs.');
            }

            $taken = array_map(mb_strtolower(...), ['None', 'No program', 'All programs', ...array_diff_key($programs->names(), [(int) $renaming => true])]);

            if (in_array(mb_strtolower($this->string('name')->toString()), $taken, true)) {
                $validator->errors()->add('name', 'That name is already used.');
            }
        }];
    }
}
