<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ResidentResource;
use App\Models\Person;
use App\Services\AffiliationLevels;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The home screen of the app: the purok the signed-in president looks after.
 */
class PurokController extends Controller
{
    public function show(Request $request, AffiliationLevels $levels): JsonResponse
    {
        $user = $request->user();
        $people = Person::query()
            ->withinAreaOf($user)
            ->where('is_placeholder', false)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->get();

        $voters = $people->filter->isVoter();
        $visited = $voters->whereNotNull('visited_at')->count();

        return response()->json([
            'data' => [
                'user' => ['name' => $user->name],
                'area' => [
                    'purok' => $user->purok,
                    'barangay' => $user->barangay?->name,
                    'municipality' => $user->barangay?->municipality->name,
                ],
                'totals' => ['voters' => $voters->count(), 'visited' => $visited, 'forVisit' => $voters->count() - $visited],
                'levels' => $levels->all(),
                'people' => ResidentResource::collection($people)->resolve($request),
            ],
        ]);
    }
}
