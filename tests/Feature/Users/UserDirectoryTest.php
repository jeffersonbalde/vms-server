<?php

use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The names of the places in the rows of a tab, in the order shown.
 *
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function placesOf(array $query): array
{
    $names = [];

    test()->get(route('users.index', $query))->assertInertia(function (Assert $page) use (&$names) {
        $names = collect($page->toArray()['props']['places']['rows'])->pluck('place')->all();

        return $page;
    });

    return $names;
}

it('shows the whole system, the province and each district with their accounts', function () {
    $admin = User::factory()->create(['name' => 'Ana Admin']);
    User::factory()->provincialCoordinator()->create(['name' => 'Pia Provincial']);
    User::factory()->districtCoordinator(2)->create(['name' => 'Dina District', 'is_active' => false]);

    $this->actingAs($admin)
        ->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('users/index')
            ->where('filters.level', 'top')
            ->where('counts', ['top' => 3, 'municipality' => 0, 'barangay' => 0, 'purok' => 0])
            ->where('places.rows.0.place', 'Whole system')
            ->where('places.rows.0.users.0.name', 'Ana Admin')
            ->where('places.rows.1.place', 'Zamboanga del Sur')
            ->where('places.rows.1.users.0.name', 'Pia Provincial')
            ->where('places.rows.2.place', 'District 1')
            ->where('places.rows.2.users', [])
            ->where('places.rows.2.add', ['role' => 'district_coordinator', 'district' => 1])
            ->where('places.rows.3.place', 'District 2')
            ->where('places.rows.3.users.0.isActive', false));
});

