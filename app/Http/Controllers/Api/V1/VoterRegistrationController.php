<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\InvalidHouseholdLink;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RegisterVoterRequest;
use App\Http\Resources\ResidentResource;
use App\Http\Resources\VoterResource;
use App\Models\Person;
use App\Services\AffiliationLevels;
use App\Services\VoterRecord;
use App\Services\VoterRegistrar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * The Register voter steps of the app.
 */
class VoterRegistrationController extends Controller
{
    /** The lists offered while a new person is being filled in. */
    public function create(Request $request, AffiliationLevels $levels, VoterRecord $record): JsonResponse
    {
        return response()->json([
            'data' => [
                ...Arr::only($record->editChoices($request->user()), ['incomeLevels', 'educationLevels', 'programs']),
                'levels' => $levels->all(),
            ],
        ]);
    }

    /** People of the purok already listed under the name being registered. */
    public function duplicates(Request $request, VoterRegistrar $registrar): AnonymousResourceCollection
    {
        $input = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'except' => ['nullable', 'uuid'],
        ]);

        return ResidentResource::collection($registrar->possibleDuplicates(
            $request->user(),
            $input['first_name'],
            $input['middle_name'] ?? null,
            $input['last_name'],
            isset($input['except']) ? Person::query()->where('uuid', $input['except'])->first() : null,
        ));
    }

    public function store(RegisterVoterRequest $request, VoterRegistrar $registrar): VoterResource
    {
        if ($saved = $request->alreadySaved()) {
            return new VoterResource($saved);
        }

        try {
            $person = $registrar->register($request->validated(), $request->user());
        } catch (InvalidHouseholdLink $exception) {
            throw ValidationException::withMessages(['relation' => $exception->getMessage()]);
        }

        return new VoterResource($person->refresh());
    }
}
