<?php

namespace App\Http\Controllers;

use App\Enums\Concern;
use App\Http\Requests\RecordVisitRequest;
use App\Models\Person;
use App\Services\VisitLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Visits and needs written down from a person's record on the website.
 */
class VoterVisitController extends Controller
{
    public function store(RecordVisitRequest $request, Person $person, VisitLog $log): RedirectResponse
    {
        abort_unless($person->isVoter(), 422, 'Only voters can be visited.');

        $log->record($person, $request->user(), $request->validated());

        return back();
    }

    public function resolve(Request $request, Person $person, string $concern, VisitLog $log): RedirectResponse
    {
        $log->resolve($person, Concern::tryFrom($concern) ?? abort(404), $request->user());

        return back();
    }
}
