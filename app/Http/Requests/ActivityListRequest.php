<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ActivityListRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::in(['ours', 'opponent'])],
            'municipality' => ['nullable', 'integer'],
            'per_page' => ['nullable', Rule::in(['12', '25', '50', '100', 'all', 12, 25, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Every filter with its default filled in.
     *
     * @return array{type: string|null, municipality: int|null, per_page: string, page: int}
     */
    public function filters(): array
    {
        $input = $this->validated();

        return [
            'type' => $input['type'] ?? null,
            'municipality' => isset($input['municipality']) ? (int) $input['municipality'] : null,
            'per_page' => (string) ($input['per_page'] ?? '25'),
            'page' => (int) ($input['page'] ?? 1),
        ];
    }
}
