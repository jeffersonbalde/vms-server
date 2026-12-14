<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Concern;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordVisitRequest;
use App\Http\Resources\VoterResource;
use App\Models\Person;
use App\Services\VisitLog;
use Illuminate\Http\Request;

/**
 * Visits and needs written down from the app. A visit may arrive more than
 * once, because a phone sends it again when it never heard the answer.
 */
class VisitController extends Controller
{
    public function store(RecordVisitRequest $request, Person $person, VisitLog $log): VoterResource
    {
        abort_if($person->is_placeholder, 404);
        abort_unless($person->isVoter(), 422, 'Only voters can be visited.');

        $log->record($person, $request->user(), $request->validated());

        return new VoterResource($person->refresh());
    }

    public function resolve(Request $request, Person $person, string $concern, VisitLog $log): VoterResource
    {
        abort_if($person->is_placeholder, 404);

        $log->resolve($person, Concern::tryFrom($concern) ?? abort(404), $request->user());

        return new VoterResource($person->refresh());
    }
}
