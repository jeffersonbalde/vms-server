<?php

namespace App\Http\Requests;

use App\Services\UserDirectory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserListRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'level' => ['nullable', Rule::in(UserDirectory::LEVELS)],
            'q' => ['nullable', 'string', 'max:100'],
            'municipality' => ['nullable', 'integer'],
            'barangay' => ['nullable', 'integer'],
            'gaps' => ['nullable', 'boolean'],
            'user' => ['nullable', 'integer'],
            'per_page' => ['nullable', Rule::in(['12', '25', '50', '100', 'all', 12, 25, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Every filter with its default filled in. The municipality and barangay
     * only count on the tabs that have them.
     *
     * @return array{level: string, q: string, municipality: int|null, barangay: int|null, gaps: bool, user: int|null, per_page: string, page: int}
     */
    public function filters(): array
    {
        $input = $this->validated();
        $number = fn (string $key): ?int => isset($input[$key]) ? (int) $input[$key] : null;
        $level = (string) ($input['level'] ?? 'top');
        $municipality = in_array($level, ['barangay', 'purok'], true) ? $number('municipality') : null;

        return [
            'level' => $level,
            'q' => trim((string) ($input['q'] ?? '')),
            'municipality' => $municipality,
            'barangay' => $level === 'purok' && $municipality !== null ? $number('barangay') : null,
            'gaps' => (bool) ($input['gaps'] ?? false),
            'user' => $level === 'log' ? $number('user') : null,
            'per_page' => (string) ($input['per_page'] ?? '25'),
            'page' => $number('page') ?? 1,
        ];
    }
}
