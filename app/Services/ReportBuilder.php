<?php

namespace App\Services;

use App\Enums\Affiliation;
use App\Enums\Report;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Builds the table of a report from the records inside the reader's area.
 *
 * @phpstan-type Area array{municipality: int|null, barangay: int|null}
 * @phpstan-type Table array{header: list<string>, rows: list<list<string|int|null>>, total: int}
 */
class ReportBuilder
{
    public function __construct(
        #[CurrentUser] private User $viewer,
        private MasterList $list,
        private AffiliationLevels $levels,
        private GovernmentPrograms $governmentPrograms,
    ) {}

    /**
     * The column names and the first rows of a report, with how many rows it
     * has altogether.
     *
     * @param  Area  $area
     * @return Table
     */
    public function table(Report $report, array $area, int $limit): array
    {
        // The voter list can be very long, so the database does the cutting.
        if ($report === Report::VoterList) {
            return $this->voterList($area, $limit);
        }

        [$header, $rows] = match ($report) {
            Report::GroupByBarangay => $this->groupsByBarangay($area),
            Report::VisitProgress => $this->visitProgress($area),
            Report::GovernmentPrograms => $this->programs($area),
            Report::ElectoralProfile => $this->electoralProfile(),
            Report::DistrictSummary => $this->districtSummary(),
        };

        return ['header' => $header, 'rows' => array_slice($rows, 0, $limit), 'total' => count($rows)];
    }

    /**
     * The municipalities and barangays a report can be narrowed to.
     *
     * @param  Area  $area
     * @return array{municipalities: list<array{id: int, name: string}>, barangays: list<array{id: int, name: string}>}
     */
    public function places(array $area): array
    {
        return Arr::only($this->list->options($this->listFilters($area)), ['municipalities', 'barangays']);
    }

    /**
     * @param  Area  $area
     * @return Table
     */
    private function voterList(array $area, int $limit): array
    {
        $query = $this->voters($area);
        $total = (clone $query)->count();
        $labels = array_column($this->levels->all(), 'label', 'value');

        $people = $query
            ->select(['people.*', 'barangays.name as barangay_name', 'municipalities.name as municipality_name'])
            ->orderBy('municipalities.name')
            ->orderBy('barangays.name')
            ->orderBy('people.last_name')
            ->orderBy('people.first_name')
            ->orderBy('people.id')
            ->limit($limit)
            ->get();

        return [
            'header' => ['Name', 'Sex', 'Age', 'Phone', 'Purok', 'Barangay', 'City or municipality', 'Income', 'Education', 'Status', 'Program', 'Group', 'Social media', 'Visit'],
            'rows' => $people->map(fn (Person $person): array => [
                $person->list_name,
                $person->sex?->value,
                $person->age,
                $person->contact_number,
                $person->purok,
                $person->getAttribute('barangay_name'),
                $person->getAttribute('municipality_name'),
                $person->income_level?->label(),
                $person->education?->label(),
                $person->is_active_voter ? 'Active' : 'Inactive',
                $this->governmentPrograms->label($person->government_program),
                $person->affiliation === null ? null : $labels[$person->affiliation->value],
                $person->uses_social_media ? 'Yes' : 'No',
                $person->visited_at === null ? 'For visit' : 'Visited',
            ])->all(),
            'total' => $total,
        ];
    }

    /**
     * @param  Area  $area
     * @return array{list<string>, list<list<string|int>>}
     */
    private function groupsByBarangay(array $area): array
    {
        // As on the dashboard, a voter with nothing recorded counts as neutral.
        $counts = array_map(fn (array $level): string => $level['value'] === Affiliation::Neutral->value
            ? "sum(case when people.affiliation = {$level['value']} or people.affiliation is null then 1 else 0 end)"
            : "sum(case when people.affiliation = {$level['value']} then 1 else 0 end)", $this->levels->all());

        return [
            ['Barangay', 'City or municipality', 'Voters', ...array_column($this->levels->all(), 'label')],
            $this->perBarangay($area, $counts),
        ];
    }

    /**
     * @param  Area  $area
     * @return array{list<string>, list<list<string|int>>}
     */
    private function visitProgress(array $area): array
    {
        return [
            ['Barangay', 'City or municipality', 'Voters', 'Visited', 'For visit'],
            $this->perBarangay($area, ['count(people.visited_at)', 'count(*) - count(people.visited_at)']),
        ];
    }

