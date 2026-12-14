<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\DuplicateDismissal;
use App\Models\Household;
use App\Models\Person;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds people who may be on the list twice, and records what was decided.
 *
 * Two records are a possible match when the first and last name are the same
 * and nothing tells them apart: the same birthdate, or, when a birthdate is
 * missing, the same barangay with a close age.
 *
 * @phpstan-type Member array{uuid: string, name: string, age: int|null, birthdate: string|null, sex: string|null, contact: string|null, barangay: string, municipality: string, purok: string|null, affiliation: int|null, visited: bool, linked: bool}
 * @phpstan-type Cluster array{strength: string, people: list<Member>}
 */
class DuplicateFinder
{
    /** The most records read for one search, so a very common name cannot slow it down. */
    public const CANDIDATE_LIMIT = 5000;

    public const PER_PAGE = 20;

    /** The two ways two records can match, the surer one first. */
    public const STRENGTHS = ['birthdate', 'barangay'];

    public function __construct(#[CurrentUser] private User $viewer) {}

    /**
     * The clusters of possible duplicates on one page.
     *
     * @return array{clusters: list<Cluster>, current: int, total: int, lastPage: int, truncated: bool}
     */
    public function page(?int $municipality, int $page): array
    {
        [$people, $truncated] = $this->candidates($municipality);
        $clusters = $this->clusters($people);
        $lastPage = max(1, (int) ceil(count($clusters) / self::PER_PAGE));
        $page = min(max($page, 1), $lastPage);
        $shown = array_slice($clusters, ($page - 1) * self::PER_PAGE, self::PER_PAGE);
        $linked = $this->linkedAmong(collect($shown)->pluck('people')->flatten(1));

        return [
            'clusters' => array_map(fn (array $cluster): array => [
                'strength' => $cluster['strength'],
                'people' => array_map(fn (Person $person): array => $this->member($person, $linked->has($person->id)), $cluster['people']),
            ], $shown),
            'current' => $page,
            'total' => count($clusters),
            'lastPage' => $lastPage,
            'truncated' => $truncated,
        ];
    }

    /**
     * How many clusters there are, for the whole area of the viewer.
     */
    public function count(?int $municipality = null): int
    {
        return count($this->clusters($this->candidates($municipality)[0]));
    }

    /**
     * Records the viewer has decided are different people.
     *
     * @param  list<string>  $uuids
     */
    public function dismiss(array $uuids, User $by): void
    {
        $people = Person::query()->withinAreaOf($by)->whereIn('uuid', $uuids)->orderBy('id')->get();

        if ($people->count() < 2) {
            return;
        }

        DB::transaction(function () use ($people, $by): void {
            foreach ($people->values() as $index => $person) {
                foreach ($people->slice($index + 1) as $other) {
                    DuplicateDismissal::query()->firstOrCreate(
                        ['person_id' => $person->id, 'other_person_id' => $other->id],
                        ['user_id' => $by->id],
                    );
                }

                ActivityLog::query()->create([
                    'user_id' => $by->id,
                    'person_id' => $person->id,
                    'description' => 'Checked: a different person from the other record with the same name',
                ]);
            }
        });
    }

    /**
     * Whether the record has family connections, which a removal would leave dangling.
     */
    public function isLinked(Person $person): bool
    {
        return $person->father_id !== null
            || $person->mother_id !== null
            || $person->spouse_id !== null
            || $person->children()->exists();
    }

    /**
     * Takes a duplicate off the list. The record is only hidden, so it can be
     * brought back from the database if it was a mistake.
     */
    public function remove(Person $person, User $by): void
    {
        DB::transaction(function () use ($person, $by): void {
            $household = $person->household_id;
            $person->delete();

            ActivityLog::query()->create([
                'user_id' => $by->id,
                'person_id' => $person->id,
                'description' => 'Removed as a duplicate',
            ]);

            if ($household !== null) {
                Household::query()->whereKey($household)->whereDoesntHave('people')->delete();
            }
        });
    }

    /**
     * Everyone in the viewer's area whose name appears more than once.
     *
     * @return array{0: Collection<int, Person>, 1: bool}
     */
    private function candidates(?int $municipality): array
    {
        $inArea = fn (Builder $query) => $query
            ->withinAreaOf($this->viewer)
            ->where('people.is_placeholder', false)
            ->when($municipality, fn (Builder $query, int $id) => $query->whereIn('people.barangay_id', Barangay::query()->where('municipality_id', $id)->select('id')));

        $names = Person::query()
            ->tap($inArea)
            ->toBase()
            ->selectRaw('lower(people.first_name) as first, lower(people.last_name) as last')
            ->groupByRaw('lower(people.first_name), lower(people.last_name)')
            ->havingRaw('count(*) > 1');

        $people = Person::query()
            ->with('barangay.municipality')
            ->tap($inArea)
            ->joinSub($names, 'repeated', fn (JoinClause $join) => $join
                ->on(DB::raw('lower(people.first_name)'), '=', 'repeated.first')
                ->on(DB::raw('lower(people.last_name)'), '=', 'repeated.last'))
            ->select('people.*')
            ->orderBy('people.last_name')
            ->orderBy('people.first_name')
            ->orderBy('people.id')
            ->limit(self::CANDIDATE_LIMIT + 1)
            ->get();

        return [$people->take(self::CANDIDATE_LIMIT), $people->count() > self::CANDIDATE_LIMIT];
    }

    /**
     * Groups of two or more records that match, the surest first.
     *
     * @param  Collection<int, Person>  $people
     * @return list<array{strength: string, people: list<Person>}>
     */
    private function clusters(Collection $people): array
    {
        $dismissed = DuplicateDismissal::query()
            ->whereIn('person_id', $people->modelKeys())
            ->get(['person_id', 'other_person_id'])
            ->mapWithKeys(fn (DuplicateDismissal $pair): array => ["{$pair->person_id}-{$pair->other_person_id}" => true]);

        $clusters = [];

        foreach ($people->groupBy(fn (Person $person): string => mb_strtolower($person->first_name).'|'.mb_strtolower($person->last_name)) as $same) {
            $same = $same->values();
            $parent = array_keys($same->all());
            $root = function (int $index) use (&$parent): int {
                while ($parent[$index] !== $index) {
                    $index = $parent[$index] = $parent[$parent[$index]];
                }

                return $index;
            };

            foreach ($same as $i => $first) {
                foreach ($same->slice($i + 1) as $j => $second) {
                    $key = min($first->id, $second->id).'-'.max($first->id, $second->id);
                    $link = $dismissed->has($key) ? null : $this->link($first, $second);

                    if ($link === null) {
                        continue;
                    }

                    $parent[$root($j)] = $root($i);
                }
            }

            $members = [];

            foreach ($same as $index => $person) {
                $members[$root($index)][] = $person;
            }

            foreach ($members as $group) {
                if (count($group) >= 2) {
                    $clusters[] = ['strength' => $this->strengthOf($group), 'people' => $group];
                }
            }
        }

        usort($clusters, fn (array $first, array $second): int => array_search($first['strength'], self::STRENGTHS, true) <=> array_search($second['strength'], self::STRENGTHS, true));

        return $clusters;
    }

    /**
     * Whether, and how, two records of the same name may be one person.
     *
     * @return 'birthdate'|'barangay'|null
     */
    private function link(Person $first, Person $second): ?string
    {
        $initial = fn (Person $person): ?string => $person->middle_name ? mb_strtolower(mb_substr($person->middle_name, 0, 1)) : null;

        if ($initial($first) !== null && $initial($second) !== null && $initial($first) !== $initial($second)) {
            return null;
        }

        if ($first->birthdate !== null && $second->birthdate !== null) {
            return $first->birthdate->isSameDay($second->birthdate) ? 'birthdate' : null;
        }

        $closeInAge = $first->age === null || $second->age === null || abs($first->age - $second->age) <= 1;
        $sameSex = $first->sex === null || $second->sex === null || $first->sex === $second->sex;

        return $closeInAge && $sameSex && $first->barangay_id === $second->barangay_id ? 'barangay' : null;
    }

    /**
     * A cluster is sure when two of its records share a birthdate.
     *
     * @param  list<Person>  $group
     */
    private function strengthOf(array $group): string
    {
        $dates = array_filter(array_map(fn (Person $person): ?string => $person->birthdate?->toDateString(), $group));

        return count($dates) !== count(array_unique($dates)) ? 'birthdate' : 'barangay';
    }

    /**
     * Which of these records have family connections.
     *
     * @param  Collection<int, Person>  $people
     * @return Collection<int, true>
     */
    private function linkedAmong(Collection $people): Collection
    {
        $ids = $people->pluck('id')->all();

        $parents = Person::query()
            ->where(fn (Builder $query) => $query->whereIn('father_id', $ids)->orWhereIn('mother_id', $ids))
            ->toBase()
            ->get(['father_id', 'mother_id']);

        return $people
            ->filter(fn (Person $person): bool => $person->father_id !== null
                || $person->mother_id !== null
                || $person->spouse_id !== null
                || $parents->contains(fn (object $row): bool => $row->father_id === $person->id || $row->mother_id === $person->id))
            ->mapWithKeys(fn (Person $person): array => [$person->id => true]);
    }

    /**
     * @return Member
     */
    private function member(Person $person, bool $linked): array
    {
        return [
            'uuid' => $person->uuid,
            'name' => $person->full_name,
            'age' => $person->age,
            'birthdate' => $person->birthdate?->toDateString(),
            'sex' => $person->sex?->value,
            'contact' => $person->contact_number,
            'barangay' => $person->barangay->name,
            'municipality' => $person->barangay->municipality->name,
            'purok' => $person->purok,
            'affiliation' => $person->isVoter() ? $person->affiliation?->value : null,
            'visited' => $person->isVoter() && $person->visited_at !== null,
            'linked' => $linked,
        ];
    }
}
