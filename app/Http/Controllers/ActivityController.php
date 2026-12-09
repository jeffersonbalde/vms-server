<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActivityListRequest;
use App\Http\Requests\SaveActivityRequest;
use App\Models\Activity;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\User;
use App\Services\ActivityRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The campaign activities recorded inside the reader's area.
 */
class ActivityController extends Controller
{
    /** The most rows "All" shows at once, so the browser stays usable. */
    private const SHOW_ALL_LIMIT = 2000;

    public function index(ActivityListRequest $request): Response
    {
        $viewer = $request->user();
        $filters = $request->filters();
        $query = Activity::query()
            ->withinAreaOf($viewer)
            ->when($filters['type'], fn (Builder $query, string $type) => $query->where('is_opponent', $type === 'opponent'))
            ->when($filters['municipality'], fn (Builder $query, int $id) => $query->whereRelation('barangay', 'municipality_id', $id));

        $total = (clone $query)->count();
        $perPage = $filters['per_page'] === 'all' ? self::SHOW_ALL_LIMIT : (int) $filters['per_page'];
        $lastPage = $filters['per_page'] === 'all' ? 1 : max(1, (int) ceil($total / $perPage));
        $filters['page'] = min($filters['page'], $lastPage);
        $offset = ($filters['page'] - 1) * $perPage;

        $activities = $query
            ->with('barangay.municipality')
            ->orderByDesc('held_on')
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($perPage)
            ->get();

        return Inertia::render('activities/index', [
            'filters' => $filters,
            'municipalities' => $this->municipalitiesWithActivities($viewer),
            'activities' => [
                'rows' => $activities->map(fn (Activity $activity): array => [
                    'uuid' => $activity->uuid,
                    'date' => $activity->held_on->toDateString(),
                    'isOpponent' => $activity->is_opponent,
                    'description' => $activity->description,
                    'municipality' => $activity->barangay->municipality->name,
                    'barangay' => $activity->barangay->name,
                    'personInCharge' => $activity->person_in_charge,
                    'attendees' => $activity->attendees,
                ])->all(),
                'total' => $total,
                'from' => $activities->isEmpty() ? 0 : $offset + 1,
                'to' => $offset + $activities->count(),
                'lastPage' => $lastPage,
            ],
            'saved' => $request->session()->get('saved'),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request->user(), null);
    }

    public function store(SaveActivityRequest $request, ActivityRecorder $recorder): RedirectResponse
    {
        $recorder->save(new Activity, $request->validated(), $request->user());

        return to_route('activities.index')->with('saved', 'The activity was added.');
    }

    public function edit(Request $request, Activity $activity): Response
    {
        return $this->form($request->user(), $activity);
    }

    public function update(SaveActivityRequest $request, Activity $activity, ActivityRecorder $recorder): RedirectResponse
    {
        $recorder->save($activity, $request->validated(), $request->user());

        return to_route('activities.index')->with('saved', 'The activity was saved.');
    }

    private function form(User $viewer, ?Activity $activity): Response
    {
        return Inertia::render('activities/form', [
            'activity' => $activity === null ? null : [
                'uuid' => $activity->uuid,
                'type' => $activity->is_opponent ? 'opponent' : 'ours',
                'held_on' => $activity->held_on->toDateString(),
                'description' => $activity->description,
                'municipality_id' => $activity->barangay->municipality_id,
                'barangay_id' => $activity->barangay_id,
                'person_in_charge' => $activity->person_in_charge,
                'attendees' => $activity->attendees,
            ],
            'municipalities' => Municipality::query()->withBarangaysFor($viewer)->get(['id', 'name'])->toArray(),
        ]);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function municipalitiesWithActivities(User $viewer): array
    {
        $barangays = Activity::query()->withinAreaOf($viewer)->select('barangay_id');

        return Municipality::query()
            ->whereIn('id', Barangay::query()->whereIn('id', $barangays)->select('municipality_id'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->toArray();
    }
}
