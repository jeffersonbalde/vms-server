<?php

namespace App\Http\Resources;

use App\Models\Person;
use App\Services\AffiliationLevels;
use App\Services\VoterRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * One person's record in the app, with their household.
 *
 * @mixin Person
 */
class VoterResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $record = app(VoterRecord::class);

        return [
            // The edit form's values stay on the server until the app can edit.
            'record' => ['id' => $this->id, ...Arr::except($record->details($this->resource), ['form'])],
            'household' => $record->household($this->resource, $request->user()),
            'trail' => $record->trail($this->resource),
            'levels' => app(AffiliationLevels::class)->all(),
        ];
    }
}
