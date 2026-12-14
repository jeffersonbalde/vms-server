<?php

namespace App\Http\Controllers;

use App\Models\Municipality;
use App\Models\Person;
use App\Services\AffiliationLevels;
use App\Services\DuplicateFinder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * People who may be on the list twice, to be checked one group at a time.
 */
class DuplicateController extends Controller
{
    public function index(Request $request, DuplicateFinder $finder, AffiliationLevels $levels): Response
    {
        $input = $request->validate([
            'municipality' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $municipality = isset($input['municipality']) ? (int) $input['municipality'] : null;

        return Inertia::render('duplicates/index', [
            'filters' => ['municipality' => $municipality],
            'municipalities' => Municipality::query()->withinAreaOf($request->user())->orderBy('name')->get(['id', 'name'])->toArray(),
            'levels' => $levels->all(),
            ...$finder->page($municipality, (int) ($input['page'] ?? 1)),
            'canRemove' => Gate::allows('manage-settings'),
            'saved' => $request->session()->get('saved'),
        ]);
    }

    /**
     * The people of one group are different people.
     */
    public function dismiss(Request $request, DuplicateFinder $finder): RedirectResponse
    {
        $input = $request->validate([
            'people' => ['required', 'array', 'min:2', 'max:20'],
            'people.*' => ['required', 'uuid'],
        ]);

        $finder->dismiss($input['people'], $request->user());

        return back()->with('saved', 'Marked as different people.');
    }

    /**
     * Takes one record off the list. Only an administrator can, and never a
     * record that is part of a family.
     */
    public function destroy(Request $request, Person $person, DuplicateFinder $finder): RedirectResponse
    {
        Gate::authorize('manage-settings');
        abort_if($person->is_placeholder, 404);

        if ($finder->isLinked($person)) {
            throw ValidationException::withMessages(['person' => 'This person is part of a family. Remove the family links on the record first.']);
        }

        $finder->remove($person, $request->user());

        return back()->with('saved', 'Removed from the list.');
    }
}
