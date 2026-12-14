<?php

use App\Enums\Affiliation;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Person;
use App\Models\Setting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The names on the current page of the Master List, in order.
 *
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function listedNames(array $query = []): array
{
    $response = test()->actingAs(User::factory()->create())->get(route('voters.index', $query))->assertOk();

    return array_column($response->viewData('page')['props']['voters']['rows'], 'name');
}

function person(string $lastName, array $attributes = []): Person
{
    return Person::factory()->create(['first_name' => 'Ana', 'last_name' => $lastName, ...$attributes]);
}

it('sends guests to the login page', function () {
    $this->get(route('voters.index'))->assertRedirect(route('login'));
    $this->post(route('voters.copy'))->assertRedirect(route('login'));
});

it('lists recorded people with their place and affiliation', function () {
    $barangay = Barangay::factory()->create(['name' => 'Poblacion']);
    $reyes = person('Reyes', [
        'middle_name' => 'Cruz',
        'barangay_id' => $barangay->id,
        'recorded_age' => 40,
        'affiliation' => Affiliation::Neutral,
        'visited_at' => now(),
    ]);
    person('Hidden')->forceFill(['is_placeholder' => true])->save();
    person('Removed')->delete();

    $this->actingAs(User::factory()->create())
        ->get(route('voters.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('voters/index')
            ->where('voters.total', 1)
            ->where('voters.rows.0', [
                'id' => $reyes->id,
                'uuid' => $reyes->uuid,
                'name' => 'Reyes, Ana C.',
                'contact' => null,
                'age' => 40,
                'barangay' => 'Poblacion',
                'municipality' => $barangay->municipality->name,
                'affiliation' => Affiliation::Neutral->value,
                'isVoter' => true,
                'status' => null,
                'visited' => true,
                'sectors' => [],
            ]));
});

it('searches every word against the name and the phone number', function () {
    person('Reyes', ['first_name' => 'Maria', 'contact_number' => '09170000001']);
    person('Reyes', ['first_name' => 'Jose', 'contact_number' => '09180000002']);
    person('Santos', ['first_name' => 'Maria', 'contact_number' => '09190000003']);

    expect(listedNames(['q' => 'reyes, maria']))->toBe(['Reyes, Maria'])
        ->and(listedNames(['q' => '0919']))->toBe(['Santos, Maria']);
});

it('narrows by municipality, barangay and purok', function () {
    $barangay = Barangay::factory()->create();
    $neighbor = Barangay::factory()->create(['municipality_id' => $barangay->municipality_id]);
    person('Abad', ['barangay_id' => $barangay->id, 'purok' => 1]);
    person('Bello', ['barangay_id' => $barangay->id, 'purok' => 2]);
    person('Cruz', ['barangay_id' => $neighbor->id, 'purok' => 1]);
    person('Diaz');

    expect(listedNames(['municipality' => $barangay->municipality_id]))->toBe(['Abad, Ana', 'Bello, Ana', 'Cruz, Ana'])
        ->and(listedNames(['barangay' => $barangay->id]))->toBe(['Abad, Ana', 'Bello, Ana'])
        ->and(listedNames(['barangay' => $barangay->id, 'purok' => 2]))->toBe(['Bello, Ana']);
});

it('separates visited voters from those still for visit', function () {
    person('Visited', ['visited_at' => now()]);
    person('Waiting');
    Person::factory()->minor()->create();

    expect(listedNames(['visit' => '1']))->toBe(['Visited, Ana'])
        ->and(listedNames(['visit' => '0']))->toBe(['Waiting, Ana']);
});

it('keeps counting every level while one level is selected', function () {
    person('Abad', ['affiliation' => Affiliation::GroupOneFirm]);
    person('Bello', ['affiliation' => Affiliation::GroupTwoFirm]);
    person('Cruz', ['affiliation' => Affiliation::GroupTwoFirm]);
    Person::factory()->minor()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('voters.index', ['level' => Affiliation::GroupOneFirm->value]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('voters.total', 1)
            ->where('counts', ['all' => 3, 'levels' => [1, 0, 0, 0, 2]]));
});

it('names the levels after the groups saved in settings', function () {
    Setting::query()->create(['key' => 'groups', 'value' => [
        ['name' => 'Blue', 'color' => '#1d4ed8'],
        ['name' => 'Green', 'color' => '#15803d'],
    ]]);

    $this->actingAs(User::factory()->create())
        ->get(route('voters.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('levels.0.label', 'Blue Advocate')
            ->where('levels.3.label', 'Green Supporter')
            ->where('levels.3.color', '#15803d'));
});

it('sorts by age whether it comes from a birthdate or was recorded', function () {
    person('Middle', ['recorded_age' => 40]);
    person('Oldest', ['birthdate' => now()->subYears(70), 'recorded_age' => null]);
    person('Youngest', ['recorded_age' => 20]);

    expect(listedNames(['sort' => 'age', 'direction' => 'desc']))->toBe(['Oldest, Ana', 'Middle, Ana', 'Youngest, Ana']);
});

it('splits the list into pages and stays within them', function () {
    Person::factory()->count(14)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('voters.index', ['per_page' => 12, 'page' => 9]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.page', 2)
            ->where('voters.from', 13)
            ->where('voters.to', 14)
            ->where('voters.lastPage', 2)
            ->has('voters.rows', 2));

    expect(listedNames(['per_page' => 'all']))->toHaveCount(14);
});

it('rejects filters it does not know', function (string $field, string $value) {
    $this->actingAs(User::factory()->create())
        ->get(route('voters.index', [$field => $value]))
        ->assertSessionHasErrors($field);
})->with([
    'an unlisted sort column' => ['sort', 'password'],
    'an unlisted page size' => ['per_page', '100000'],
    'a level outside the scale' => ['level', '5'],
]);

it('copies the filtered list and records who took it', function () {
    $user = User::factory()->create();
    person('Reyes', ['first_name' => 'Maria', 'contact_number' => '+639170000001', 'affiliation' => Affiliation::Neutral]);
    person('Santos');

    $response = $this->actingAs($user)->postJson(route('voters.copy'), ['q' => 'reyes']);

    $response->assertOk()
        ->assertJsonPath('truncated', false)
        ->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.1', 'Reyes, Maria')
        ->assertJsonPath('rows.0.2', "'+639170000001")
        ->assertJsonPath('rows.0.7', 'Neutral')
        ->assertJsonPath('rows.0.8', 'For visit');

    expect(ActivityLog::query()->sole())
        ->user_id->toBe($user->id)
        ->description->toBe('Copied 1 rows of the Master List');
});