    /**
     * @param  Area  $area
     * @return array{list<string>, list<list<string|int>>}
     */
    private function programs(array $area): array
    {
        $header = ['Barangay', 'City or municipality', 'Voters'];
        $counts = [];

        foreach ($this->governmentPrograms->options() as ['value' => $value, 'label' => $label]) {
            $header[] = $label;
            $counts[] = "sum(case when people.government_program = {$value} then 1 else 0 end)";
        }

        if ($this->voters($area)->whereNull('people.government_program')->exists()) {
            $header[] = 'Not recorded';
            $counts[] = 'count(*) - count(people.government_program)';
        }

        return [$header, $this->perBarangay($area, $counts)];
    }

    /**
     * @return array{list<string>, list<list<string|int|null>>}
     */
    private function electoralProfile(): array
    {
        $recorded = $this->votersByMunicipality();

        return [
            ['City or municipality', 'District', 'Barangays', 'Population', 'Registered voters', 'Voters in VMS'],
            $this->municipalities()->map(fn (Municipality $municipality): array => [
                $municipality->name,
                (int) $municipality->district,
                (int) $municipality->getAttribute('barangays_count'),
                $municipality->population,
                $municipality->registered_voters,
                (int) ($recorded[$municipality->id] ?? 0),
            ])->all(),
        ];
    }

    /**
     * @return array{list<string>, list<list<string|int>>}
     */
    private function districtSummary(): array
    {
        $recorded = $this->votersByMunicipality();

        return [
            ['District', 'Cities and municipalities', 'Barangays', 'Registered voters', 'Voters in VMS'],
            $this->municipalities()
                ->groupBy('district')
                ->map(fn (Collection $places, int $district): array => [
                    "District {$district}",
                    $places->count(),
                    (int) $places->sum('barangays_count'),
                    (int) $places->sum('registered_voters'),
                    (int) $places->sum(fn (Municipality $municipality): int => (int) ($recorded[$municipality->id] ?? 0)),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * One row for every barangay that has voters: its name, its municipality,
     * its voters and the asked-for counts.
     *
     * @param  Area  $area
     * @param  list<string>  $counts  SQL expressions
     * @return list<list<string|int>>
     */
    private function perBarangay(array $area, array $counts): array
    {
        $columns = array_map(fn (string $sql, int $index): string => "{$sql} as count_{$index}", $counts, array_keys($counts));

        return $this->voters($area)
            ->toBase()
            ->select('barangays.name as barangay_name', 'municipalities.name as municipality_name')
            ->selectRaw(implode(', ', ['count(*) as total', ...$columns]))
            ->groupBy('barangays.id', 'barangays.name', 'municipalities.name')
            ->orderBy('municipalities.name')
            ->orderBy('barangays.name')
            ->get()
            ->map(fn (object $row): array => [
                $row->barangay_name,
                $row->municipality_name,
                (int) $row->total,
                ...array_map(fn (int $index): int => (int) $row->{"count_{$index}"}, array_keys($counts)),
            ])
            ->all();
    }

    /**
     * @return Collection<int, Municipality>
     */
    private function municipalities(): Collection
    {
        return Municipality::query()
            ->withinAreaOf($this->viewer)
            ->withCount('barangays')
            ->orderBy('district')
            ->orderBy('name')
            ->get()
            ->toBase();
    }

    /**
     * @return Collection<int, int|string>
     */
    private function votersByMunicipality(): Collection
    {
        return $this->voters(['municipality' => null, 'barangay' => null])
            ->toBase()
            ->selectRaw('barangays.municipality_id as place, count(*) as total')
            ->groupBy('barangays.municipality_id')
            ->pluck('total', 'place');
    }

    /**
     * @param  Area  $area
     * @return Builder<Person>
     */
    private function voters(array $area): Builder
    {
        return $this->list->matching($this->listFilters($area))->voters();
    }

    /**
     * @param  Area  $area
     * @return array{q: string, municipality: int|null, barangay: int|null, purok: null, visit: null, level: null, sort: string, direction: string, per_page: string, page: int}
     */
    private function listFilters(array $area): array
    {
        return [
            'q' => '',
            'municipality' => $area['municipality'],
            'barangay' => $area['barangay'],
            'purok' => null,
            'visit' => null,
            'level' => null,
            'sort' => 'name',
            'direction' => 'asc',
            'per_page' => 'all',
            'page' => 1,
        ];
    }
}
