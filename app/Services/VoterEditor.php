<?php

namespace App\Services;

use App\Enums\Affiliation;
use App\Enums\Relation;
use App\Enums\Sector;
use App\Exceptions\InvalidHouseholdLink;
use App\Models\ActivityLog;
use App\Models\Person;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Changes made from a person's record page. Each one is written to the history.
 */
class VoterEditor
{
    private const FIELD_NAMES = [
        'first_name' => 'Name',
        'middle_name' => 'Name',
        'last_name' => 'Name',
        'sex' => 'Sex',
        'birthdate' => 'Birthdate',
        'recorded_age' => 'Age',
        'contact_number' => 'Contact',
        'barangay_id' => 'Barangay',
        'purok' => 'Purok',
        'income_level' => 'Income level',
        'education' => 'Education',
        'government_program' => "Gov't program",
        'sectors' => 'Sectors',
        'is_active_voter' => 'Voting status',
        'uses_social_media' => 'Social media',
        'affiliation' => 'Affiliation',
        'is_leader' => 'Community leader',
        'consented_at' => 'Data consent',
    ];

    public function __construct(private HouseholdLinker $households, private AffiliationLevels $levels, private GovernmentPrograms $programs) {}

    /**
     * @param  array<string, mixed>  $input  Validated by UpdateVoterRequest.
     */
    public function update(Person $person, array $input, User $by): void
    {
        $previous = $person->affiliation;
        $previousProgram = $person->government_program;

        $person->fill([
            ...collect($input)->except(['has_consent', 'different_person'])->all(),
            'recorded_age' => $input['birthdate'] ? null : $input['recorded_age'],
            ...(array_key_exists('sectors', $input) ? ['sectors' => Sector::normalize($input['sectors'])] : []),
            'consented_at' => $input['has_consent'] ? ($person->consented_at ?? now()) : null,
        ]);

        if ($person->isVoter()) {
            $person->affiliation ??= Affiliation::Neutral;
        } else {
            $person->affiliation = null;
            $person->is_leader = false;
        }

        $changed = array_keys($person->getDirty());

        if ($changed === []) {
            return;
        }

        $names = collect($changed)
            ->map(fn (string $column): string => match ($column) {
                'affiliation' => $this->affiliationChange($previous, $person->affiliation),
                'government_program' => $this->programChange($previousProgram, $person->government_program),
                default => self::FIELD_NAMES[$column],
            })
            ->unique()
            ->implode(', ');

        DB::transaction(function () use ($person, $by, $names): void {
            $person->forceFill(['updated_by' => $by->id])->save();
            $this->log($person, $by, "Updated: {$names}");
        });
    }

    /** Records or removes a visit. Nothing happens when it already says so. */
    public function markVisited(Person $person, bool $visited, User $by, ?CarbonInterface $at = null): void
    {
        if ($visited === ($person->visited_at !== null)) {
            return;
        }

        DB::transaction(function () use ($person, $visited, $by, $at): void {
            $person->forceFill(['visited_at' => $visited ? ($at ?? now()) : null, 'updated_by' => $by->id])->save();
            $this->log($person, $by, $visited ? 'Marked as visited' : 'Removed the visit');
        });
    }

    /**
     * @throws InvalidHouseholdLink
     */
    public function link(Person $person, Person $relative, Relation $relation, bool $alsoChildOfSpouse, User $by): void
    {
        DB::transaction(function () use ($person, $relative, $relation, $alsoChildOfSpouse, $by): void {
            $this->households->link($person, $relative, $relation, $alsoChildOfSpouse);
            $this->log($person, $by, "Added {$relative->full_name} as {$relation->value}");
            $this->log($relative, $by, "Added as {$relation->value} of {$person->full_name}");
        });
    }

    /**
     * @throws InvalidHouseholdLink
     */
    public function unlink(Person $person, Person $relative, User $by): void
    {
        DB::transaction(function () use ($person, $relative, $by): void {
            $this->households->unlink($person, $relative);
            $this->log($person, $by, "Removed the household link with {$relative->full_name}");
            $this->log($relative, $by, "Removed the household link with {$person->full_name}");
        });
    }

    private function affiliationChange(?Affiliation $from, ?Affiliation $to): string
    {
        $labels = array_column($this->levels->all(), 'label', 'value');
        $name = fn (?Affiliation $level): string => $level === null ? 'none' : $labels[$level->value];

        return "Affiliation ({$name($from)} to {$name($to)})";
    }

    private function programChange(?int $from, ?int $to): string
    {
        $name = fn (?int $id): string => $this->programs->label($id) ?? 'not recorded';

        return self::FIELD_NAMES['government_program']." ({$name($from)} to {$name($to)})";
    }

    private function log(Person $person, User $by, string $description): void
    {
        ActivityLog::query()->create([
            'user_id' => $by->id,
            'person_id' => $person->id,
            'description' => $description,
        ]);
    }
}