it('lists every municipality, whether or not it has a coordinator', function () {
    $served = Municipality::factory()->create(['name' => 'Pagadian', 'district' => 1]);
    Municipality::factory()->create(['name' => 'Aurora', 'district' => 2]);
    Barangay::factory()->count(2)->create(['municipality_id' => $served->id]);
    User::factory()->municipalCoordinator($served)->create(['name' => 'Mario Mayor']);

    $this->actingAs(User::factory()->create())
        ->get(route('users.index', ['level' => 'municipality']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('places.total', 2)
            ->where('places.rows.0.place', 'Aurora')
            ->where('places.rows.0.parent', 'District 2')
            ->where('places.rows.0.users', [])
            ->where('places.rows.0.add.role', 'municipal_coordinator')
            ->where('places.rows.1.place', 'Pagadian')
            ->where('places.rows.1.count', 2)
            ->where('places.rows.1.users.0.name', 'Mario Mayor'));
});

it('finds the places with no active user, which an inactive account does not fill', function () {
    $filled = Municipality::factory()->create(['name' => 'Aurora']);
    $retired = Municipality::factory()->create(['name' => 'Bayog']);
    Municipality::factory()->create(['name' => 'Dimataling']);
    User::factory()->municipalCoordinator($filled)->create();
    User::factory()->municipalCoordinator($retired)->create(['is_active' => false]);
    $this->actingAs(User::factory()->create());

    expect(placesOf(['level' => 'municipality', 'gaps' => 1]))->toBe(['Bayog', 'Dimataling']);
});

it('searches places by name and by the user in charge', function () {
    $pagadian = Municipality::factory()->create(['name' => 'Pagadian']);
    Municipality::factory()->create(['name' => 'Aurora']);
    User::factory()->municipalCoordinator($pagadian)->create(['name' => 'Maria Santos']);
    $this->actingAs(User::factory()->create());

    expect(placesOf(['level' => 'municipality', 'q' => 'aur']))->toBe(['Aurora'])
        ->and(placesOf(['level' => 'municipality', 'q' => 'santos']))->toBe(['Pagadian'])
        ->and(placesOf(['level' => 'municipality', 'q' => 'a%a']))->toBe([]);
});

it('shows how many puroks of a barangay have a president', function () {
    $barangay = Barangay::factory()->create(['name' => 'Alegria']);
    Barangay::factory()->create(['name' => 'Balangasan', 'municipality_id' => $barangay->municipality_id]);
    Person::factory()->create(['barangay_id' => $barangay->id, 'purok' => '1']);
    Person::factory()->create(['barangay_id' => $barangay->id, 'purok' => '2']);
    User::factory()->purokPresident($barangay, 1)->create();
    User::factory()->purokPresident($barangay, 3)->create();
    User::factory()->purokPresident($barangay, 2)->create(['is_active' => false]);
    User::factory()->barangayCoordinator($barangay)->create(['name' => 'Bea Barangay']);

    $this->actingAs(User::factory()->create())
        ->get(route('users.index', ['level' => 'barangay']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('places.rows.0.place', 'Alegria')
            ->where('places.rows.0.parent', $barangay->municipality->name)
            ->where('places.rows.0.users.0.name', 'Bea Barangay')
            ->where('places.rows.0.covered', 2)
            ->where('places.rows.0.known', 3)
            ->where('places.rows.1.place', 'Balangasan')
            ->where('places.rows.1.covered', 0)
            ->where('places.rows.1.known', 0)
            ->where('options.municipalities.0.id', $barangay->municipality_id));
});

it('narrows the barangays to one municipality', function () {
    $barangay = Barangay::factory()->create(['name' => 'Alegria']);
    Barangay::factory()->create(['name' => 'Elsewhere']);
    $this->actingAs(User::factory()->create());

    expect(placesOf(['level' => 'barangay', 'municipality' => $barangay->municipality_id]))->toBe(['Alegria']);
});

it('lists the puroks that voters or presidents have named, with who looks after each', function () {
    $barangay = Barangay::factory()->create(['name' => 'Alegria']);
    Person::factory()->create(['barangay_id' => $barangay->id, 'purok' => '1']);
    Person::factory()->create(['barangay_id' => $barangay->id, 'purok' => '1']);
    Person::factory()->create(['barangay_id' => $barangay->id, 'purok' => '2']);
    User::factory()->purokPresident($barangay, 2)->create(['name' => 'Pedro President']);
    User::factory()->purokPresident($barangay, 10)->create(['name' => 'Tomas Tenth']);

    $this->actingAs(User::factory()->create())
        ->get(route('users.index', ['level' => 'purok']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts.purok', 2)
            ->where('places.total', 3)
            ->where('places.rows.0.place', 'Purok 1')
            ->where('places.rows.0.users', [])
            ->where('places.rows.0.add', [
                'role' => 'purok_president',
                'municipality_id' => $barangay->municipality_id,
                'barangay_id' => $barangay->id,
                'purok' => '1',
            ])
            ->where('places.rows.1.users.0.name', 'Pedro President')
            ->where('places.rows.2.place', 'Purok 10')
            ->where('places.rows.2.parent', 'Alegria'));
});

it('lets the purok list be narrowed to what still needs a president', function () {
    $barangay = Barangay::factory()->for(Municipality::factory()->create(['name' => 'Aurora']))->create();
    $other = Barangay::factory()->for(Municipality::factory()->create(['name' => 'Bayog']))->create();
    Person::factory()->create(['barangay_id' => $barangay->id, 'purok' => '1']);
    Person::factory()->create(['barangay_id' => $barangay->id, 'purok' => '2']);
    Person::factory()->create(['barangay_id' => $other->id, 'purok' => '1']);
    User::factory()->purokPresident($barangay, 1)->create(['name' => 'Pedro President']);
    $this->actingAs(User::factory()->create());

    expect(placesOf(['level' => 'purok', 'gaps' => 1]))->toBe(['Purok 2', 'Purok 1'])
        ->and(placesOf(['level' => 'purok', 'barangay' => $barangay->id, 'municipality' => $barangay->municipality_id]))->toBe(['Purok 1', 'Purok 2'])
        ->and(placesOf(['level' => 'purok', 'q' => 'pedro']))->toBe(['Purok 1']);
});

it('pages a long list and keeps the page inside the list', function () {
    $municipality = Municipality::factory()->create();
    Barangay::factory()->count(30)->create(['municipality_id' => $municipality->id]);
    $this->actingAs(User::factory()->create());

    $this->get(route('users.index', ['level' => 'barangay', 'per_page' => 12, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('places.total', 30)
            ->where('places.from', 13)
            ->where('places.to', 24)
            ->where('places.lastPage', 3)
            ->has('places.rows', 12));

    $this->get(route('users.index', ['level' => 'barangay', 'per_page' => 12, 'page' => 99]))
        ->assertInertia(fn (Assert $page) => $page->where('filters.page', 3)->has('places.rows', 6));

    $this->get(route('users.index', ['level' => 'barangay', 'per_page' => 'all']))
        ->assertInertia(fn (Assert $page) => $page->has('places.rows', 30)->where('places.lastPage', 1));
});

it('warns about accounts that have no complete area', function () {
    User::factory()->create(['role' => null, 'name' => 'Nora NoRole']);
    User::factory()->create(['role' => 'district_coordinator', 'district' => null, 'name' => 'Dan NoDistrict']);
    User::factory()->purokPresident(Barangay::factory()->create(), 1)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('unplaced.total', 2)
            ->where('unplaced.people.0.name', 'Dan NoDistrict')
            ->where('unplaced.people.1.name', 'Nora NoRole'));
});

it('refuses a level it does not know', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('users.index', ['level' => 'galaxy']))
        ->assertSessionHasErrors('level');
});

it('starts the add form with the place that has no user', function () {
    $barangay = Barangay::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('users.create', [
            'role' => 'purok_president',
            'municipality_id' => $barangay->municipality_id,
            'barangay_id' => $barangay->id,
            'purok' => '4',
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('users/form')
            ->where('preset', [
                'role' => 'purok_president',
                'district' => null,
                'municipality_id' => $barangay->municipality_id,
                'barangay_id' => $barangay->id,
                'purok' => '4',
            ]));

    $this->get(route('users.create', ['role' => 'owner']))->assertInertia(fn (Assert $page) => $page->where('preset', null));
    $this->get(route('users.create', ['role' => 'district_coordinator', 'district' => 9]))->assertInertia(fn (Assert $page) => $page->where('preset.district', null));
});

it('shows the activity of one account only', function () {
    $barangay = Barangay::factory()->create();
    $admin = User::factory()->create(['name' => 'Ana Admin']);
    $president = User::factory()->purokPresident($barangay, 2)->create(['name' => 'Pedro President']);
    ActivityLog::query()->create(['user_id' => $admin->id, 'description' => 'Added the account pedro']);
    ActivityLog::query()->create(['user_id' => $president->id, 'description' => 'Copied 3 rows of the Master List']);

    $this->actingAs($admin)
        ->get(route('users.index', ['level' => 'log', 'user' => $president->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.user', $president->id)
            ->where('subject.name', 'Pedro President')
            ->where('subject.role', 'Purok President')
            ->where('subject.area', "Purok 2, {$barangay->name}, {$barangay->municipality->name}")
            ->has('history', 1)
            ->where('history.0.description', 'Copied 3 rows of the Master List'));

    $this->get(route('users.index', ['level' => 'log']))
        ->assertInertia(fn (Assert $page) => $page->has('history', 2)->where('subject', null));

    $this->get(route('users.index', ['level' => 'log', 'user' => 999999]))
        ->assertInertia(fn (Assert $page) => $page->where('subject', null)->has('history', 0));

    $this->get(route('users.index', ['level' => 'barangay', 'user' => $president->id]))
        ->assertInertia(fn (Assert $page) => $page->where('filters.user', null));
});
