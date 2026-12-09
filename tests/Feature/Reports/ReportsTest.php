<?php

use App\Enums\Affiliation;
use App\Enums\Education;
use App\Enums\IncomeLevel;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->town = Municipality::factory()->create(['name' => 'Aurora', 'district' => 1, 'population' => 900, 'registered_voters' => 600]);
    $this->city = Municipality::factory()->create(['name' => 'Bayog', 'district' => 2, 'population' => 500, 'registered_voters' => 300]);
    $this->home = Barangay::factory()->create(['municipality_id' => $this->town->id, 'name' => 'Alegria']);
    $this->far = Barangay::factory()->create(['municipality_id' => $this->city->id, 'name' => 'Baking']);

    Person::factory()->female()->create([
        'first_name' => 'Ana',
        'middle_name' => 'Reyes',
        'last_name' => 'Abad',
        'recorded_age' => 40,
        'contact_number' => '+639171234567',
        'barangay_id' => $this->home->id,
        'purok' => 1,
        'income_level' => IncomeLevel::Low,
        'education' => Education::College,
        'government_program' => 1,
        'affiliation' => Affiliation::GroupOneFirm,
        'uses_social_media' => true,
        'visited_at' => now(),
    ]);
    Person::factory()->male()->create([
        'first_name' => 'Ben',
        'middle_name' => null,
        'last_name' => 'Cruz',
        'barangay_id' => $this->home->id,
        'purok' => 2,
        'government_program' => null,
        'affiliation' => null,
    ]);
    Person::factory()->create(['barangay_id' => $this->far->id, 'government_program' => 0, 'affiliation' => Affiliation::GroupTwoFirm]);

    // None of these count as voters.
    Person::factory()->minor()->create(['barangay_id' => $this->home->id]);
    Person::factory()->deceased()->create(['barangay_id' => $this->home->id]);
    Person::factory()->create(['barangay_id' => $this->home->id])->forceFill(['is_placeholder' => true])->save();
});

/**
 * The preview of one report as an account sees it.
 *
 * @param  array<string, mixed>  $query
 * @return array{header: list<string>, rows: list<list<mixed>>, total: int}
 */
function previewOf(User $user, array $query = []): array
{
    return test()->actingAs($user)->get(route('reports.index', $query))->assertOk()->viewData('page')['props']['preview'];
}

it('sends guests to the login page', function () {
    $this->get(route('reports.index'))->assertRedirect(route('login'));
    $this->post(route('reports.copy'))->assertRedirect(route('login'));
});

it('opens on the voter list with every detail of each voter', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('reports.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('reports/index')
            ->where('filters.report', 'voters')
            ->has('reports', 6)
            ->where('preview.total', 3)
            ->where('preview.rows.0', ['Abad, Ana R.', 'F', 40, '+639171234567', '1', 'Alegria', 'Aurora', 'Low', 'College', 'Active', '4Ps', 'Red Advocate', 'Yes', 'Visited'])
            ->where('preview.rows.1.10', null)
            ->where('preview.rows.1.11', null)
            ->where('preview.rows.1.13', 'For visit'));
});

it('previews only the first rows of a long report', function () {
    Person::factory()->count(12)->create(['barangay_id' => $this->home->id]);

    $preview = previewOf(User::factory()->create());

    expect($preview['rows'])->toHaveCount(10)
        ->and($preview['total'])->toBe(15);
});

it('counts every barangay', function (string $report, array $header, array $first) {
    $preview = previewOf(User::factory()->create(), ['report' => $report]);

    expect($preview['header'])->toBe(['Barangay', 'City or municipality', 'Voters', ...$header])
        ->and($preview['rows'][0])->toBe(['Alegria', 'Aurora', 2, ...$first])
        ->and($preview['total'])->toBe(2);
})->with([
    // A voter with no group recorded counts as neutral.
    'by group' => ['groups', ['Red Advocate', 'Red Supporter', 'Neutral', 'Orange Supporter', 'Orange Advocate'], [1, 0, 1, 0, 0]],
    'by visit' => ['visits', ['Visited', 'For visit'], [1, 1]],
    'by program' => ['programs', ['None', '4Ps', 'AKAP', 'TUPAD', 'AICS', 'Not recorded'], [0, 1, 0, 0, 0, 1]],
]);

