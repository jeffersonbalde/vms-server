<?php

use App\Enums\Affiliation;
use App\Enums\Relation;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\User;
use App\Services\HouseholdLinker;

beforeEach(function () {
    $this->town = Municipality::factory()->create(['name' => 'Aurora', 'district' => 1]);
    $this->home = Barangay::factory()->create(['name' => 'Alegria', 'municipality_id' => $this->town->id]);
    $this->next = Barangay::factory()->create(['name' => 'Bag-ong Lipunan', 'municipality_id' => $this->town->id]);
    $this->far = Barangay::factory()->create([
        'name' => 'Zamora',
        'municipality_id' => Municipality::factory()->create(['name' => 'Dumingag', 'district' => 2])->id,
    ]);

    $live = fn (string $lastName, Barangay $barangay, array $attributes = []): Person => Person::factory()->male()->create([
        'first_name' => 'Ramon',
        'middle_name' => null,
        'last_name' => $lastName,
        'barangay_id' => $barangay->id,
        'purok' => 1,
        'affiliation' => Affiliation::Neutral,
        'government_program' => 0,
        ...$attributes,
    ]);

    $this->abad = $live('Abad', $this->home, ['government_program' => 1]);
    $this->bello = $live('Bello', $this->next, ['affiliation' => Affiliation::GroupOneFirm, 'visited_at' => now()]);
    $this->cruz = $live('Cruz', $this->far, ['government_program' => 2]);
});

/**
 * A request from a signed-in phone, checked afresh.
 */
