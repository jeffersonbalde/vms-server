<?php

namespace App\Services;

use App\Enums\Sector;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Finds the people shown on the Master List.
 *
 * @phpstan-type Filters array{q: string, municipality: int|null, barangay: int|null, purok: string|null, visit: string|null, sector?: string|null, level: int|null, sort: string, direction: string, per_page: string, page: int, program?: string|null, district?: int|null}
 */
class MasterList
{
    public const SORTS = ['name', 'contact', 'age', 'barangay', 'municipality', 'affiliation', 'visit'];

    /** The most rows "All" shows at once, so the browser stays usable. */
    public const SHOW_ALL_LIMIT = 2000;

    /** The most rows one copy can take out of the system. */
    public const COPY_LIMIT = 5000;

    public function __construct(#[CurrentUser] private User $viewer, private AffiliationLevels $levels) {}

    /**
     * Matching people, without the affiliation level filter when asked, so
     * the level counts stay visible while one of them is selected.
     *
     * @param  Filters  $filters
     * @return Builder<Person>
     */
    public function matching(array $filters, bool $withLevel = true): Builder
    {
        $query = Person::query()
            ->join('barangays', 'barangays.id', '=', 'people.barangay_id')
            ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
            ->where('people.is_placeholder', false)
            ->withinAreaOf($this->viewer);

        $query->matchingWords($filters['q'], withContact: true);

        // Only the app's lists ask for a district.
        $query->when($filters['district'] ?? null, fn (Builder $query, int $district) => $query->where('municipalities.district', $district))
            ->when($filters['municipality'], fn (Builder $query, int $id) => $query->where('barangays.municipality_id', $id))
            ->when($filters['barangay'], fn (Builder $query, int $id) => $query->where('people.barangay_id', $id))
            ->when($filters['purok'], fn (Builder $query, string $purok) => $query->where('people.purok', $purok));

        $this->inProgram($query, $filters['program'] ?? null);

        if (($filters['sector'] ?? null) !== null) {
            $query->voters()->inSector(Sector::from($filters['sector']));
        }

        if ($filters['visit'] !== null) {
            $query->voters();
            $filters['visit'] === '1' ? $query->whereNotNull('visited_at') : $query->whereNull('visited_at');
        }

        if ($withLevel && $filters['level'] !== null) {
            $query->voters()->where('people.affiliation', $filters['level']);
        }

        return $query;
    }

    /**
     * "any" keeps the people in some program and a number those in that
     * program. Only the Programs page asks for this.
     *
     * @param  Builder<Person>  $query
     */
    private function inProgram(Builder $query, ?string $program): void
    {
        match ($program) {
            null => null,
            'any' => $query->where('people.government_program', '>', GovernmentPrograms::NONE),
            default => $query->where('people.government_program', (int) $program),
        };
    }

    /**
     * How many people are in each program, ignoring which program is chosen.
     *
     * @param  Filters  $filters
     * @return array{any: int, programs: array<int, int>}
     */
    public function programCounts(array $filters): array
    {
        $totals = $this->matching([...$filters, 'program' => 'any'])
            ->toBase()
            ->selectRaw('people.government_program as program, count(*) as total')
            ->groupBy('people.government_program')
            ->pluck('total', 'program')
            ->map(fn (mixed $total): int => (int) $total);

        return ['any' => $totals->sum(), 'programs' => $totals->all()];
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
        ]);

        match ($filters['sort']) {
            'contact' => $query->orderBy('people.contact_number', $direction),
            'age' => $query->orderByRaw(Person::ageExpression().' '.$direction),
            'barangay' => $query->orderBy('barangays.name', $direction),
            'municipality' => $query->orderBy('municipalities.name', $direction),
            'affiliation' => $query->orderByRaw('coalesce(people.affiliation, 9) '.$direction),
            'visit' => $query->orderByRaw('case when people.affiliation is null then 2 when people.visited_at is null then 1 else 0 end '.$direction),
            default => $query->orderBy('people.last_name', $direction),
        };

        return $query->orderBy('people.last_name')->orderBy('people.first_name')->orderBy('people.id');
    }

    /**
     * Where an opened record sits in the filtered list, and who is beside it.
     * The row number is dropped when that row no longer holds this person.
     *
     * @param  Filters  $filters
     * @return array{filters: Filters, at: int|null, total: int, previous: string|null, next: string|null}
     */
    public function position(array $filters, Person $person, ?int $at): array
    {
        $none = ['filters' => $filters, 'at' => null, 'total' => 0, 'previous' => null, 'next' => null];

        if ($at === null) {
            return $none;
        }

        $first = max($at - 1, 1);
        $uuids = $this->sorted($filters)->offset($first - 1)->limit($at - $first + 2)->pluck('people.uuid');
        $current = $at - $first;

        if ($uuids->get($current) !== $person->uuid) {
            return $none;
        }

        if ($filters['per_page'] !== 'all') {
            $filters['page'] = (int) ceil($at / (int) $filters['per_page']);
        }

        return [
            'filters' => $filters,
            'at' => $at,
            'total' => $this->matching($filters)->count(),
            'previous' => $current > 0 ? $uuids->get($current - 1) : null,
            'next' => $uuids->get($current + 1),
        ];
    }

    /**
     * Voters in each affiliation level, ignoring the level filter. The levels
     * are keyed by their value.
     *
     * @param  Filters  $filters
     * @return array{all: int, levels: array<int, int>}
     */
    public function counts(array $filters): array
    {
        $totals = $this->matching($filters, withLevel: false)
            ->voters()
            ->toBase()
            ->select('people.affiliation', DB::raw('count(*) as total'))
            ->groupBy('people.affiliation')
            ->get();

        return [
            'all' => (int) $totals->sum('total'),
            'levels' => collect($this->levels->values())
                ->mapWithKeys(fn (int $level): array => [$level => (int) ($totals->first(fn (object $row): bool => $row->affiliation !== null && (int) $row->affiliation === $level)->total ?? 0)])
                ->all(),
        ];
    }

    /**
     * Choices for the filter lists, limited to places that have records.
     *
     * @param  Filters  $filters
     * @return array{municipalities: list<array{id: int, name: string}>, barangays: list<array{id: int, name: string}>, puroks: list<string>}
     */
    public function options(array $filters): array
    {
        $visible = fn (Builder $query) => $query->withinAreaOf($this->viewer);

        $barangays = Barangay::query()
            ->with('municipality:id,name')
            ->whereHas('people', $visible)
            ->when($filters['municipality'], fn (Builder $query, int $id) => $query->where('municipality_id', $id))
            ->orderBy('name')
            ->get();

        return [
            'municipalities' => Municipality::query()->whereHas('barangays.people', $visible)->when($filters['district'] ?? null, fn (Builder $query, int $district) => $query->where('district', $district))->orderBy('name')->get(['id', 'name'])->toArray(),
            'barangays' => $barangays->map(fn (Barangay $barangay): array => [
                'id' => $barangay->id,
                'name' => $filters['municipality'] ? $barangay->name : $barangay->name.' · '.$barangay->municipality->name,
            ])->all(),
            'puroks' => Person::query()
                ->tap($visible)
                ->where('is_placeholder', false)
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
}
