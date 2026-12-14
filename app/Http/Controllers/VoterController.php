<?php

namespace App\Http\Controllers;

use App\Enums\Sector;
use App\Http\Requests\MasterListRequest;
use App\Http\Requests\UpdateVoterRequest;
use App\Models\ActivityLog;
use App\Models\Person;
use App\Services\AffiliationLevels;
use App\Services\MasterList;
use App\Services\Spreadsheet;
use App\Services\VoterEditor;
use App\Services\VoterRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VoterController extends Controller
{
    public function index(MasterListRequest $request, MasterList $list, AffiliationLevels $levels): Response
    {
        $filters = $request->filters();
        $total = $list->matching($filters)->count();
        $perPage = $filters['per_page'] === 'all' ? MasterList::SHOW_ALL_LIMIT : (int) $filters['per_page'];
        $lastPage = $filters['per_page'] === 'all' ? 1 : max(1, (int) ceil($total / $perPage));
        $filters['page'] = min($filters['page'], $lastPage);
        $offset = ($filters['page'] - 1) * $perPage;
        $people = $list->sorted($filters)->offset($offset)->limit($perPage)->get();

        return Inertia::render('voters/index', [
            'filters' => $filters,
            'levels' => $levels->all(),
            'counts' => $list->counts($filters),
            'options' => $list->options($filters),
            'sectors' => Sector::filters(),
            'voters' => [
                'rows' => $people->map(fn (Person $person): array => $this->row($person))->all(),
                'total' => $total,
                'from' => $people->isEmpty() ? 0 : $offset + 1,
                'to' => $offset + $people->count(),
                'lastPage' => $lastPage,
            ],
        ]);
    }

    /**
     * One person's record. The Master List filters travel in the address, so
     * the reader can step through the same list and return to it.
     */
    public function show(MasterListRequest $request, Person $person, MasterList $list, AffiliationLevels $levels, VoterRecord $record): Response
    {
        abort_if($person->is_placeholder, 404);

        $at = $request->validated('at');

        return Inertia::render('voters/show', [
            ...$record->page($person, $request->user()),
            'levels' => $levels->all(),
            'list' => [
                ...$list->position($request->filters(), $person, $at === null ? null : (int) $at),
                'opened' => $at !== null,
                'source' => 'voters',
            ],
            'saved' => $request->session()->get('saved'),
        ]);
    }

    public function update(UpdateVoterRequest $request, Person $person, VoterEditor $editor): RedirectResponse
    {
        abort_if($person->is_placeholder, 404);

        $editor->update($person, $request->validated(), $request->user());

        return back();
    }

    public function updateVisit(Request $request, Person $person, VoterEditor $editor): RedirectResponse
    {
        $request->validate(['visited' => ['required', 'boolean']]);
        abort_unless($person->isVoter(), 422, 'Only voters can be marked as visited.');

        $editor->markVisited($person, $request->boolean('visited'), $request->user());

        return back();
    }

    /**
     * The filtered list as rows for pasting into a spreadsheet. Every copy is
     * written to the history, because it takes voter data out of the system.
     */
    public function copy(MasterListRequest $request, MasterList $list, AffiliationLevels $levels): JsonResponse
    {
        $filters = $request->filters();
        $labels = array_column($levels->all(), 'label', 'value');
        $people = $list->sorted($filters)->limit(MasterList::COPY_LIMIT + 1)->get();
        $truncated = $people->count() > MasterList::COPY_LIMIT;
        $rows = $people->take(MasterList::COPY_LIMIT)->values()->map(function (Person $person, int $index) use ($labels): array {
            $row = $this->row($person);

            return array_map(Spreadsheet::cell(...), [
                $index + 1,
                $row['name'],
                $row['contact'],
                $row['age'],
                $row['barangay'],
                $person->purok,
                $row['municipality'],
                $row['isVoter'] ? ($labels[$row['affiliation']] ?? '') : $row['status'],
                $row['isVoter'] ? ($row['visited'] ? 'Visited' : 'For visit') : '',
                implode(', ', $row['sectors']),
            ]);
        });

        ActivityLog::query()->create([
            'user_id' => $request->user()->id,
            'description' => "Copied {$rows->count()} rows of the Master List",
        ]);

        return response()->json([
            'header' => ['No.', 'Name', 'Phone', 'Age', 'Barangay', 'Purok', 'Municipality', 'Affiliation', 'Monitoring', 'Sectors'],
            'rows' => $rows,
            'truncated' => $truncated,
        ]);
    }

    /**
     * @return array{id: int, uuid: string, name: string, contact: string|null, age: int|null, barangay: string, municipality: string, affiliation: int|null, isVoter: bool, status: string|null, visited: bool, sectors: list<string>}
     */
    private function row(Person $person): array
    {
        $isVoter = $person->isVoter();

        return [
            'id' => $person->id,
            'uuid' => $person->uuid,
            'name' => $person->list_name,
            'contact' => $person->contact_number,
            'age' => $person->age,
            'barangay' => $person->getAttribute('barangay_name'),
            'municipality' => $person->getAttribute('municipality_name'),
            'affiliation' => $isVoter ? $person->affiliation?->value : null,
            'isVoter' => $isVoter,
            'status' => $isVoter ? null : ($person->is_deceased ? 'Deceased' : 'Under 18'),
            'visited' => $isVoter && $person->visited_at !== null,
            'sectors' => array_map(fn (Sector $sector): string => $sector->label(), $person->sectorList()),
        ];
    }
}
