<?php

namespace App\Services;

use App\Enums\Affiliation;
use App\Enums\Concern;
use App\Enums\VisitResult;
use App\Models\ActivityLog;
use App\Models\AffiliationChange;
use App\Models\Person;
use App\Models\PersonConcern;
use App\Models\PersonVisit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every visit to a person, the needs noted on them, and the times their
 * affiliation changed: written down here and read back for a record.
 *
 * @phpstan-type Input array{uuid?: string|null, result: string, visited_at?: string|null, notes?: string|null, follow_up_on?: string|null, concerns?: list<string>}
 */
class VisitLog
{
    /** How many visits, concerns and changes a record shows. */
    private const SHOWN = 20;

    public function __construct(private AffiliationLevels $levels) {}

    /**
     * Saves a visit. A visit sent again with the same uuid is saved once.
     *
     * @param  Input  $input  Validated by RecordVisitRequest.
     */
    public function record(Person $person, User $by, array $input): PersonVisit
    {
        $existing = isset($input['uuid']) ? PersonVisit::query()->where('uuid', $input['uuid'])->first() : null;

        if ($existing) {
            return $existing;
        }

        $result = VisitResult::from($input['result']);
        $at = isset($input['visited_at']) ? CarbonImmutable::parse($input['visited_at'])->min(now()) : now();

        return DB::transaction(function () use ($person, $by, $input, $result, $at): PersonVisit {
            $visit = $person->visits()->create([
                'uuid' => $input['uuid'] ?? null,
                'user_id' => $by->id,
                'result' => $result,
                'visited_at' => $at,
                'notes' => $input['notes'] ?? null,
                'follow_up_on' => $input['follow_up_on'] ?? null,
            ]);

            foreach (array_unique($input['concerns'] ?? []) as $value) {
                $concern = Concern::from($value);

                $person->concerns()->firstOrCreate(
                    ['concern' => $concern, 'resolved_at' => null],
                    ['visit_id' => $visit->id, 'noted_by' => $by->id, 'noted_at' => $at],
                );
            }

            $latest = $person->visits()->where('id', '!=', $visit->id)->max('visited_at');
            $isLatest = $latest === null || $at->gte(CarbonImmutable::parse($latest));

            $person->forceFill(['updated_by' => $by->id]);

            if ($result->countsAsVisited() && ($person->visited_at === null || $at->gt($person->visited_at))) {
                $person->visited_at = $at;
            }

            if ($isLatest) {
                $person->follow_up_on = $input['follow_up_on'] ?? null;
            }

            $person->save();

            ActivityLog::query()->create([
                'user_id' => $by->id,
                'person_id' => $person->id,
                'description' => "Visit: {$result->label()}".(($input['concerns'] ?? []) === [] ? '' : ' ('.count(array_unique($input['concerns'])).' concern noted)'),
            ]);

            return $visit;
        });
    }

    /**
     * Marks a person's open concerns of one kind resolved. Nothing happens when none are open.
     */
    public function resolve(Person $person, Concern $concern, User $by): void
    {
        $person->concerns()
            ->where('concern', $concern)
            ->whereNull('resolved_at')
            ->update(['resolved_at' => now(), 'resolved_by' => $by->id]);
    }

    /**
     * What a record shows under its details, for each of the people given.
     *
     * @param  EloquentCollection<int, Person>  $people
     * @return array<int, array{followUpOn: string|null, visits: list<array<string, mixed>>, concerns: list<array<string, mixed>>, affiliation: list<array<string, mixed>>}>
     */
    public function trails(EloquentCollection $people): array
    {
        $ids = $people->modelKeys();

        $visits = PersonVisit::query()
            ->with('user:id,name')
            ->whereIn('person_id', $ids)
            ->orderByDesc('visited_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('person_id');

        $concerns = PersonConcern::query()
            ->whereIn('person_id', $ids)
            ->orderByRaw('resolved_at is not null')
            ->orderByDesc('noted_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('person_id');

        $changes = AffiliationChange::query()
            ->with('user:id,name')
            ->whereIn('person_id', $ids)
            ->orderByDesc('changed_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('person_id');

        return $people->mapWithKeys(fn (Person $person): array => [
            $person->id => [
                'followUpOn' => $person->follow_up_on?->toDateString(),
                'visits' => $this->visitRows($visits[$person->id] ?? collect()),
                'concerns' => ($concerns[$person->id] ?? collect())->take(self::SHOWN)->map(fn (PersonConcern $concern): array => [
                    'concern' => $concern->concern->value,
                    'label' => $concern->concern->label(),
                    'notedAt' => $concern->noted_at->toIso8601String(),
                    'resolvedAt' => $concern->resolved_at?->toIso8601String(),
                ])->values()->all(),
                'affiliation' => ($changes[$person->id] ?? collect())->take(self::SHOWN)->map(fn (AffiliationChange $change): array => [
                    'at' => $change->changed_at->toIso8601String(),
                    'by' => $change->user?->name,
                    'from' => $change->from_affiliation?->value,
                    'to' => $change->to_affiliation?->value,
                    'switched' => $this->switched($change->from_affiliation?->value, $change->to_affiliation?->value),
                ])->values()->all(),
            ],
        ])->all();
    }

    /**
     * A change from one group to another, not just from firm to leaning in the same one.
     */
    public function switched(?int $from, ?int $to): bool
    {
        if ($from === null || $to === null) {
            return false;
        }

        return $this->levels->groupIndexOf(Affiliation::from($from)) !== $this->levels->groupIndexOf(Affiliation::from($to));
    }

    /**
     * @param  Collection<int, PersonVisit>  $visits
     * @return list<array<string, mixed>>
     */
    private function visitRows(Collection $visits): array
    {
        return $visits->take(self::SHOWN)->map(fn (PersonVisit $visit): array => [
            'uuid' => $visit->uuid,
            'at' => $visit->visited_at->toIso8601String(),
            'result' => $visit->result->value,
            'resultLabel' => $visit->result->label(),
            'notes' => $visit->notes,
            'followUpOn' => $visit->follow_up_on?->toDateString(),
            'by' => $visit->user?->name,
        ])->values()->all();
    }
}
