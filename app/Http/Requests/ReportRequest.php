<?php

namespace App\Http\Requests;

use App\Enums\Report;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'report' => ['nullable', Rule::in(array_column(Report::availableTo($this->user()), 'value'))],
            'municipality' => ['nullable', 'integer'],
            'barangay' => ['nullable', 'integer'],
        ];
    }

    /**
     * The chosen report, and the area it is narrowed to when it can be.
     *
     * @return array{report: Report, municipality: int|null, barangay: int|null}
     */
    public function filters(): array
    {
        $report = Report::from($this->validated('report') ?? Report::VoterList->value);
        $number = fn (string $key): ?int => $report->usesArea() && $this->filled($key) ? $this->integer($key) : null;

        return [
            'report' => $report,
            'municipality' => $number('municipality'),
            'barangay' => $number('barangay'),
        ];
    }
}
