<?php

namespace App\Services;

use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * One row per household. A household is listed under its main person: the
 * oldest community leader in it, else the oldest voter, else the oldest
 * member. Name, address and the place filters all follow that person.
 *
 * @phpstan-type Filters array{q: string, municipality: int|null, barangay: int|null, purok: string|null, visit: string|null, sort: string, direction: string, per_page: string, page: int, district?: int|null}
 */
class HouseholdList
{
    /** The most color groups the list has a column for. */
    private const GROUP_COLUMNS = 12;

    /** The most rows "All" shows at once, so the browser stays usable. */
    public const SHOW_ALL_LIMIT = 2000;

    /** The most rows one copy can take out of the system. */
    public const COPY_LIMIT = 5000;

    public function __construct(#[CurrentUser] private User $viewer, private AffiliationLevels $levels) {}

    /**
     * Every column the list can be ordered by; the color groups are group-0,
     * group-1 and so on, in the order they were set.
     *
     * @return list<string>
     */
    public static function sorts(): array
    {
        return [
            'name', 'main', 'voters', 'neutral', 'visit', 'barangay', 'purok', 'municipality',
            ...array_map(fn (int $group): string => "group-{$group}", range(0, self::GROUP_COLUMNS - 1)),
        ];
    }

    /**
     * The main person of every matching household.
     *
     * @param  Filters  $filters
     * @return Builder<Person>
     */
    public function matching(array $filters): Builder
    {
        $query = Person::query()
            ->joinSub($this->seats(), 'seats', fn (JoinClause $join) => $join
                ->on('seats.id', '=', 'people.id')
                ->where('seats.seat', '=', 1))
            ->leftJoinSub($this->voterCounts(), 'counts', 'counts.household_id', '=', 'people.household_id')
            ->join('barangays', 'barangays.id', '=', 'people.barangay_id')
            ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id');

        if ($filters['q'] !== '') {
            $query->whereIn('people.household_id', Person::query()
                ->withinAreaOf($this->viewer)
                ->select('household_id')
                ->where('is_placeholder', false)
                ->whereNotNull('household_id')
                ->matchingWords($filters['q']));
        }

        // Only the app's lists ask for a district.
        $query->when($filters['district'] ?? null, fn (Builder $query, int $district) => $query->where('municipalities.district', $district))
            ->when($filters['municipality'], fn (Builder $query, int $id) => $query->where('barangays.municipality_id', $id))
            ->when($filters['barangay'], fn (Builder $query, int $id) => $query->where('people.barangay_id', $id))
            ->when($filters['purok'], fn (Builder $query, string $purok) => $query->where('people.purok', $purok));

        if ($filters['visit'] !== null) {
            $query->whereRaw('coalesce(counts.todo_total, 0) '.($filters['visit'] === '1' ? '> 0' : '= 0'));
        }

        return $query;
    }

    /**
     * @param  Filters  $filters
     * @return Builder<Person>
     */
    public function sorted(array $filters): Builder
    {
        $direction = $filters['direction'] === 'desc' ? 'desc' : 'asc';
        $query = $this->matching($filters)->select([
            'people.*',
            'barangays.name as barangay_name',
            'municipalities.name as municipality_name',
        ])->selectRaw('coalesce(counts.voters_total, 0) as voters_total, coalesce(counts.todo_total, 0) as todo_total'.$this->groupSelects());

        match ($filters['sort']) {
            'main' => $query->orderBy('people.first_name', $direction),
            'voters' => $query->orderByRaw('coalesce(counts.voters_total, 0) '.$direction),
            'neutral' => $query->orderByRaw('coalesce(counts.voters_total'.$this->groupTotals('-').', 0) '.$direction),
            'visit' => $query->orderByRaw('coalesce(counts.todo_total, 0) '.$direction),
            'barangay' => $query->orderBy('barangays.name', $direction),
            // By number first, so that 2 comes before 10.
            'purok' => $query->orderByRaw('people.purok + 0 '.$direction)->orderBy('people.purok', $direction),
            'municipality' => $query->orderBy('municipalities.name', $direction),
            default => preg_match('/^group-(\d+)$/', $filters['sort'], $group) && (int) $group[1] < count($this->levels->groupValues())
                ? $query->orderByRaw("coalesce(counts.group_{$group[1]}_total, 0) ".$direction)
                : $query->orderBy('people.last_name', $direction),
        };

        return $query->orderBy('people.last_name')->orderBy('people.first_name')->orderBy('people.id');
    }

    /**
     * One row as shown on the list. Counts are voters in each color group in
     * the order they were set, then neutral.
     *
     * @param  Person  $main  From sorted().
     * @return array{uuid: string, household: string, main: string, isLeader: bool, voters: int, counts: list<int>, toVisit: int, barangay: string, purok: string|null, municipality: string}
     */
    public function row(Person $main): array
    {
        $voters = (int) $main->getAttribute('voters_total');
        $groups = array_map(fn (int $group): int => (int) $main->getAttribute("group_{$group}_total"), array_keys($this->levels->groupValues()));

        return [
            'uuid' => $main->uuid,
            'household' => trim($main->last_name.' household'),
            'main' => $main->full_name,
            'isLeader' => $main->is_leader,
            'voters' => $voters,
            'counts' => [...$groups, $voters - array_sum($groups)],
            'toVisit' => (int) $main->getAttribute('todo_total'),
            'barangay' => $main->getAttribute('barangay_name'),
            'purok' => $main->purok,
            'municipality' => $main->getAttribute('municipality_name'),
        ];
    }

    /**
     * @param  Filters  $filters
     * @return array{households: int, voters: int, toVisit: int}
     */
    public function summary(array $filters): array
    {
        $totals = $this->matching($filters)
            ->toBase()
            ->selectRaw('count(*) as households, sum(counts.voters_total) as voters, sum(counts.todo_total) as todo')
            ->first();

        return [
            'households' => (int) $totals->households,
            'voters' => (int) $totals->voters,
            'toVisit' => (int) $totals->todo,
        ];
    }

    /** Voters who are not connected to any household yet. */
    public function unconnected(): int
    {
        return Person::query()->withinAreaOf($this->viewer)->voters()->whereNull('household_id')->count();
    }

    /**
     * Choices for the filter lists, limited to places that have households.
     *
     * @param  Filters  $filters
     * @return array{municipalities: list<array{id: int, name: string}>, barangays: list<array{id: int, name: string}>, puroks: list<string>}
     */
    public function options(array $filters): array
    {
        $connected = fn (Builder $query) => $query->withinAreaOf($this->viewer)->whereNotNull('household_id')->where('is_placeholder', false);

        $barangays = Barangay::query()
            ->with('municipality:id,name')
            ->whereHas('people', $connected)
            ->when($filters['municipality'], fn (Builder $query, int $id) => $query->where('municipality_id', $id))
            ->orderBy('name')
            ->get();

        return [
            'municipalities' => Municipality::query()->whereHas('barangays.people', $connected)->when($filters['district'] ?? null, fn (Builder $query, int $district) => $query->where('district', $district))->orderBy('name')->get(['id', 'name'])->toArray(),
            'barangays' => $barangays->map(fn (Barangay $barangay): array => [
                'id' => $barangay->id,
                'name' => $filters['municipality'] ? $barangay->name : $barangay->name.' · '.$barangay->municipality->name,
            ])->all(),
            'puroks' => Person::query()
                ->tap($connected)
                ->whereNotNull('purok')
                ->when($filters['municipality'], fn (Builder $query, int $id) => $query->whereRelation('barangay', 'municipality_id', $id))
                ->when($filters['barangay'], fn (Builder $query, int $id) => $query->where('barangay_id', $id))
                ->distinct()
                ->pluck('purok')
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all(),
        ];
    }

    /**
     * Where an opened household sits in the filtered list, and the main
     * persons on either side. The row number is dropped when that row is no
     * longer this person's household.
     *
     * @param  Filters  $filters
     * @return array{filters: Filters, at: int|null, total: int, previous: string|null, next: string|null}
     */
    public function position(array $filters, Person $person, ?int $at): array
    {
        $none = ['filters' => $filters, 'at' => null, 'total' => 0, 'previous' => null, 'next' => null];

        if ($at === null || $person->household_id === null) {
            return $none;
        }

        $first = max($at - 1, 1);
        $rows = $this->sorted($filters)->offset($first - 1)->limit($at - $first + 2)->get();
        $current = $at - $first;

        if ($rows->get($current)?->household_id !== $person->household_id) {
            return $none;
        }

        if ($filters['per_page'] !== 'all') {
            $filters['page'] = (int) ceil($at / (int) $filters['per_page']);
        }

        return [
            'filters' => $filters,
            'at' => $at,
            'total' => $this->matching($filters)->count(),
            'previous' => $current > 0 ? $rows->get($current - 1)->uuid : null,
            'next' => $rows->get($current + 1)?->uuid,
        ];
    }

    /**
     * Every recorded member of a household numbered from its main person.
     *
     * @return Builder<Person>
     */
    private function seats(): Builder
    {
        $age = Person::ageExpression();
        $voter = 'people.is_deceased = 0 and coalesce('.$age.', '.Person::VOTING_AGE.') >= '.Person::VOTING_AGE;

        return Person::query()
            ->withinAreaOf($this->viewer)
            ->where('is_placeholder', false)
            ->whereNotNull('household_id')
            ->select('id')
            ->selectRaw("row_number() over (partition by household_id order by case when {$voter} and people.is_leader = 1 then 0 when {$voter} then 1 else 2 end, coalesce({$age}, 0) desc, id) as seat");
    }

    /**
     * @return Builder<Person>
     */
    private function voterCounts(): Builder
    {
        $groups = implode('', array_map(
            fn (array $values, int $group): string => ', sum(case when affiliation in ('.implode(',', $values).") then 1 else 0 end) as group_{$group}_total",
            $this->levels->groupValues(),
            array_keys($this->levels->groupValues()),
        ));

        return Person::query()
            ->withinAreaOf($this->viewer)
            ->voters()
            ->whereNotNull('household_id')
            ->selectRaw('household_id, count(*) as voters_total, sum(case when visited_at is null then 1 else 0 end) as todo_total'.$groups)
            ->groupBy('household_id');
    }

    /**
     * The per-group totals of the household counts, as extra select columns.
     */
    private function groupSelects(): string
    {
        return implode('', array_map(
            fn (int $group): string => ", coalesce(counts.group_{$group}_total, 0) as group_{$group}_total",
            array_keys($this->levels->groupValues()),
        ));
    }

    /**
     * The group totals each after an operator, to follow another value.
     */
    private function groupTotals(string $operator): string
    {
        return implode('', array_map(
            fn (int $group): string => " {$operator} counts.group_{$group}_total",
            array_keys($this->levels->groupValues()),
        ));
    }
}
