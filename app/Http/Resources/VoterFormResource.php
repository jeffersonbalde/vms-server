<?php

namespace App\Http\Resources;

use App\Models\Person;
use App\Services\VoterRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * The stored values of a record, for the app's edit screen to start from.
 *
 * @mixin Person
 */
class VoterFormResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->full_name,
            // The app cannot move anyone, so the address is not offered.
            'form' => Arr::except(app(VoterRecord::class)->details($this->resource)['form'], ['municipality_id', 'barangay_id', 'purok']),
        ];
    }
}
