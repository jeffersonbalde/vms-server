<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CampaignProgramListRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'municipality' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array{municipality: int|null}
     */
    public function filters(): array
    {
        $input = $this->validated();

        return [
            'municipality' => isset($input['municipality']) ? (int) $input['municipality'] : null,
        ];
    }
}