function viewing(User $user): mixed
{
    $token = $user->createToken('Test phone', ['app'], now()->addDay())->plainTextToken;
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

/**
 * The account of one kind of coordinator, over the home barangay.
 */
function coordinator(string $kind, Barangay $home): User
{
    return match ($kind) {
        'province' => User::factory()->provincialCoordinator()->create(),
        'district' => User::factory()->districtCoordinator(1)->create(),
        'municipality' => User::factory()->municipalCoordinator($home->municipality)->create(),
        'barangay' => User::factory()->barangayCoordinator($home)->create(),
    };
}

it('signs a coordinator in as a viewer', function (string $kind) {
    $user = coordinator($kind, $this->home);

    $this->postJson(route('api.login'), ['login' => $user->username, 'password' => 'password'])
        ->assertCreated()
        ->assertJsonPath('data.account.canEdit', false)
        ->assertJsonPath('data.account.role', $user->role->value)
        ->assertJsonPath('data.account.area', $user->areaName());
})->with(['province', 'district', 'municipality', 'barangay']);

it('signs a purok president in as someone who edits', function () {
    $president = User::factory()->purokPresident($this->home, 1)->create();

    $this->postJson(route('api.login'), ['login' => $president->username, 'password' => 'password'])
        ->assertCreated()
        ->assertJsonPath('data.account.canEdit', true);
});

it('shows each viewer only the people of their area', function (string $kind, array $names) {
    $user = coordinator($kind, $this->home);

    $rows = viewing($user)->getJson(route('api.people'))->assertOk()->json('data.rows');

    expect(array_column($rows, 'name'))->toBe($names);

    $homes = viewing($user)->getJson(route('api.households'))->assertOk()->json('data.total');
    $enrolled = viewing($user)->getJson(route('api.programs'))->assertOk()->json('data.any');
    $voters = viewing($user)->getJson(route('api.dashboard'))->assertOk()->json('data.ladder.0.total');

    expect($voters)->toBe(count($names))
        ->and($homes)->toBe(0)
        ->and($enrolled)->toBe(count(array_intersect($names, ['Abad, Ramon', 'Cruz, Ramon'])));
})->with([
    'province' => ['province', ['Abad, Ramon', 'Bello, Ramon', 'Cruz, Ramon']],
    'district' => ['district', ['Abad, Ramon', 'Bello, Ramon']],
    'municipality' => ['municipality', ['Abad, Ramon', 'Bello, Ramon']],
    'barangay' => ['barangay', ['Abad, Ramon']],
]);

it('cannot be asked for places outside the account’s area', function () {
    $user = coordinator('barangay', $this->home);
    $outside = ['district' => 2, 'municipality' => $this->far->municipality_id, 'barangay' => $this->far->id];

    viewing($user)->getJson(route('api.people', $outside))->assertOk()->assertJsonPath('data.total', 0);
    viewing($user)->getJson(route('api.dashboard', $outside))
        ->assertOk()
        ->assertJsonPath('data.filters.barangay', $this->home->id)
        ->assertJsonPath('data.ladder.0.name', 'Alegria');
    viewing($user)->getJson(route('api.voters.show', $this->cruz->uuid))->assertForbidden();
});

it('narrows the lists to the chosen place', function (array $query, array $names) {
    $rows = viewing(coordinator('province', $this->home))->getJson(route('api.people', $query))->assertOk()->json('data.rows');

    expect(array_column($rows, 'name'))->toBe($names);
})->with([
    'one district' => [['district' => 2], ['Cruz, Ramon']],
    'a search' => [['q' => 'bel'], ['Bello, Ramon']],
    'not yet visited' => [['district' => 1, 'visit' => '0'], ['Abad, Ramon']],
]);

it('offers the municipalities of the chosen district only', function () {
    viewing(coordinator('province', $this->home))
        ->getJson(route('api.people', ['district' => 2]))
        ->assertJsonCount(1, 'data.options.municipalities')
        ->assertJsonPath('data.options.municipalities.0.name', 'Dumingag');
});

it('gives the dashboard numbers the website shows', function () {
    viewing(coordinator('municipality', $this->home))
        ->getJson(route('api.dashboard'))
        ->assertOk()
        ->assertJsonCount(5, 'data.levels')
        ->assertJsonPath('data.ladder.0.name', 'Aurora')
        ->assertJsonPath('data.ladder.0.total', 2)
        ->assertJsonPath('data.ladder.0.choices.level', 'barangay')
        ->assertJsonPath('data.visits.0.done', 1)
        ->assertJsonPath('data.programs.1', ['label' => '4Ps', 'total' => 1]);
});

it('lists the people of a chosen program with the count of each', function () {
    viewing(coordinator('province', $this->home))
        ->getJson(route('api.programs', ['program' => '2']))
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.rows.0.name', 'Cruz, Ramon')
        ->assertJsonPath('data.rows.0.program', 'AKAP')
        ->assertJsonPath('data.any', 2)
        ->assertJsonPath('data.programs.0', ['id' => 1, 'name' => '4Ps', 'total' => 1]);
});

it('lists households under their main person', function () {
    $other = Person::factory()->female()->create(['first_name' => 'Ana', 'last_name' => 'Abad', 'recorded_age' => 20, 'barangay_id' => $this->home->id, 'purok' => 1]);
    $this->abad->update(['recorded_age' => 50]);
    app(HouseholdLinker::class)->link($this->abad->fresh(), $other, Relation::Daughter);

    viewing(coordinator('barangay', $this->home))
        ->getJson(route('api.households'))
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.rows.0.uuid', $this->abad->uuid)
        ->assertJsonPath('data.rows.0.voters', 2);
});

it('opens a record of the area for reading', function () {
    viewing(coordinator('municipality', $this->home))
        ->getJson(route('api.voters.show', $this->bello->uuid))
        ->assertOk()
        ->assertJsonStructure(['data' => ['record', 'household', 'levels']]);
});

it('lets a viewer change nothing', function (string $method, string $route, bool $onPerson) {
    $people = Person::query()->count();
    $before = $this->abad->fresh()->getAttributes();

    viewing(coordinator('barangay', $this->home))
        ->json($method, route($route, $onPerson ? $this->abad->uuid : []), ['visited' => true, 'first_name' => 'Changed'])
        ->assertForbidden();

    expect($this->abad->fresh()->getAttributes())->toBe($before)
        ->and(Person::query()->count())->toBe($people)
        ->and(ActivityLog::query()->count())->toBe(0);
})->with([
    'the copy for working offline' => ['GET', 'api.snapshot', false],
    'the president’s purok' => ['GET', 'api.purok', false],
    'the lists for registering' => ['GET', 'api.voters.create', false],
    'looking for the same name' => ['GET', 'api.voters.duplicates', false],
    'registering' => ['POST', 'api.voters.store', false],
    'the edit form' => ['GET', 'api.voters.edit', true],
    'editing' => ['PUT', 'api.voters.update', true],
    'marking a visit' => ['POST', 'api.voters.visit', true],
]);

it('keeps the viewing screens closed to a phone without a token', function (string $route) {
    $this->getJson(route($route))->assertUnauthorized();
})->with(['api.dashboard', 'api.people', 'api.households', 'api.programs']);

it('signs a viewer out once the account is deactivated', function () {
    $user = coordinator('barangay', $this->home);
    $user->forceFill(['is_active' => false])->save();

    viewing($user)->getJson(route('api.people'))->assertUnauthorized();

    expect($user->tokens()->count())->toBe(0);
});
