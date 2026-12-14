<?php

namespace App\Http\Resources;

use App\Enums\Sector;
use App\Models\Person;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One line of the purok list in the app.
 *
 * @mixin Person
 */
class ResidentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isVoter = $this->isVoter();

        return [
            'uuid' => $this->uuid,
            'name' => $this->list_name,
            'sex' => $this->sex?->value,
            'age' => $this->age,
            'isVoter' => $isVoter,
            'status' => $isVoter ? null : ($this->is_deceased ? 'Deceased' : 'Under 18'),
            'affiliation' => $isVoter ? $this->affiliation?->value : null,
            'isLeader' => $this->is_leader,
            'visited' => $isVoter && $this->visited_at !== null,
            'sectors' => array_map(fn (Sector $sector): string => $sector->value, $this->sectorList()),
            'followUpOn' => $isVoter ? $this->follow_up_on?->toDateString() : null,
        ];
    }
}
