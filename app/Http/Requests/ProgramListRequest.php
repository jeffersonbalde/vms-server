<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The Master List filters, plus which program is chosen.
 */
class ProgramListRequest extends MasterListRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'program' => ['nullable', 'regex:/^(any|[1-9]\d{0,2})$/'],
        ];
    }

    /**
     * Everyone in any program until one is chosen.
     *
     * @return array{q: string, municipality: int|null, barangay: int|null, purok: string|null, visit: string|null, level: int|null, sort: string, direction: string, per_page: string, page: int, program: string}
     */
    public function filters(): array
    {
        return [...parent::filters(), 'program' => (string) ($this->validated('program') ?? 'any')];
    }
}
