<?php

use App\Enums\Affiliation;
use App\Enums\Relation;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\User;
use App\Services\HouseholdLinker;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->town = Municipality::factory()->create(['district' => 1]);
    $this->home = Barangay::factory()->create(['municipality_id' => $this->town->id, 'name' => 'Alegria']);
    $this->nextDoor = Barangay::factory()->create(['municipality_id' => $this->town->id]);
    $this->farAway = Barangay::factory()->create(['municipality_id' => Municipality::factory()->create(['district' => 2])->id]);

    $live = fn (string $lastName, Barangay $barangay, int $purok): Person => Person::factory()->male()->create([
        'first_name' => 'Ramon',
        'middle_name' => null,
        'last_name' => $lastName,
        'barangay_id' => $barangay->id,
        'purok' => $purok,
        'affiliation' => Affiliation::Neutral,
    ]);

    $this->own = $live('Abad', $this->home, 1);
    $this->otherPurok = $live('Bello', $this->home, 2);
    $this->otherBarangay = $live('Cruz', $this->nextDoor, 1);
    $this->otherDistrict = $live('Diaz', $this->farAway, 1);
    $this->president = User::factory()->purokPresident($this->home, 1)->create();
});

/**
 * Last names on the Master List as one account sees it.
 *
 * @return list<string>
 */
function namesSeenBy(User $user): array
{
    $response = test()->actingAs($user)->get(route('voters.index'))->assertOk();

    return array_map(
        fn (array $row): string => explode(',', $row['name'])[0],
        $response->viewData('page')['props']['voters']['rows'],
    );
}

it('shows each role only the people of its area', function () {
    expect(namesSeenBy($this->president))->toBe(['Abad'])
        ->and(namesSeenBy(User::factory()->barangayCoordinator($this->home)->create()))->toBe(['Abad', 'Bello'])
        ->and(namesSeenBy(User::factory()->municipalCoordinator($this->town)->create()))->toBe(['Abad', 'Bello', 'Cruz'])
        ->and(namesSeenBy(User::factory()->districtCoordinator(2)->create()))->toBe(['Diaz'])
        ->and(namesSeenBy(User::factory()->provincialCoordinator()->create()))->toBe(['Abad', 'Bello', 'Cruz', 'Diaz'])
        ->and(namesSeenBy(User::factory()->administrator()->create()))->toBe(['Abad', 'Bello', 'Cruz', 'Diaz']);
});

it('shows nothing to an account without a complete assignment', function (array $attributes) {
    Person::factory()->create(['barangay_id' => $this->home->id, 'purok' => null]);

    expect(namesSeenBy(User::factory()->create($attributes)))->toBe([]);
})->with([
    'no role' => [['role' => null]],
    'a district coordinator without a district' => [['role' => 'district_coordinator']],
    'a municipal coordinator without a municipality' => [['role' => 'municipal_coordinator']],
    'a purok president without a barangay' => [['role' => 'purok_president', 'purok' => 1]],
]);

it('shows nothing to a purok president without a purok', function () {
    Person::factory()->create(['barangay_id' => $this->home->id, 'purok' => null]);

    expect(namesSeenBy(User::factory()->purokPresident($this->home, 1)->create(['purok' => null])))->toBe([]);
});

it('refuses to open or change a record outside the area', function () {
    $outsider = $this->otherPurok;
    $this->actingAs($this->president);

    $this->get(route('voters.show', $outsider->uuid))->assertForbidden();
    $this->get(route('households.show', $outsider->uuid))->assertForbidden();
    $this->getJson(route('voters.household', $outsider->uuid))->assertForbidden();
    $this->getJson(route('voters.relatives', [$outsider->uuid, 'relation' => 'brother', 'q' => 'Ramon']))->assertForbidden();
    $this->put(route('voters.update', $outsider->uuid), [])->assertForbidden();
    $this->post(route('voters.visit', $outsider->uuid), ['visited' => true])->assertForbidden();
    $this->post(route('voters.links.store', $outsider->uuid), [])->assertForbidden();
    $this->post(route('voters.links.store', $this->own->uuid), [
        'relative' => $outsider->uuid,
        'relation' => Relation::Brother->value,
        'also_child_of_spouse' => false,
    ])->assertForbidden();
    $this->delete(route('voters.links.destroy', [$this->own->uuid, $outsider->uuid]))->assertForbidden();
    $this->get(route('voters.show', $this->own->uuid))->assertOk();

    expect($outsider->refresh())->visited_at->toBeNull()->household_id->toBeNull();
});

it('shows only the family connection of a relative outside the area', function () {
    $this->otherPurok->update(['affiliation' => Affiliation::GroupOneFirm, 'visited_at' => now()]);
    app(HouseholdLinker::class)->link($this->own, $this->otherPurok, Relation::Brother);

    $members = $this->actingAs($this->president)
        ->getJson(route('voters.household', $this->own->uuid))
        ->json('members');

    expect(collect($members)->firstWhere('uuid', $this->otherPurok->uuid))
        ->toMatchArray(['name' => 'Ramon Bello', 'outside' => true, 'affiliation' => null, 'visited' => false, 'status' => 'Outside your area'])
        ->and(collect($members)->firstWhere('uuid', $this->own->uuid))
        ->toMatchArray(['outside' => false, 'affiliation' => Affiliation::Neutral->value]);
});

