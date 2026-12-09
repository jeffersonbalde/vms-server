<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\EditVoterRequest;
use App\Http\Resources\VoterFormResource;
use App\Http\Resources\VoterResource;
use App\Models\Person;
use App\Services\VoterEditor;
use Illuminate\Http\Request;

/**
 * One person's record as the app shows it, and what can be done from it.
 */
class VoterController extends Controller
{
    public function show(Person $person): VoterResource
    {
        abort_if($person->is_placeholder, 404);

        return new VoterResource($person);
    }

    public function edit(Person $person): VoterFormResource
    {
        abort_if($person->is_placeholder, 404);

        return new VoterFormResource($person);
    }

    public function update(EditVoterRequest $request, Person $person, VoterEditor $editor): VoterResource
    {
        abort_if($person->is_placeholder, 404);

        $editor->update($person, $request->validated(), $request->user());

        return new VoterResource($person->refresh());
    }

    public function updateVisit(Request $request, Person $person, VoterEditor $editor): VoterResource
    {
        $request->validate(['visited' => ['required', 'boolean'], 'at' => ['sometimes', 'nullable', 'date']]);
        abort_unless($person->isVoter(), 422, 'Only voters can be marked as visited.');

        // A visit recorded without a signal keeps its own time, but a phone
        // with its clock ahead cannot place it in the future.
        $at = $request->date('at')?->setTimezone(config('app.timezone'))->min(now());

        $editor->markVisited($person, $request->boolean('visited'), $request->user(), $at);

        return new VoterResource($person);
    }
}
