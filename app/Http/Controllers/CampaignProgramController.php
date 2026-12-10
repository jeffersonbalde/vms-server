<?php

namespace App\Http\Controllers;

use App\Http\Requests\CampaignProgramListRequest;
use App\Http\Requests\CampaignProgramPeopleRequest;
use App\Http\Requests\SaveCampaignProgramRequest;
use App\Models\Barangay;
use App\Models\CampaignProgram;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\User;
use App\Services\CampaignProgramRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The campaign programs held inside the reader's area, and who joined each one.
 */
class CampaignProgramController extends Controller
{
    /** How many voters one page of a program shows. */
    private const PEOPLE_PER_PAGE = 50;

    public function index(CampaignProgramListRequest $request): Response
    {
        $viewer = $request->user();
        $filters = $request->filters();

        $programs = CampaignProgram::query()
            ->withinAreaOf($viewer)
            ->when($filters['municipality'], fn ($query, int $id) => $query->whereRelation('barangay', 'municipality_id', $id))
            ->with('barangay.municipality')
            ->withCount('people')
            ->orderByDesc('held_on')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('campaign/index', [
            'filters' => $filters,
            'municipalities' => $this->municipalitiesWithPrograms($viewer),
            'programs' => $programs->map(fn (CampaignProgram $program): array => [
                'uuid' => $program->uuid,
                'name' => $program->name,
                'date' => $program->held_on->toDateString(),
                'municipality' => $program->barangay->municipality->name,
                'barangay' => $program->barangay->name,
                'purok' => $program->purok,
                'joined' => $program->people_count,
            ])->all(),
            'saved' => $request->session()->get('saved'),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request->user(), null);
    }

    public function store(SaveCampaignProgramRequest $request, CampaignProgramRecorder $recorder): RedirectResponse
    {
        $program = new CampaignProgram;
        $recorder->save($program, $request->validated(), $request->user());

        return to_route('campaign.show', $program->uuid)->with('saved', 'The program was added. Tick the voters who joined.');
    }

    public function show(CampaignProgramPeopleRequest $request, CampaignProgram $program): Response
    {
        $filters = $request->filters();
        $program->load('barangay.municipality');

        $voters = Person::query()
            ->voters()
            ->withinAreaOf($request->user())
            ->where('people.barangay_id', $program->barangay_id)
            ->when($filters['q'], fn ($query, string $words) => $query->matchingWords($words))
            ->when($filters['joined'], fn ($query) => $query->whereIn('people.id', $program->people()->select('people.id')));

        $total = (clone $voters)->count();
        $lastPage = max(1, (int) ceil($total / self::PEOPLE_PER_PAGE));
        $filters['page'] = min($filters['page'], $lastPage);
        $offset = ($filters['page'] - 1) * self::PEOPLE_PER_PAGE;

        $people = $voters
            ->orderBy('people.last_name')
            ->orderBy('people.first_name')
            ->orderBy('people.id')
            ->offset($offset)
            ->limit(self::PEOPLE_PER_PAGE)
            ->get();

        $joinedHere = $program->people()->whereIn('people.id', $people->modelKeys())->pluck('people.id')->all();

        return Inertia::render('campaign/show', [
            'program' => [
                'uuid' => $program->uuid,
                'name' => $program->name,
                'date' => $program->held_on->toDateString(),
                'municipality' => $program->barangay->municipality->name,
                'barangay' => $program->barangay->name,
                'purok' => $program->purok,
                'joined' => $program->people()->count(),
            ],
            'filters' => $filters,
            'people' => [
                'rows' => $people->map(fn (Person $person): array => [
                    'uuid' => $person->uuid,
                    'name' => $person->list_name,
                    'purok' => $person->purok,
                    'joined' => in_array($person->id, $joinedHere, true),
                ])->all(),
                'total' => $total,
                'from' => $people->isEmpty() ? 0 : $offset + 1,
                'to' => $offset + $people->count(),
                'lastPage' => $lastPage,
            ],
            'saved' => $request->session()->get('saved'),
        ]);
    }

    public function edit(Request $request, CampaignProgram $program): Response
    {
        return $this->form($request->user(), $program);
    }

    public function update(SaveCampaignProgramRequest $request, CampaignProgram $program, CampaignProgramRecorder $recorder): RedirectResponse
    {
        // Moving a program to another barangay would leave its list with people from the old one.
        if ($program->barangay_id !== (int) $request->validated('barangay_id') && $program->people()->exists()) {
            return back()->withErrors(['barangay_id' => 'This program already has people who joined. Remove them first to move it to another barangay.']);
        }

        $recorder->save($program, $request->validated(), $request->user());

        return to_route('campaign.show', $program->uuid)->with('saved', 'The program was saved.');
    }

    public function destroy(Request $request, CampaignProgram $program, CampaignProgramRecorder $recorder): RedirectResponse
    {
        $recorder->delete($program, $request->user());

        return to_route('campaign.index')->with('saved', 'The program was deleted.');
    }

    public function join(Request $request, CampaignProgram $program, Person $person, CampaignProgramRecorder $recorder): RedirectResponse
    {
        abort_unless($this->canTick($request->user(), $program, $person, onlyVoters: true), 404);

        $recorder->join($program, $person, $request->user());

        return back();
    }

    public function leave(Request $request, CampaignProgram $program, Person $person, CampaignProgramRecorder $recorder): RedirectResponse
    {
        abort_unless($this->canTick($request->user(), $program, $person, onlyVoters: false), 404);

        $recorder->leave($program, $person, $request->user());

        return back();
    }

    /**
     * Only people of the program's barangay, whom the reader may see, can be ticked.
     */
    private function canTick(User $viewer, CampaignProgram $program, Person $person, bool $onlyVoters): bool
    {
        return Person::query()
            ->when($onlyVoters, fn ($query) => $query->voters())
            ->withinAreaOf($viewer)
            ->where('people.barangay_id', $program->barangay_id)
            ->whereKey($person->id)
            ->exists();
    }

    private function form(User $viewer, ?CampaignProgram $program): Response
    {
        return Inertia::render('campaign/form', [
            'program' => $program === null ? null : [
                'uuid' => $program->uuid,
                'name' => $program->name,
                'held_on' => $program->held_on->toDateString(),
                'municipality_id' => $program->barangay->municipality_id,
                'barangay_id' => $program->barangay_id,
                'purok' => $program->purok,
            ],
            'municipalities' => Municipality::query()->withBarangaysFor($viewer)->get(['id', 'name'])->toArray(),
            'puroks' => $this->puroksByBarangay($viewer),
        ]);
    }

    /**
     * The puroks already recorded for voters, offered as suggestions on the form.
     *
     * @return array<int, list<string>>
     */
    private function puroksByBarangay(User $viewer): array
    {
        return Person::query()
            ->withinAreaOf($viewer)
            ->whereNotNull('people.purok')
            ->select('people.barangay_id', 'people.purok')
            ->distinct()
            ->toBase()
            ->get()
            ->groupBy('barangay_id')
            ->map(fn (Collection $rows): array => $rows->pluck('purok')->map(strval(...))->sort(SORT_NATURAL)->values()->all())
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function municipalitiesWithPrograms(User $viewer): array
    {
        $barangays = CampaignProgram::query()->withinAreaOf($viewer)->select('barangay_id');

        return Municipality::query()
            ->whereIn('id', Barangay::query()->whereIn('id', $barangays)->select('municipality_id'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->toArray();
    }
}
