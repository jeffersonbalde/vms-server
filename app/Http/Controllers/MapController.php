<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardRequest;
use App\Services\AffiliationLevels;
use App\Services\DashboardSummary;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The areas one level below the chosen one, each shaded by where the voters
 * stand or by how many are still to be visited.
 */
class MapController extends Controller
{
    public function show(DashboardRequest $request, DashboardSummary $summary, AffiliationLevels $levels): Response
    {
        $filters = $request->filters();

        return Inertia::render('map', [
            'filters' => $filters,
            'levels' => $levels->all(),
            'groups' => $levels->groups(),
            'area' => $summary->area($filters),
            'trail' => $summary->trail($filters),
            'tiles' => $summary->children($filters),
        ]);
    }
}
