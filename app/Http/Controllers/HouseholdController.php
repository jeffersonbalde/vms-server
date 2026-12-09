<?php

namespace App\Http\Controllers;

use App\Http\Requests\HouseholdListRequest;
use App\Models\ActivityLog;
use App\Models\Person;
use App\Services\AffiliationLevels;
use App\Services\HouseholdList;
use App\Services\Spreadsheet;
use App\Services\VoterRecord;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class HouseholdController extends Controller
{
    public function index(HouseholdListRequest $request, HouseholdList $list, AffiliationLevels $levels): Response
    {
        $filters = $request->filters();
        $summary = $list->summary($filters);
        $total = $summary['households'];
        $perPage = $filters['per_page'] === 'all' ? HouseholdList::SHOW_ALL_LIMIT : (int) $filters['per_page'];
        $lastPage = $filters['per_page'] === 'all' ? 1 : max(1, (int) ceil($total / $perPage));
        $filters['page'] = min($filters['page'], $lastPage);
        $offset = ($filters['page'] - 1) * $perPage;
        $households = $list->sorted($filters)->offset($offset)->limit($perPage)->get();

        return Inertia::render('households/index', [
            'filters' => $filters,
            'groups' => $levels->groups(),
            'options' => $list->options($filters),
            'summary' => $summary,
            'unconnected' => $list->unconnected(),
            'households' => [
                'rows' => $households->map($list->row(...))->all(),
                'total' => $total,
                'from' => $households->isEmpty() ? 0 : $offset + 1,
                'to' => $offset + $households->count(),
                'lastPage' => $lastPage,
            ],
        ]);
    }

    /**
     * A person's record opened from the household list, so that Previous and
     * Next move from household to household.
     */
    public function show(HouseholdListRequest $request, Person $person, HouseholdList $list, AffiliationLevels $levels, VoterRecord $record): Response
    {
        abort_if($person->is_placeholder, 404);

        $at = $request->validated('at');

        return Inertia::render('voters/show', [
            ...$record->page($person, $request->user()),
            'levels' => $levels->all(),
            'list' => [
                ...$list->position($request->filters(), $person, $at === null ? null : (int) $at),
                'opened' => $at !== null,
                'source' => 'households',
            ],
        ]);
    }

    /**
     * The filtered households as rows for pasting into a spreadsheet. Every
     * copy is written to the history, because it takes voter data out of the
     * system.
     */
    public function copy(HouseholdListRequest $request, HouseholdList $list, AffiliationLevels $levels): JsonResponse
    {
        $households = $list->sorted($request->filters())->limit(HouseholdList::COPY_LIMIT + 1)->get();
        $truncated = $households->count() > HouseholdList::COPY_LIMIT;
        $rows = $households->take(HouseholdList::COPY_LIMIT)->values()->map(function (Person $main, int $index) use ($list): array {
            $row = $list->row($main);

            return array_map(Spreadsheet::cell(...), [
                $index + 1,
                $row['household'],
                $row['main'],
                $row['voters'],
                ...$row['counts'],
                $row['toVisit'],
                $row['barangay'],
                $row['purok'],
                $row['municipality'],
            ]);
        });

        ActivityLog::query()->create([
            'user_id' => $request->user()->id,
            'description' => "Copied {$rows->count()} rows of the Household list",
        ]);

        return response()->json([
            'header' => ['No.', 'Household', 'Main person', 'Voters', ...array_column($levels->groups(), 'name'), 'To visit', 'Barangay', 'Purok', 'Municipality'],
            'rows' => $rows,
            'truncated' => $truncated,
        ]);
    }
}
