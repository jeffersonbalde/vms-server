<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\HouseholdListRequest;
use App\Http\Requests\MasterListRequest;
use App\Http\Requests\ProgramListRequest;
use App\Models\Person;
use App\Services\GovernmentPrograms;
use App\Services\HouseholdList;
use App\Services\MasterList;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The website's Master List, Household and Programs pages, for reading in the
 * app. Each one answers only with places and people of the account's area.
 */
class ListController extends Controller
{
    private const PER_PAGE = 50;

    public function people(MasterListRequest $request, MasterList $list): JsonResponse
    {
        $filters = [...$request->filters(), 'district' => $this->district($request)];

        return response()->json(['data' => [
            ...$this->page($list->sorted($filters), $list->matching($filters)->count(), $filters['page'], fn (Person $person): array => [
                ...$this->place($person),
                'age' => $person->age,
            ]),
            'options' => $list->options($filters),
        ]]);
    }

    public function households(HouseholdListRequest $request, HouseholdList $list): JsonResponse
    {
        $filters = [...$request->filters(), 'district' => $this->district($request)];

        return response()->json(['data' => [
            ...$this->page($list->sorted($filters), $list->matching($filters)->count(), $filters['page'], $list->row(...)),
            'options' => $list->options($filters),
        ]]);
    }

    public function programs(ProgramListRequest $request, MasterList $list, GovernmentPrograms $programs): JsonResponse
    {
        $filters = [...$request->filters(), 'district' => $this->district($request)];
        $counts = $list->programCounts($filters);

        return response()->json(['data' => [
            ...$this->page($list->sorted($filters), $list->matching($filters)->count(), $filters['page'], fn (Person $person): array => [
                ...$this->place($person),
                'program' => $person->government_program ? $programs->label($person->government_program) : null,
            ]),
            'options' => $list->options($filters),
            'any' => $counts['any'],
            'programs' => array_map(
                fn (array $program): array => [...$program, 'total' => $counts['programs'][$program['id']] ?? 0],
                $programs->all(),
            ),
        ]]);
    }

    /** The website's lists have no district choice; the app's places start there. */
    private function district(Request $request): ?int
    {
        $request->validate(['district' => ['nullable', 'integer', 'in:1,2']]);

        return $request->filled('district') ? $request->integer('district') : null;
    }

    /**
     * One page of a list, with the asked page kept in range.
     *
     * @param  Builder<Person>  $sorted
     * @param  Closure(Person): array<string, mixed>  $row
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, lastPage: int}
     */
    private function page(Builder $sorted, int $total, int $asked, Closure $row): array
    {
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($asked, $lastPage);

        return [
            'rows' => $sorted->forPage($page, self::PER_PAGE)->get()->map($row)->values()->all(),
            'total' => $total,
            'page' => $page,
            'lastPage' => $lastPage,
        ];
    }

    /**
     * @return array{uuid: string, name: string, barangay: string, purok: string|null}
     */
    private function place(Person $person): array
    {
        return [
            'uuid' => $person->uuid,
            'name' => $person->list_name,
            'barangay' => $person->getAttribute('barangay_name'),
            'purok' => $person->purok,
        ];
    }
}
