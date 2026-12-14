<?php

namespace App\Http\Requests;

use App\Enums\Concern;
use App\Enums\VisitResult;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A visit written down by whoever made it. Who may do so is decided by the route.
 */
class RecordVisitRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'uuid' => ['nullable', 'uuid'],
            'result' => ['required', Rule::enum(VisitResult::class)],
            'visited_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d', 'before:+2 years'],
            'concerns' => ['nullable', 'array', 'max:'.count(Concern::cases())],
            'concerns.*' => ['required', Rule::enum(Concern::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['follow_up_on' => 'come-back date', 'visited_at' => 'visit time'];
    }
}
