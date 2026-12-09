<?php

namespace App\Http\Requests;

use App\Services\HouseholdList;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HouseholdListRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'municipality' => ['nullable', 'integer'],
            'barangay' => ['nullable', 'integer'],
            'purok' => ['nullable', 'string', 'max:30'],
            'visit' => ['nullable', Rule::in(['0', '1', 0, 1])],
            'sort' => ['nullable', Rule::in(HouseholdList::sorts())],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', Rule::in(['12', '25', '50', '100', 'all', 12, 25, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
            'at' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Every filter with its default filled in.
     *
     * @return array{q: string, municipality: int|null, barangay: int|null, purok: string|null, visit: string|null, sort: string, direction: string, per_page: string, page: int}
     */
    public function filters(): array
    {
        $input = $this->validated();
        $number = fn (string $key): ?int => isset($input[$key]) ? (int) $input[$key] : null;

        return [
            'q' => trim((string) ($input['q'] ?? '')),
            'municipality' => $number('municipality'),
            'barangay' => $number('barangay'),
            'purok' => isset($input['purok']) ? (string) $input['purok'] : null,
            'visit' => isset($input['visit']) ? (string) $input['visit'] : null,
            'sort' => $input['sort'] ?? 'name',
            'direction' => $input['direction'] ?? 'asc',
            'per_page' => (string) ($input['per_page'] ?? '25'),
            'page' => $number('page') ?? 1,
        ];
    }
}
