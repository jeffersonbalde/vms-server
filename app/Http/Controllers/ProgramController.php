<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProgramListRequest;
use App\Http\Requests\SaveProgramRequest;
use App\Models\ActivityLog;
use App\Models\Person;
use App\Services\AffiliationLevels;
use App\Services\GovernmentPrograms;
use App\Services\MasterList;
use App\Services\Spreadsheet;
use App\Services\VoterRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProgramController extends Controller
{
    /**
     * The people in each government program, narrowed by place.
     */
    public function index(ProgramListRequest $request, MasterList $list, GovernmentPrograms $programs): Response
    {
        $filters = $request->filters();
        $total = $list->matching($filters)->count();
        $perPage = $filters['per_page'] === 'all' ? MasterList::SHOW_ALL_LIMIT : (int) $filters['per_page'];
        $lastPage = $filters['per_page'] === 'all' ? 1 : max(1, (int) ceil($total / $perPage));
        $filters['page'] = min($filters['page'], $lastPage);
        $offset = ($filters['page'] - 1) * $perPage;
        $people = $list->sorted($filters)->offset($offset)->limit($perPage)->get();

        $canManage = Gate::allows('manage-settings');

        return Inertia::render('programs/index', [
            'filters' => $filters,
            'programs' => $programs->all(),
            'counts' => $list->programCounts($filters),
            'options' => $list->options($filters),
            'people' => [
                'rows' => $people->map(fn (Person $person): array => $this->row($person, $programs))->all(),
                'total' => $total,
                'from' => $people->isEmpty() ? 0 : $offset + 1,
                'to' => $offset + $people->count(),
                'lastPage' => $lastPage,
            ],
            'canManage' => $canManage,
            // Removing a program reaches everyone in it, whatever the page is narrowed to.
            'everyone' => $canManage ? $list->programCounts([...$filters, 'q' => '', 'municipality' => null, 'barangay' => null, 'purok' => null])['programs'] : [],
            'nameLimit' => GovernmentPrograms::NAME_LIMIT,
        ]);
    }

    /**
     * A person's record opened from this page, so that going back, Previous and
     * Next stay within the same program and place.
     */
    public function show(ProgramListRequest $request, Person $person, MasterList $list, AffiliationLevels $levels, VoterRecord $record): Response
    {
        abort_if($person->is_placeholder, 404);

        $at = $request->validated('at');

        return Inertia::render('voters/show', [
            ...$record->page($person, $request->user()),
            'levels' => $levels->all(),
            'list' => [
                ...$list->position($request->filters(), $person, $at === null ? null : (int) $at),
                'opened' => $at !== null,
                'source' => 'programs',
            ],
        ]);
    }

    /**
     * The filtered people as rows for pasting into a spreadsheet. Every copy is
     * written to the history, because it takes voter data out of the system.
     */
    public function copy(ProgramListRequest $request, MasterList $list, GovernmentPrograms $programs): JsonResponse
    {
        $people = $list->sorted($request->filters())->limit(MasterList::COPY_LIMIT + 1)->get();
        $truncated = $people->count() > MasterList::COPY_LIMIT;
        $rows = $people->take(MasterList::COPY_LIMIT)->values()->map(function (Person $person, int $index) use ($programs): array {
            $row = $this->row($person, $programs);

            return array_map(Spreadsheet::cell(...), [
                $index + 1,
                $row['name'],
                $person->contact_number,
                $row['barangay'],
                $row['purok'],
                $row['municipality'],
                $row['program'],
            ]);
        });

        ActivityLog::query()->create([
            'user_id' => $request->user()->id,
            'description' => "Copied {$rows->count()} rows of the Government Programs list",
        ]);

        return response()->json([
            'header' => ['No.', 'Name', 'Phone', 'Barangay', 'Purok', 'Municipality', 'Program'],
            'rows' => $rows,
            'truncated' => $truncated,
        ]);
    }

    public function store(SaveProgramRequest $request, GovernmentPrograms $programs): RedirectResponse
    {
        $programs->add($request->validated('name'), $request->user());

        return back();
    }

    public function update(SaveProgramRequest $request, int $program, GovernmentPrograms $programs): RedirectResponse
    {
        abort_unless(isset($programs->names()[$program]), 404);

        $programs->rename($program, $request->validated('name'), $request->user());

        return back();
    }

    public function destroy(Request $request, int $program, GovernmentPrograms $programs): RedirectResponse
    {
        abort_unless(isset($programs->names()[$program]), 404);

        $programs->remove($program, $request->user());

        // The program being looked at may be the one that is gone.
        return to_route('programs.index');
    }

    /**
     * @return array{uuid: string, name: string, barangay: string, municipality: string, purok: string|null, program: string|null}
     */
    private function row(Person $person, GovernmentPrograms $programs): array
    {
        return [
            'uuid' => $person->uuid,
            'name' => $person->list_name,
            'barangay' => $person->getAttribute('barangay_name'),
            'municipality' => $person->getAttribute('municipality_name'),
            'purok' => $person->purok,
            'program' => $person->government_program ? $programs->label($person->government_program) : null,
        ];
    }
}
