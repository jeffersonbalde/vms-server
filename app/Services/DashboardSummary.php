<?php

namespace App\Services;

use App\Enums\Affiliation;
use App\Enums\Concern;
use App\Enums\Education;
use App\Enums\IncomeLevel;
use App\Enums\Sector;
use App\Enums\UserRole;
use App\Models\AffiliationChange;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\PersonConcern;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The numbers on the dashboard, counted by the database for one area.
 *
 * Areas are shown in every affiliation level, in the order of
 * AffiliationLevels::all(). The detail figures use the voter groups
 * instead: each color group in the order they were set, then neutral last.
 *
 * @phpstan-type Filters array{district: int|null, municipality: int|null, barangay: int|null, purok: string|null}
 */
class DashboardSummary
{
    /** From the whole province down to one purok. */
    private const LEVELS = ['province', 'district', 'municipality', 'barangay', 'purok'];

    /** The choices that name an area, each one inside the one before it. */
    private const CHOICES = ['district', 'municipality', 'barangay', 'purok'];

    private const NEUTRAL_SHOWN = 7;

    private const LEADERS_SHOWN = 10;

    /** How far back the changes of affiliation are counted. */
    private const SWITCH_DAYS = 30;

    public function __construct(#[CurrentUser] private User $viewer, private AffiliationLevels $levels, private GovernmentPrograms $programs) {}

    /**
     * What the chosen area is called, and how many registered voters it has.
     * The registered figure is only known down to the municipality.
     *
     * @param  Filters  $filters
     * @return array{name: string, registered: int|null}
     */
    public function area(array $filters): array
    {
        if ($filters['barangay'] !== null) {
            $name = 'Barangay '.Barangay::query()->findOrFail($filters['barangay'])->name;

            if ($filters['purok'] !== null) {
                $name = "Purok {$filters['purok']}, {$name}";
            }

            return ['name' => $name, 'registered' => null];
        }

        $municipalities = Municipality::query()
            ->when($filters['municipality'], fn (Builder $query, int $id) => $query->whereKey($id))
            ->when($filters['district'], fn (Builder $query, int $district) => $query->where('district', $district))
            ->get();

        $name = match (true) {
            $filters['municipality'] !== null => $municipalities->sole()->name,
            $filters['district'] !== null => "District {$filters['district']}",
            default => 'Zamboanga del Sur',
        };

        return ['name' => $name, 'registered' => $municipalities->sum('registered_voters') ?: null];
    }

    /**
     * The chosen area and every area above it, from the highest one this
     * account can see, each with its voters in the five levels. Every row
     * carries the choices that open it, and the areas it can be switched to.
     *
     * @param  Filters  $filters
     * @return list<array{level: string, name: string, total: int, counts: list<int>, area: array<string, int|string|null>, choices: array<string, mixed>}>
     */
    public function ladder(array $filters): array
    {
        $rows = [];
        $above = null;

        for ($level = $this->highest(); $level <= $this->deepest($filters); $level++) {
            $area = $this->areaOf($filters, $level);
            // The row above already counted this area, so ask the database only when it did not.
            $own = $above === null ? null : $this->chosenIn($above, $area, $level);
            $counts = $own['counts'] ?? $this->counts([...$filters, ...$area]);
            $choices = $this->children($filters, $level);

            $rows[] = $above = [
                'level' => self::LEVELS[$level],
                'name' => $own['name'] ?? $this->nameAt($level, $filters),
                'total' => array_sum($counts),
                'counts' => $counts,
                'area' => $area,
                'choices' => $choices,
            ];
        }

        return $rows;
    }

    /**
     * The area chosen at a level, as the row above listed it.
     *
     * @param  array{choices: array{rows: list<array{name: string, counts: list<int>, area: array<string, int|string|null>|null}>}}  $above
     * @param  array<string, int|string|null>  $area
     * @return array{name: string, counts: list<int>}|null
     */
    private function chosenIn(array $above, array $area, int $level): ?array
    {
        $choice = self::CHOICES[$level - 1];

        foreach ($above['choices']['rows'] as $row) {
            if ($row['area'] !== null && (string) $row['area'][$choice] === (string) $area[$choice]) {
                return ['name' => $row['name'], 'counts' => $row['counts']];
            }
        }

        return null;
    }

    /**
     * The chosen area and every area above it, from the highest one this
     * account can see, with no counts.
     *
     * @param  Filters  $filters
     * @return list<array{level: string, name: string, area: array<string, int|string|null>}>
     */
    public function trail(array $filters): array
    {
        $rows = [];

        for ($level = $this->highest(); $level <= $this->deepest($filters); $level++) {
            $rows[] = ['level' => self::LEVELS[$level], 'name' => $this->nameAt($level, $filters), 'area' => $this->areaOf($filters, $level)];
        }

        return $rows;
    }

    /**
     * What the area at a level is called.
     *
     * @param  Filters  $filters
     */
    private function nameAt(int $level, array $filters): string
    {
        return match ($level) {
            0 => 'Zamboanga del Sur',
            1 => "District {$filters['district']}",
            2 => Municipality::query()->findOrFail($filters['municipality'])->name,
            3 => Barangay::query()->findOrFail($filters['barangay'])->name,
            default => "Purok {$filters['purok']}",
        };
    }

    /**
     * The areas one level below the one at `$parent` (the chosen one unless
     * given): districts, then municipalities, barangays and puroks. A purok has
     * none.
     *
     * @param  Filters  $filters
     * @return array{level: string|null, rows: list<array{name: string, total: int, counts: list<int>, visited: int, area: array<string, int|string|null>|null}>, silent: int}
     */
    public function children(array $filters, ?int $parent = null): array
    {
        $parent ??= $this->deepest($filters);
        $level = $parent + 1;

        if ($level > 4 || $level <= $this->highest()) {
            return ['level' => null, 'rows' => [], 'silent' => 0];
        }

        $choice = self::CHOICES[$level - 1];
        $base = $this->areaOf($filters, $parent);
        $filters = [...$filters, ...$base];
        [$id, $name] = match ($level) {
            1 => ['municipalities.district', 'municipalities.district'],
            2 => ['municipalities.id', 'municipalities.name'],
            3 => ['barangays.id', 'barangays.name'],
            default => ['people.purok', 'people.purok'],
        };

        $query = $this->voters($filters)
            ->selectRaw("{$id} as place_id, {$name} as place_name, {$this->levelColumns()}, count(people.visited_at) as visited")
            ->groupBy(array_values(array_unique([$id, $name])));

        match ($level) {
            1 => $query->orderBy($id),
            4 => $query->orderByRaw('people.purok + 0')->orderBy('people.purok'),
            default => $query->orderByRaw('count(*) desc')->orderBy($name),
        };

        $rows = $query->toBase()->get()->map(function (object $row) use ($level, $choice, $base): array {
            $counts = $this->levelCounts($row);
            $place = $row->place_id === null ? null : ($level === 4 ? (string) $row->place_id : (int) $row->place_id);

            return [
                'name' => match (true) {
                    $level === 4 => $place === null ? 'No purok' : "Purok {$place}",
                    $level === 1 => "District {$place}",
                    default => $row->place_name,
                },
                'total' => array_sum($counts),
                'counts' => $counts,
                'visited' => (int) $row->visited,
                'area' => $place === null ? null : [...$base, $choice => $place],
            ];
        })->all();

        if ($level === 1) {
            // Both districts are always shown, even one with no records yet.
            $rows = array_map(
                fn (int $district): array => collect($rows)->firstWhere('name', "District {$district}")
                    ?? ['name' => "District {$district}", 'total' => 0, 'counts' => array_fill(0, count($this->levels->all()), 0), 'visited' => 0, 'area' => [...$base, 'district' => $district]],
                [1, 2],
            );
        }

        $silent = $level !== 2 ? 0 : Municipality::query()
            ->withinAreaOf($this->viewer)
            ->where('district', $filters['district'])
            ->count() - count($rows);

        return ['level' => self::LEVELS[$level], 'rows' => $rows, 'silent' => $silent];
    }

    /**
     * The figures shown under the five rows: income, education, programs, visits and leaders.
     *
     * @param  Filters  $filters
     * @return array<string, mixed>
     */
    public function details(array $filters): array
    {
        $toVisit = $this->neutral($this->voters($filters))->whereNull('people.visited_at');

        return [
            'income' => $this->breakdown($filters, 'income_level', $this->labels(IncomeLevel::cases())),
            'education' => $this->breakdown($filters, 'education', $this->labels(Education::cases())),
            ...$this->monitoring($filters),
            'neutral' => [
                'total' => (clone $toVisit)->count(),
                'people' => $this->firstByName($toVisit, self::NEUTRAL_SHOWN)
                    ->map(fn (Person $person): array => [
                        'uuid' => $person->uuid,
                        'name' => $person->full_name,
                        'barangay' => $person->barangay->name,
                        'age' => $person->age,
                    ])->all(),
            ],
            'leaders' => $this->leaders($filters),
            'switches' => $this->switches($filters),
            'concerns' => $this->concerns($filters),
            'followUps' => $this->voters($filters)->where('people.follow_up_on', '<=', today())->count(),
            'sectors' => $this->sectors($filters),
        ];
    }

    /**
     * Voters of each sector, and how many of them were already visited.
     *
     * @param  Filters  $filters
     * @return list<array{sector: string, label: string, total: int, done: int}>
     */
    private function sectors(array $filters): array
    {
        return array_map(function (Sector $sector) use ($filters): array {
            $row = $this->voters($filters)->inSector($sector)->toBase()->selectRaw('count(*) as total, count(people.visited_at) as done')->first();

            return ['sector' => $sector->value, 'label' => $sector->label(), 'total' => (int) $row->total, 'done' => (int) $row->done];
        }, Sector::cases());
    }

    /**
     * Voters who moved from one group to another lately, counted by the
     * direction they moved. Moving between firm and leaning in the same group
     * does not count.
     *
     * @param  Filters  $filters
     * @return array{days: int, total: int, rows: list<array{from: int, to: int, total: int}>}
     */
    private function switches(array $filters): array
    {
        $rows = AffiliationChange::query()
            ->whereIn('person_id', $this->voters($filters)->select('people.id'))
            ->whereNotNull('from_affiliation')
            ->whereNotNull('to_affiliation')
            ->where('changed_at', '>=', now()->subDays(self::SWITCH_DAYS))
            ->selectRaw('from_affiliation, to_affiliation, count(*) as total')
            ->groupBy('from_affiliation', 'to_affiliation')
            ->toBase()
            ->get()
            ->filter(fn (object $row): bool => $this->levels->groupIndexOf(Affiliation::from((int) $row->from_affiliation)) !== $this->levels->groupIndexOf(Affiliation::from((int) $row->to_affiliation)))
            ->map(fn (object $row): array => ['from' => (int) $row->from_affiliation, 'to' => (int) $row->to_affiliation, 'total' => (int) $row->total])
            ->sortByDesc('total')
            ->values();

        return ['days' => self::SWITCH_DAYS, 'total' => $rows->sum('total'), 'rows' => $rows->all()];
    }

    /**
     * Needs not yet resolved, by kind, with the most common first.
     *
     * @param  Filters  $filters
     * @return list<array{concern: string, label: string, total: int}>
     */
    private function concerns(array $filters): array
    {
        return PersonConcern::query()
            ->whereNull('resolved_at')
            ->whereIn('person_id', $this->voters($filters)->select('people.id'))
            ->selectRaw('concern, count(*) as total')
            ->groupBy('concern')
            ->orderByRaw('count(*) desc')
            ->toBase()
            ->get()
            ->map(fn (object $row): array => ['concern' => $row->concern, 'label' => Concern::from($row->concern)->label(), 'total' => (int) $row->total])
            ->all();
    }

    /**
     * Voters in each government program, and how many of each group were visited.
     *
     * @param  Filters  $filters
     * @return array{programs: list<array{label: string, total: int}>, visits: list<array{total: int, done: int}>}
     */
    public function monitoring(array $filters): array
    {
        return [
            'programs' => $this->breakdown($filters, 'government_program', array_column($this->programs->options(), 'label', 'value')),
            'visits' => $this->countsByGroup($filters, 'people.visited_at'),
        ];
    }

    /**
     * Community leaders with the widest households first.
     *
     * @param  Filters  $filters
     * @return array{total: int, rows: list<array<string, mixed>>}
     */
    private function leaders(array $filters): array
    {
        $leaders = $this->voters($filters)
            ->where('people.is_leader', true)
            ->get(['people.id', 'people.household_id']);

        $members = Person::query()
            ->withinAreaOf($this->viewer)
            ->where('is_placeholder', false)
            ->whereIn('household_id', $leaders->pluck('household_id')->filter()->unique())
            ->selectRaw('household_id, count(*) as total')
            ->groupBy('household_id')
            ->pluck('total', 'household_id');

        $widest = $leaders
            ->sortBy([
                fn (Person $first, Person $second): int => ($members[$second->household_id] ?? 1) <=> ($members[$first->household_id] ?? 1),
                fn (Person $first, Person $second): int => $first->id <=> $second->id,
            ])
            ->take(self::LEADERS_SHOWN);

        $people = Person::query()->with('barangay')->findMany($widest->modelKeys())->keyBy('id');

        $households = Person::query()
            ->withinAreaOf($this->viewer)
            ->voters()
            ->whereIn('household_id', $widest->pluck('household_id')->filter())
            ->selectRaw('household_id, '.$this->splitColumns())
            ->groupBy('household_id')
            ->toBase()
            ->get()
            ->keyBy('household_id');

        $rows = $widest->values()->map(function (Person $leader) use ($people, $members, $households): array {
            $person = $people[$leader->id];
            // A leader with no household on record reaches only themselves.
            $own = $this->levels->groupIndexOf($person->affiliation);
            $counts = $leader->household_id === null
                ? array_map(fn (int $group): int => $group === $own ? 1 : 0, array_keys($this->levels->groups()))
                : $this->split($households[$leader->household_id]);

            return [
                'uuid' => $person->uuid,
                'name' => $person->full_name,
                'barangay' => $person->barangay->name,
                'members' => (int) ($members[$leader->household_id] ?? 1),
                'counts' => $counts,
            ];
        });

        return ['total' => $leaders->count(), 'rows' => $rows->all()];
    }

    /**
     * @param  list<IncomeLevel|Education>  $cases
     * @return array<int, string> keyed by stored value
     */
    private function labels(array $cases): array
    {
        return collect($cases)->mapWithKeys(fn (IncomeLevel|Education $case): array => [$case->value => $case->label()])->all();
    }

    /**
     * @param  Filters  $filters
     * @param  array<int, string>  $labels  Stored value => what it is called.
     * @return list<array{label: string, total: int}>
     */
    private function breakdown(array $filters, string $column, array $labels): array
    {
        $totals = $this->voters($filters)
            ->selectRaw("people.{$column} as choice, count(*) as total")
            ->groupBy("people.{$column}")
            ->toBase()
            ->get();

        $rows = array_map(fn (int $value, string $label): array => [
            'label' => $label,
            'total' => (int) ($totals->first(fn (object $row): bool => $row->choice !== null && (int) $row->choice === $value)?->total ?? 0),
        ], array_keys($labels), array_values($labels));

        $missing = (int) ($totals->first(fn (object $row): bool => $row->choice === null)?->total ?? 0);

        return $missing === 0 ? $rows : [...$rows, ['label' => 'Not recorded', 'total' => $missing]];
    }

    /**
     * For each group, how many voters there are and how many have the given
     * moment recorded.
     *
     * @param  Filters  $filters
     * @return list<array{total: int, done: int}>
     */
    private function countsByGroup(array $filters, string $column): array
    {
        $rows = $this->voters($filters)
            ->selectRaw("people.affiliation as choice, count(*) as total, count({$column}) as done")
            ->groupBy('people.affiliation')
            ->toBase()
            ->get();

        $groups = array_fill(0, count($this->levels->groups()), ['total' => 0, 'done' => 0]);

        foreach ($rows as $row) {
            $group = $this->levels->groupIndexOf($row->choice === null ? null : Affiliation::tryFrom((int) $row->choice));
            $groups[$group]['total'] += (int) $row->total;
            $groups[$group]['done'] += (int) $row->done;
        }

        return $groups;
    }

    /**
     * The level of the ladder where this account's area begins.
     */
    private function highest(): int
    {
        return match ($this->viewer->role) {
            UserRole::DistrictCoordinator => 1,
            UserRole::MunicipalCoordinator => 2,
            UserRole::BarangayCoordinator => 3,
            UserRole::PurokPresident => 4,
            default => 0,
        };
    }

    /**
     * The level of the ladder the chosen area is at.
     *
     * @param  Filters  $filters
     */
    private function deepest(array $filters): int
    {
        return match (true) {
            $filters['purok'] !== null => 4,
            $filters['barangay'] !== null => 3,
            $filters['municipality'] !== null => 2,
            $filters['district'] !== null => 1,
            default => 0,
        };
    }

    /**
     * The choices that name the area at a level, with the ones below it cleared.
     *
     * @param  Filters  $filters
     * @return array<string, int|string|null>
     */
    private function areaOf(array $filters, int $level): array
    {
        $area = [];

        foreach (self::CHOICES as $index => $choice) {
            $area[$choice] = $index < $level ? $filters[$choice] : null;
        }

        return $area;
    }

    /**
     * Voters of an area in each level.
     *
     * @param  Filters  $filters
     * @return list<int>
     */
    private function counts(array $filters): array
    {
        return $this->levelCounts($this->voters($filters)->selectRaw($this->levelColumns())->toBase()->first());
    }

    private function levelColumns(): string
    {
        $sums = array_map(
            fn (array $level): string => "sum(case when people.affiliation = {$level['value']} then 1 else 0 end) as level_{$level['value']}",
            array_filter($this->levels->all(), fn (array $level): bool => $level['value'] !== Affiliation::Neutral->value),
        );

        return 'count(*) as total, '.implode(', ', $sums);
    }

    /**
     * A voter with nothing recorded counts as neutral.
     *
     * @return list<int>
     */
    private function levelCounts(object $row): array
    {
        $counts = array_map(
            fn (array $level): int => $level['value'] === Affiliation::Neutral->value ? 0 : (int) $row->{'level_'.$level['value']},
            $this->levels->all(),
        );
        $neutral = array_search(Affiliation::Neutral->value, array_column($this->levels->all(), 'value'), true);
        $counts[$neutral] = (int) $row->total - array_sum($counts);

        return $counts;
    }

    /**
     * @param  Filters  $filters
     * @return Builder<Person>
     */
    private function voters(array $filters): Builder
    {
        return Person::query()
            ->withinAreaOf($this->viewer)
            ->voters()
            ->join('barangays', 'barangays.id', '=', 'people.barangay_id')
            ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
            ->when($filters['district'], fn (Builder $query, int $district) => $query->where('municipalities.district', $district))
            ->when($filters['municipality'], fn (Builder $query, int $id) => $query->where('barangays.municipality_id', $id))
            ->when($filters['barangay'], fn (Builder $query, int $id) => $query->where('people.barangay_id', $id))
            ->when($filters['purok'] !== null, fn (Builder $query) => $query->where('people.purok', $filters['purok']));
    }

    /**
     * Voters who belong to no color group. A voter with nothing recorded counts as neutral.
     *
     * @param  Builder<Person>  $query
     * @return Builder<Person>
     */
    private function neutral(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereNull('people.affiliation')
            ->orWhereNotIn('people.affiliation', array_merge(...$this->levels->groupValues())));
    }

    /**
     * @param  Builder<Person>  $query
     * @return Collection<int, Person>
     */
    private function firstByName(Builder $query, int $limit): Collection
    {
        return $query
            ->select('people.*')
            ->with('barangay')
            ->orderBy('people.last_name')
            ->orderBy('people.first_name')
            ->orderBy('people.id')
            ->limit($limit)
            ->get()
            ->toBase();
    }

    private function splitColumns(): string
    {
        $sums = array_map(
            fn (array $values, int $group): string => 'sum(case when affiliation in ('.implode(',', $values).") then 1 else 0 end) as group_{$group}",
            $this->levels->groupValues(),
            array_keys($this->levels->groupValues()),
        );

        return 'count(*) as total, '.implode(', ', $sums);
    }

    /**
     * A household's voters in each group, neutral last.
     *
     * @return list<int>
     */
    private function split(object $row): array
    {
        $counts = array_map(fn (int $group): int => (int) $row->{"group_{$group}"}, array_keys($this->levels->groupValues()));

        return [...$counts, (int) $row->total - array_sum($counts)];
    }
}
