<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records campaign activities and notes each change in the history.
 */
class ActivityRecorder
{
    /** How much of an activity's description the history repeats. */
    private const DESCRIPTION_IN_HISTORY = 100;

    /**
     * @param  array<string, mixed>  $input  Validated by SaveActivityRequest.
     */
    public function save(Activity $activity, array $input, User $by): void
    {
        $isNew = ! $activity->exists;

        $activity->fill([
            'is_opponent' => $input['type'] === 'opponent',
            'held_on' => $input['held_on'],
            'description' => $input['description'],
            'barangay_id' => (int) $input['barangay_id'],
            'person_in_charge' => $input['person_in_charge'] ?? null,
            'attendees' => isset($input['attendees']) ? (int) $input['attendees'] : null,
        ]);

        if ($isNew) {
            $activity->forceFill(['created_by' => $by->id]);
        }

        if (! $activity->isDirty()) {
            return;
        }

        DB::transaction(function () use ($activity, $isNew, $by): void {
            $activity->save();

            ActivityLog::query()->create([
                'user_id' => $by->id,
                'description' => ($isNew ? 'Added' : 'Changed').' the activity: '.Str::limit($activity->description, self::DESCRIPTION_IN_HISTORY),
            ]);
        });
    }
}