it('limits the household list and both copies to the area', function () {
    app(HouseholdLinker::class)->link($this->own, $this->otherPurok, Relation::Brother);
    app(HouseholdLinker::class)->link($this->otherBarangay, $this->otherDistrict, Relation::Brother);

    $this->actingAs($this->president)
        ->get(route('households.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary', ['households' => 1, 'voters' => 1, 'toVisit' => 1])
            ->where('households.rows.0.main', 'Ramon Abad')
            ->where('options.puroks', ['1']));

    expect($this->postJson(route('households.copy'))->json('rows'))->toHaveCount(1)
        ->and($this->postJson(route('voters.copy'))->json('rows'))->toHaveCount(1);
});

it('keeps the dashboard on the assigned area whatever the address asks for', function () {
    $this->actingAs($this->president)
        ->get(route('dashboard', ['barangay' => $this->farAway->id, 'district' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.barangay', $this->home->id)
            ->where('filters.municipality', $this->town->id)
            ->where('filters.district', 1)
            ->where('filters.purok', '1')
            ->where('area.name', 'Purok 1, Barangay Alegria')
            ->has('ladder', 1)
            ->where('ladder.0.level', 'purok')
            ->where('ladder.0.counts', [0, 0, 1, 0, 0])
            ->where('ladder.0.choices.level', null));
});

it('lets a coordinator narrow the dashboard inside the area only', function () {
    $coordinator = User::factory()->municipalCoordinator($this->town)->create();

    $this->actingAs($coordinator)
        ->get(route('dashboard', ['barangay' => $this->nextDoor->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.barangay', $this->nextDoor->id)
            ->where('ladder.0.level', 'municipality')
            ->where('ladder.1.level', 'barangay')
            ->where('ladder.1.counts', [0, 0, 1, 0, 0]));

    $this->actingAs($coordinator)
        ->get(route('dashboard', ['municipality' => $this->farAway->municipality_id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.municipality', $this->town->id)
            ->has('ladder', 1)
            ->where('ladder.0.counts', [0, 0, 3, 0, 0]));
});

it('starts the dashboard ladder where the assigned area begins', function () {
    $this->actingAs(User::factory()->districtCoordinator(2)->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('ladder.0.level', 'district')
            ->where('ladder.0.name', 'District 2')
            ->where('ladder.0.counts', [0, 0, 1, 0, 0])
            ->where('ladder.0.choices.level', 'municipality')
            ->has('ladder.0.choices.rows', 1));

    $this->actingAs(User::factory()->barangayCoordinator($this->home)->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('ladder.0.level', 'barangay')
            ->where('ladder.0.counts', [0, 0, 2, 0, 0])
            ->where('ladder.0.choices.level', 'purok')
            ->has('ladder.0.choices.rows', 2));
});

it('shows a provincial coordinator every district', function () {
    $this->actingAs(User::factory()->provincialCoordinator()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('ladder.0.level', 'province')
            ->where('ladder.0.counts', [0, 0, 4, 0, 0])
            ->where('ladder.0.choices.level', 'district')
            ->where('ladder.0.choices.rows.0.counts', [0, 0, 3, 0, 0])
            ->where('ladder.0.choices.rows.1.counts', [0, 0, 1, 0, 0]));
});

it('offers and accepts only the assigned place when adding a voter', function () {
    $this->actingAs($this->president)
        ->get(route('voters.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('choices.municipalities', 1)
            ->has('choices.municipalities.0.barangays', 1)
            ->where('choices.purok', '1'));

    $this->post(route('voters.store'), [
        'first_name' => 'Liza',
        'middle_name' => null,
        'last_name' => 'Santos',
        'sex' => 'F',
        'birthdate' => null,
        'recorded_age' => 30,
        'contact_number' => null,
        'barangay_id' => $this->nextDoor->id,
        'purok' => 2,
        'household' => 'join',
        'relative_of' => $this->otherPurok->uuid,
        'relation' => Relation::Spouse->value,
        'also_child_of_spouse' => false,
        'affiliation' => Affiliation::Neutral->value,
        'income_level' => null,
        'education' => null,
        'government_program' => null,
        'uses_social_media' => false,
        'has_consent' => true,
        'different_person' => false,
    ])->assertSessionHasErrors(['barangay_id', 'purok', 'relative_of']);

    expect(Person::query()->count())->toBe(4);
});

it('searches for duplicates and relatives inside the area only', function () {
    $this->actingAs($this->president);

    $residents = $this->getJson(route('voters.residents', ['barangay_id' => $this->home->id, 'q' => 'Ramon']))->json('people');
    $relatives = $this->getJson(route('voters.relatives', [$this->own->uuid, 'relation' => 'brother', 'q' => 'Ramon']))->json('people');
    $duplicates = $this->getJson(route('voters.duplicates', ['first_name' => 'Ramon', 'last_name' => 'Bello']))->json('people');

    expect(array_column($residents, 'uuid'))->toBe([$this->own->uuid])
        ->and($relatives)->toBe([])
        ->and($duplicates)->toBe([]);
});

it('keeps a purok named with letters apart from the number alone', function () {
    $lettered = Person::factory()->create(['barangay_id' => $this->home->id, 'purok' => '1-A', 'last_name' => 'Evia']);
    Person::factory()->create(['barangay_id' => $this->home->id, 'purok' => '10', 'last_name' => 'Fabian']);

    expect(namesSeenBy(User::factory()->purokPresident($this->home, '1-A')->create()))->toBe(['Evia'])
        ->and(namesSeenBy($this->president))->toBe(['Abad']);

    $this->actingAs(User::factory()->administrator()->create())
        ->get(route('voters.index', ['barangay' => $this->home->id, 'purok' => '1-A']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('voters.rows', 1)
            ->where('voters.rows.0.uuid', $lettered->uuid)
            ->where('options.puroks', ['1', '1-A', '2', '10']));
});
