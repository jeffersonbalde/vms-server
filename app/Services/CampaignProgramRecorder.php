<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CampaignProgram;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records campaign programs and who joined them, and notes each change in the history.
 */
class CampaignProgramRecorder
{
    /** How much of a program's name the history repeats. */
    private const NAME_IN_HISTORY = 100;

    /**
     * @param  array<string, mixed>  $input  Validated by SaveCampaignProgramRequest.
     */
    public function save(CampaignProgram $program, array $input, User $by): void
    {
        $isNew = ! $program->exists;

        $program->fill([
            'name' => $input['name'],
            'held_on' => $input['held_on'],
            'barangay_id' => (int) $input['barangay_id'],
            'purok' => $input['purok'] ?? null,
        ]);

        if ($isNew) {
            $program->forceFill(['created_by' => $by->id]);
        }

        if (! $program->isDirty()) {
            return;
        }

        DB::transaction(function () use ($program, $isNew, $by): void {
            $program->save();

            $this->note($by, ($isNew ? 'Added' : 'Changed').' the campaign program: '.$this->named($program));
        });
    }

    public function delete(CampaignProgram $program, User $by): void
    {
        DB::transaction(function () use ($program, $by): void {
            $program->delete();

            $this->note($by, 'Deleted the campaign program: '.$this->named($program));
        });
    }

    public function join(CampaignProgram $program, Person $person, User $by): void
    {
        $changes = $program->people()->syncWithoutDetaching([$person->id]);

        if ($changes['attached'] !== []) {
            $this->note($by, 'Marked as joined in the campaign program: '.$this->named($program), $person);
        }
    }

    public function leave(CampaignProgram $program, Person $person, User $by): void
    {
        if ($program->people()->detach($person->id) > 0) {
            $this->note($by, 'Removed from the campaign program: '.$this->named($program), $person);
        }
    }

    private function named(CampaignProgram $program): string
    {
        return Str::limit($program->name, self::NAME_IN_HISTORY);
    }

    private function note(User $by, string $description, ?Person $person = null): void
    {
        ActivityLog::query()->create([
            'user_id' => $by->id,
            'person_id' => $person?->id,
            'description' => $description,
        ]);
    }
}
