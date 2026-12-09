<?php

namespace App\Http\Controllers;

use App\Enums\Relation;
use App\Exceptions\InvalidHouseholdLink;
use App\Models\Person;
use App\Services\VoterEditor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Family connections between people who are already on the list.
 */
class VoterLinkController extends Controller
{
    private const SUGGESTIONS = 8;

    /**
     * People who could be added as the chosen relative, nearest address first.
     */
    public function index(Request $request, Person $person): JsonResponse
    {
        abort_if($person->is_placeholder, 404);

        $input = $request->validate([
            'relation' => ['required', Rule::enum(Relation::class)],
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);
        $sex = Relation::from($input['relation'])->requiredSex();

        $people = Person::query()
            ->with('barangay:id,name')
            ->withinAreaOf($request->user())
            ->where('is_placeholder', false)
            ->whereKeyNot($person->id)
            ->when($sex, fn ($query) => $query->where('sex', $sex))
            ->matchingWords($input['q'])
            ->orderByRaw('case when barangay_id = ? then 0 else 1 end', [$person->barangay_id])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(self::SUGGESTIONS)
            ->get();

        return response()->json([
            'people' => $people->map(fn (Person $match): array => [
                'uuid' => $match->uuid,
                'name' => $match->full_name,
                'age' => $match->age,
                'barangay' => $match->barangay->name,
                'purok' => $match->purok,
                'affiliation' => $match->isVoter() ? $match->affiliation?->value : null,
            ]),
        ]);
    }

    public function store(Request $request, Person $person, VoterEditor $editor): RedirectResponse
    {
        abort_if($person->is_placeholder, 404);

        $input = $request->validate([
            'relative' => ['required', 'uuid', Rule::exists('people', 'uuid')->where(fn ($query) => $query->where('is_placeholder', false)->whereNull('deleted_at'))],
            'relation' => ['required', Rule::enum(Relation::class)],
            'also_child_of_spouse' => ['required', 'boolean'],
        ]);

        $relative = Person::query()->where('uuid', $input['relative'])->firstOrFail();
        Gate::authorize('access-person', $relative);

        $this->change(fn () => $editor->link(
            $person,
            $relative,
            Relation::from($input['relation']),
            $request->boolean('also_child_of_spouse'),
            $request->user(),
        ));

        return back();
    }

    public function destroy(Request $request, Person $person, Person $relative, VoterEditor $editor): RedirectResponse
    {
        abort_if($person->is_placeholder || $relative->is_placeholder, 404);
        Gate::authorize('access-person', $relative);

        $this->change(fn () => $editor->unlink($person, $relative, $request->user()));

        return back();
    }

    /**
     * Show a refused connection as a message beside the household.
     *
     * @throws ValidationException
     */
    private function change(callable $change): void
    {
        try {
            $change();
        } catch (InvalidHouseholdLink $exception) {
            throw ValidationException::withMessages(['link' => $exception->getMessage()]);
        }
    }
}
