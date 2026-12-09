<?php

namespace App\Http\Controllers\Settings;

use App\Enums\Affiliation;
use App\Enums\GroupColor;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateColorGroupsRequest;
use App\Services\AffiliationLevels;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ColorGroupController extends Controller
{
    public function edit(AffiliationLevels $levels): Response
    {
        $voters = $levels->voterCounts();

        return Inertia::render('settings/groups', [
            'groups' => array_map(fn (array $group): array => [...$group, 'voters' => $voters[$group['slot']] ?? 0], $levels->choices()),
            'palette' => array_map(
                fn (GroupColor $color): array => ['value' => $color->value, 'name' => $color->label(), 'hex' => $color->hex()],
                GroupColor::cases(),
            ),
            'neutral' => $levels->neutral(),
            'nameLimit' => UpdateColorGroupsRequest::NAME_LIMIT,
            'minGroups' => AffiliationLevels::MIN_GROUPS,
            'maxGroups' => Affiliation::MAX_GROUPS,
        ]);
    }

    public function update(UpdateColorGroupsRequest $request, AffiliationLevels $levels): RedirectResponse
    {
        $levels->save($request->groups(), $request->moves(), $request->user());

        return back();
    }
}
