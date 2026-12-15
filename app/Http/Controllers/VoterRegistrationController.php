<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidHouseholdLink;
use App\Http\Requests\StoreVoterRequest;
use App\Models\Person;
use App\Services\AffiliationLevels;
use App\Services\VoterRecord;
use App\Services\VoterRegistrar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Add voter page and the lookups it makes while being filled in.
 */
class VoterRegistrationController extends Controller
{
    private const SUGGESTIONS = 8;

    public function create(Request $request, AffiliationLevels $levels, VoterRecord $record): Response
    {
        return Inertia::render('voters/create', [
            'levels' => $levels->all(),
            'choices' => $record->editChoices($request->user()),
            'saved' => $request->session()->get('saved'),
        ]);
    }

    public function store(StoreVoterRequest $request, VoterRegistrar $registrar): RedirectResponse
    {
        try {
            $person = $registrar->register($request->validated(), $request->user());
        } catch (InvalidHouseholdLink $exception) {
            throw ValidationException::withMessages(['relation' => $exception->getMessage()]);
        }

        $saved = ['uuid' => $person->uuid, 'name' => $person->full_name];

        return $request->boolean('another')
            ? to_route('voters.create')->with('saved', $saved)
            : to_route('voters.show', $person->uuid)->with('saved', $saved);
    }

    /**
     * People already listed under the name being typed.
     */
    public function duplicates(Request $request, VoterRegistrar $registrar): JsonResponse
    {
        $input = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'except' => ['nullable', 'uuid'],
        ]);

        $people = $registrar->possibleDuplicates(
            $request->user(),
            $input['first_name'],
            $input['middle_name'] ?? null,
            $input['last_name'],
            isset($input['except']) ? Person::query()->where('uuid', $input['except'])->first() : null,
        );

        return response()->json([
            'people' => $people->map(fn (Person $match): array => [
                'uuid' => $match->uuid,
                'name' => $match->full_name,
                'age' => $match->age,
                'barangay' => $match->barangay->name,
                'municipality' => $match->barangay->municipality->name,
            ]),
        ]);
    }

    /**
     * People of one barangay whose household the new person could join, the
     * same purok first.
     */
    public function residents(Request $request): JsonResponse
    {
        $input = $request->validate([
            'barangay_id' => ['required', 'integer'],
            'purok' => ['nullable', 'string', 'max:30'],
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $people = Person::query()
            ->with('spouse')
            ->withinAreaOf($request->user())
            ->where('is_placeholder', false)
            ->where('barangay_id', $input['barangay_id'])
            ->matchingWords($input['q'])
            ->orderByRaw('case when purok = ? then 0 else 1 end', [$input['purok'] ?? ''])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(self::SUGGESTIONS)
            ->get();

        return response()->json([
            'people' => $people->map(fn (Person $match): array => [
                'uuid' => $match->uuid,
                'name' => $match->full_name,
                'age' => $match->age,
                'purok' => $match->purok,
                'affiliation' => $match->isVoter() ? $match->affiliation?->value : null,
                'spouseName' => $match->spouse?->full_name,
            ]),
        ]);
    }

    /**
     * Who is already in the household of the chosen person.
     */
    public function household(Request $request, Person $person, VoterRecord $record): JsonResponse
    {
        abort_if($person->is_placeholder, 404);

        return response()->json(['members' => $record->household($person, $request->user())]);
    }
}
