<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * How the voters of a program's barangay are searched and paged.
 */
class CampaignProgramPeopleRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'joined' => ['nullable', Rule::in(['1', 1, true])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Every filter with its default filled in.
     *
     * @return array{q: string, joined: bool, page: int}
     */
    public function filters(): array
    {
        $input = $this->validated();

        return [
            'q' => trim((string) ($input['q'] ?? '')),
            'joined' => isset($input['joined']),
            'page' => (int) ($input['page'] ?? 1),
        ];
    }
}
