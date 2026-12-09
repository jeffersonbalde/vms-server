<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\DashboardRequest;
use App\Services\AffiliationLevels;
use App\Services\DashboardSummary;
use Illuminate\Http\JsonResponse;

/**
 * The website's dashboard numbers, for reading in the app.
 */
class DashboardController extends Controller
{
    public function __invoke(DashboardRequest $request, DashboardSummary $summary, AffiliationLevels $levels): JsonResponse
    {
        $filters = $request->filters();

        return response()->json(['data' => [
            'filters' => $filters,
            'levels' => $levels->all(),
            'groups' => $levels->groups(),
            'ladder' => $summary->ladder($filters),
            ...$summary->monitoring($filters),
        ]]);
    }
}
