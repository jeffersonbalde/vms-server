<?php

namespace App\Services;

use App\Enums\Concern;
use App\Enums\Education;
use App\Enums\IncomeLevel;
use App\Enums\Sector;
use App\Enums\UserRole;
use App\Enums\VisitResult;
use App\Models\ActivityLog;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Inertia\Inertia;

/**
 * Everything shown on one person's record page. Moments are sent as ISO 8601
 * so the browser can show them in the reader's own time.
 */
class VoterRecord
{
    /** The most history entries one record page shows. */
    public const HISTORY_LIMIT = 20;

    public function __construct(private HouseholdLinker $households, private GovernmentPrograms $programs, private VisitLog $visits) {}

    /**
     * What every record page needs, whichever list it was opened from.
     *
     * @return array<string, mixed>
     */
    public function page(Person $person, User $viewer): array
    {
        return [
            'record' => $this->details($person),
            'household' => $this->household($person, $viewer),
            'history' => $this->history($person),
            'trail' => $this->trail($person),
            'visitChoices' => $this->visitChoices(),
            'editChoices' => Inertia::optional(fn (): array => $this->editChoices($viewer)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function details(Person $person): array
    {
        $person->loadMissing('barangay.municipality');

        return [
            ...$this->summary($person),
            'code' => sprintf('VMS-%06d', $person->id),
            'lastName' => $person->last_name,
            'contact' => $person->contact_number,
            'birthdate' => $person->birthdate?->toDateString(),
            'barangay' => $person->barangay->name,
            'municipality' => $person->barangay->municipality->name,
            'district' => $person->barangay->municipality->district,
            'purok' => $person->purok,
            'isActiveVoter' => $person->is_active_voter,
            'usesSocialMedia' => $person->uses_social_media,
            'income' => $person->income_level?->label(),
            'education' => $person->education?->label(),
            'program' => $this->programs->label($person->government_program),
            'sectors' => array_map(fn (Sector $sector): array => ['value' => $sector->value, 'label' => $sector->label()], $person->sectorList()),
            'consentedAt' => $person->consented_at?->toIso8601String(),
            'visitedAt' => $person->visited_at?->toIso8601String(),
            'form' => $this->form($person),
        ];
    }

    /**
     * The lists offered while a record is being filled in, limited to the
     * places the account may record people in.
     *
     * @return array<string, mixed>
     */
    public function editChoices(User $viewer): array
    {
        $options = fn (array $cases): array => array_map(
            fn (IncomeLevel|Education $case): array => ['value' => $case->value, 'label' => $case->label()],
            $cases,
        );

        return [
            'municipalities' => Municipality::query()->withBarangaysFor($viewer)->get(['id', 'name', 'district'])->toArray(),
            'incomeLevels' => $options(IncomeLevel::cases()),
            'educationLevels' => $options(Education::cases()),
            'programs' => $this->programs->options(),
            'sectors' => Sector::options(),
            'purok' => $viewer->role === UserRole::PurokPresident ? $viewer->purok : null,
        ];
    }

    /**
     * The stored values, named as the edit form sends them back.
     *
     * @return array<string, mixed>
     */
    private function form(Person $person): array
    {
        return [
            'first_name' => $person->first_name,
            'middle_name' => $person->middle_name,
            'last_name' => $person->last_name,
            'sex' => $person->sex?->value,
            'birthdate' => $person->birthdate?->toDateString(),
            'recorded_age' => $person->recorded_age,
            'contact_number' => $person->contact_number,
            'municipality_id' => $person->barangay->municipality_id,
            'barangay_id' => $person->barangay_id,
            'purok' => $person->purok,
            'income_level' => $person->income_level?->value,
            'education' => $person->education?->value,
            'government_program' => $person->government_program,
            'sectors' => $person->sectors ?? [],
            'affiliation' => $person->affiliation?->value,
            'is_active_voter' => $person->is_active_voter,
            'uses_social_media' => $person->uses_social_media,
            'is_leader' => $person->is_leader,
            'has_consent' => $person->consented_at !== null,
            'is_deceased' => $person->is_deceased,
        ];
    }

    /**
     * The person and everyone connected to them by family. Of a relative who
     * lives outside the viewer's area only the family connection is shown.
     *
     * @return list<array<string, mixed>>
     */
    public function household(Person $person, User $viewer): array
    {
        return $this->householdsOf([$person->id], $viewer)[$person->id];
    }

    /**
     * The households of many people at once, for the copy the app keeps.
     *
     * @param  list<int>  $personIds
     * @return array<int, list<array<string, mixed>>> keyed by person id
     */
    public function householdsOf(array $personIds, User $viewer): array
    {
        $members = $this->households->connectedTo($personIds)->unique('id')->sortBy('id')->values();
        $inside = Person::query()->withinAreaOf($viewer)->whereKey($members->modelKeys())->pluck('id')->flip();
        $hidden = ['isVoter' => false, 'status' => 'Outside your area', 'affiliation' => null, 'isLeader' => false, 'visited' => false];

        // Join every pair connected by family under one root.
        $parent = $members->pluck('id', 'id')->all();
        $root = function (int $id) use (&$parent): int {
            while ($parent[$id] !== $id) {
                $id = $parent[$id] = $parent[$parent[$id]];
            }

            return $id;
        };

        foreach ($members as $member) {
            foreach ([$member->father_id, $member->mother_id, $member->spouse_id] as $relative) {
                if ($relative !== null && isset($parent[$relative])) {
                    $parent[$root($member->id)] = $root($relative);
                }
            }
        }

        $groups = [];

        foreach ($members as $member) {
            $outside = ! $member->is_placeholder && ! $inside->has($member->id);
            $groups[$root($member->id)][] = [
                ...$this->summary($member),
                ...($outside ? $hidden : []),
                'outside' => $outside,
                'id' => $member->id,
                'fatherId' => $member->father_id,
                'motherId' => $member->mother_id,
                'spouseId' => $member->spouse_id,
                'isPlaceholder' => $member->is_placeholder,
            ];
        }

        return collect($personIds)->mapWithKeys(fn (int $id): array => [$id => $groups[$root($id)]])->all();
    }

    /**
     * The visits, needs and affiliation changes shown under a record.
     *
     * @return array<string, mixed>
     */
    public function trail(Person $person): array
    {
        return $this->visits->trails(new EloquentCollection([$person]))[$person->id];
    }

    /**
     * What a visit can be recorded as, and the needs that can be noted.
     *
     * @return array{results: list<array{value: string, label: string}>, concerns: list<array{value: string, label: string}>}
     */
    public function visitChoices(): array
    {
        return ['results' => VisitResult::options(), 'concerns' => Concern::options()];
    }

    /**
     * @return list<array{id: int, at: string|null, description: string, by: string|null}>
     */
    public function history(Person $person): array
    {
        return ActivityLog::query()
            ->with('user:id,name')
            ->where('person_id', $person->id)
            ->latest('id')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->map(fn (ActivityLog $entry): array => [
                'id' => $entry->id,
                'at' => $entry->created_at?->toIso8601String(),
                'description' => $entry->description,
                'by' => $entry->user?->name,
            ])
            ->all();
    }

    /**
     * What is shown about anyone, whether the record's owner or a relative.
     *
     * @return array<string, mixed>
     */
    private function summary(Person $person): array
    {
        $isVoter = $person->isVoter();

        return [
            'uuid' => $person->uuid,
            'name' => $person->is_placeholder ? 'Unrecorded parent' : $person->full_name,
            'firstName' => $person->first_name,
            'sex' => $person->sex?->value,
            'age' => $person->age,
            'isVoter' => $isVoter,
            'status' => match (true) {
                $isVoter => null,
                $person->is_placeholder => 'Not recorded',
                $person->is_deceased => 'Deceased',
                default => 'Under 18',
            },
            'affiliation' => $isVoter ? $person->affiliation?->value : null,
            'isLeader' => $person->is_leader,
            'visited' => $isVoter && $person->visited_at !== null,
        ];
    }
}