it('narrows a report to the chosen place', function () {
    $admin = User::factory()->create();

    expect(previewOf($admin, ['municipality' => $this->city->id])['total'])->toBe(1)
        ->and(previewOf($admin, ['report' => 'visits', 'barangay' => $this->home->id])['rows'])->toBe([['Alegria', 'Aurora', 2, 1, 1]])
        ->and(previewOf($admin, ['report' => 'programs', 'municipality' => $this->city->id])['header'])->not->toContain('Not recorded');
});

it('shows the official figures beside the voters on record', function () {
    $admin = User::factory()->create();

    // The official figures cannot be narrowed, whatever the address asks for.
    expect(previewOf($admin, ['report' => 'profile', 'municipality' => $this->city->id])['rows'])->toBe([
        ['Aurora', 1, 1, 900, 600, 2],
        ['Bayog', 2, 1, 500, 300, 1],
    ])->and(previewOf($admin, ['report' => 'districts'])['rows'])->toBe([
        ['District 1', 1, 1, 600, 2],
        ['District 2', 1, 1, 300, 1],
    ]);
});

it('keeps every report inside the assigned area', function () {
    $president = User::factory()->purokPresident($this->home, 1)->create();

    expect(previewOf($president)['total'])->toBe(1)
        ->and(previewOf($president, ['municipality' => $this->city->id])['total'])->toBe(0)
        ->and(previewOf($president, ['report' => 'visits'])['rows'])->toBe([['Alegria', 'Aurora', 1, 1, 0]])
        ->and(previewOf(User::factory()->districtCoordinator(2)->create(), ['report' => 'districts'])['rows'])->toBe([['District 2', 1, 1, 300, 1]])
        ->and($this->actingAs($president)->postJson(route('reports.copy'))->json('rows'))->toHaveCount(1);
});

it('offers the official figures only to accounts that cover whole municipalities', function () {
    $offered = fn (User $user): array => array_column(
        $this->actingAs($user)->get(route('reports.index'))->viewData('page')['props']['reports'],
        'value',
    );
    $president = User::factory()->purokPresident($this->home, 1)->create();

    expect($offered($president))->toBe(['voters', 'groups', 'visits', 'programs'])
        ->and($offered(User::factory()->municipalCoordinator($this->town)->create()))->toBe(['voters', 'groups', 'visits', 'programs', 'profile'])
        ->and($offered(User::factory()->districtCoordinator(1)->create()))->toHaveCount(6);

    $this->actingAs($president)->getJson(route('reports.index', ['report' => 'profile']))->assertJsonValidationErrorFor('report');
    $this->postJson(route('reports.copy'), ['report' => 'districts'])->assertJsonValidationErrorFor('report');

    expect(ActivityLog::query()->count())->toBe(0);
});

it('copies the whole report, safe for a spreadsheet, and records it', function () {
    $admin = User::factory()->create();
    Person::factory()->count(12)->create(['barangay_id' => $this->far->id, 'first_name' => '=SUM(A1)', 'last_name' => null, 'middle_name' => null]);

    $response = $this->actingAs($admin)->postJson(route('reports.copy'), ['report' => 'voters'])->assertOk();

    expect($response->json('rows'))->toHaveCount(15)
        ->and($response->json('truncated'))->toBeFalse()
        ->and($response->json('header.0'))->toBe('Name')
        ->and($response->json('rows.0.3'))->toBe("'+639171234567")
        ->and(array_column($response->json('rows'), 0))->toContain("'=SUM(A1)")
        ->and(ActivityLog::query()->sole())
        ->description->toBe('Copied 15 rows of the Voter list report')
        ->user_id->toBe($admin->id);
});
