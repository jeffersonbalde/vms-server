<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Services\AffiliationLevels;
use App\Services\VisitLog;
use App\Services\VoterRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Everything a president's phone keeps so the app works without a signal:
 * their purok, each record in it, and the lists the forms offer.
 */
class SnapshotController extends Controller
{
    public function __invoke(Request $request, VoterRecord $records, AffiliationLevels $levels, VisitLog $visits): JsonResponse
    {
        $user = $request->user();
        $people = Person::query()
            ->with('barangay.municipality')
            ->withinAreaOf($user)
            ->where('is_placeholder', false)
            ->orderBy('id')
            ->get();
        $households = $records->householdsOf($people->modelKeys(), $user);
        $trails = $visits->trails($people);

        return response()->json([
            'data' => [
                'userId' => $user->id,
                'name' => $user->name,
                'area' => [
                    'purok' => $user->purok,
                    'barangay' => $user->barangay?->name,
                    'municipality' => $user->barangay?->municipality->name,
                ],
                'choices' => [
                    ...Arr::only($records->editChoices($user), ['incomeLevels', 'educationLevels', 'programs', 'sectors']),
                    'levels' => $levels->all(),
                    ...$records->visitChoices(),
                ],
                'records' => $people->map(function (Person $person) use ($records, $households, $trails): array {
                    $details = $records->details($person);

                    return [
                        'record' => ['id' => $person->id, ...Arr::except($details, ['form'])],
                        'household' => $households[$person->id],
                        'trail' => $trails[$person->id],
                        'form' => Arr::except($details['form'], ['municipality_id', 'barangay_id', 'purok']),
                    ];
                })->all(),
            ],
        ]);
    }
}
