<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardRequest;
use App\Services\AffiliationLevels;
use App\Services\DashboardSummary;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function show(DashboardRequest $request, DashboardSummary $summary, AffiliationLevels $levels): Response
    {
        $filters = $request->filters();

        return Inertia::render('dashboard', [
            'filters' => $filters,
            'levels' => $levels->all(),
            'groups' => $levels->groups(),
            'area' => $summary->area($filters),
            'ladder' => $summary->ladder($filters),
            'details' => Inertia::defer(fn (): array => $summary->details($filters)),
        ]);
    }
}
