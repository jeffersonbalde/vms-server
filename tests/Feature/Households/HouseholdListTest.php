<?php

use App\Enums\Affiliation;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Household;
use App\Models\Person;
use App\Models\User;
use App\Services\HouseholdList;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A household whose members share a last name, one per set of attributes.
 *
 * @param  array<string, mixed>  ...$members
 * @return list<Person>
 */
function householdOf(string $lastName, array ...$members): array
{
    $household = Household::factory()->create();
    $barangay = Barangay::factory()->create();

    return array_map(fn (array $attributes): Person => Person::factory()->create([
        'last_name' => $lastName,
        'household_id' => $household->id,
        'barangay_id' => $barangay->id,
        'recorded_age' => 40,
        'affiliation' => Affiliation::Neutral,
        ...$attributes,
    ]), $members);
}

/**
 * The page props of the Household list.
 *
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function householdPage(array $query = []): array
{
    return test()->actingAs(User::factory()->create())
        ->get(route('households.index', $query))
        ->assertOk()
        ->viewData('page')['props'];
}

/**
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function listedHouseholds(array $query = []): array
{
    return array_column(householdPage($query)['households']['rows'], 'household');
}

it('sends guests to the login page', function () {
    [$main] = householdOf('Abad', []);

    $this->get(route('households.index'))->assertRedirect(route('login'));
    $this->get(route('households.show', $main))->assertRedirect(route('login'));
    $this->post(route('households.copy'))->assertRedirect(route('login'));
});

it('shows one row per household with its voters counted by color group', function () {
    [$father] = householdOf(
        'Reyes',
        ['first_name' => 'Jose', 'middle_name' => null, 'recorded_age' => 60, 'affiliation' => Affiliation::GroupOneFirm, 'purok' => 3, 'visited_at' => now()],
        ['affiliation' => Affiliation::GroupOneLeaning],
        ['affiliation' => Affiliation::Neutral],
        ['affiliation' => Affiliation::GroupTwoFirm],
        ['recorded_age' => 9, 'affiliation' => null],
        ['is_deceased' => true, 'recorded_age' => 90, 'affiliation' => null],
    );
    $removed = Person::factory()->create(['household_id' => $father->household_id]);
    $removed->delete();
    Person::factory()->create(['household_id' => $father->household_id])->forceFill(['is_placeholder' => true])->save();
    Person::factory()->create();
    Person::factory()->minor()->create();

    $props = householdPage();

    expect($props['households']['rows'])->toBe([[
        'uuid' => $father->uuid,
        'household' => 'Reyes household',
        'main' => 'Jose Reyes',
        'isLeader' => false,
        'voters' => 4,
        'counts' => [2, 1, 1],
        'toVisit' => 3,
        'barangay' => $father->barangay->name,
        'purok' => '3',
        'municipality' => $father->barangay->municipality->name,
    ]])
        ->and($props['summary'])->toBe(['households' => 1, 'voters' => 4, 'toVisit' => 3])
        ->and($props['unconnected'])->toBe(1)
        ->and(array_column($props['groups'], 'name'))->toBe(['Red', 'Orange', 'Neutral']);
});

it('lists a household under its community leader, else its oldest voter, else its oldest member', function () {
    householdOf('Abad', ['first_name' => 'Elder', 'recorded_age' => 70], ['first_name' => 'Leader', 'recorded_age' => 30, 'is_leader' => true]);
    householdOf('Bello', ['first_name' => 'Younger', 'recorded_age' => 30], ['first_name' => 'Older', 'recorded_age' => 50], ['first_name' => 'Gone', 'recorded_age' => 90, 'is_deceased' => true]);
    householdOf('Cruz', ['first_name' => 'Small', 'recorded_age' => 5, 'affiliation' => null], ['first_name' => 'Big', 'recorded_age' => 15, 'affiliation' => null]);

    $rows = householdPage()['households']['rows'];

    expect(array_map(fn (array $row): string => explode(' ', $row['main'])[0], $rows))->toBe(['Leader', 'Older', 'Big']);
});

it('works out ages from birthdates when choosing the main person', function () {
    householdOf(
        'Abad',
        ['first_name' => 'Recorded', 'recorded_age' => 45],
        ['first_name' => 'Born', 'recorded_age' => null, 'birthdate' => now()->subYears(65)->toDateString()],
    );

    expect(householdPage()['households']['rows'][0]['main'])->toStartWith('Born');
});

it('finds a household by the name of any member', function () {
    householdOf('Reyes', ['first_name' => 'Jose', 'recorded_age' => 60], ['first_name' => 'Liza']);
    householdOf('Santos', ['first_name' => 'Ramon']);

    $rows = householdPage(['q' => 'liza'])['households']['rows'];

    expect(array_column($rows, 'household'))->toBe(['Reyes household'])
        ->and($rows[0]['main'])->toStartWith('Jose');
});

it('narrows by the place of the main person and by whether anyone is left to visit', function () {
    [$abad] = householdOf('Abad', ['purok' => 1, 'visited_at' => now()]);
    [$bello] = householdOf('Bello', ['purok' => 2]);

    expect(listedHouseholds(['municipality' => $abad->barangay->municipality_id]))->toBe(['Abad household'])
        ->and(listedHouseholds(['barangay' => $bello->barangay_id]))->toBe(['Bello household'])
        ->and(listedHouseholds(['purok' => 2]))->toBe(['Bello household'])
        ->and(listedHouseholds(['visit' => '1']))->toBe(['Bello household'])
        ->and(listedHouseholds(['visit' => '0']))->toBe(['Abad household']);
});

it('orders by any column', function () {
    householdOf('Abad', ['affiliation' => Affiliation::GroupTwoFirm]);
    householdOf('Bello', [], [], []);
    householdOf('Cruz', ['affiliation' => Affiliation::GroupOneFirm], ['affiliation' => Affiliation::GroupOneFirm]);

    expect(listedHouseholds())->toBe(['Abad household', 'Bello household', 'Cruz household'])
        ->and(listedHouseholds(['sort' => 'voters', 'direction' => 'desc']))->toBe(['Bello household', 'Cruz household', 'Abad household'])
        ->and(listedHouseholds(['sort' => 'group-0', 'direction' => 'desc'])[0])->toBe('Cruz household')
        ->and(listedHouseholds(['sort' => 'group-1', 'direction' => 'desc'])[0])->toBe('Abad household')
        ->and(listedHouseholds(['sort' => 'neutral', 'direction' => 'desc'])[0])->toBe('Bello household')
        ->and(listedHouseholds(['sort' => 'visit'])[0])->toBe('Abad household');
});

it('accepts every sortable column', function (string $sort) {
    householdOf('Abad', []);

    expect(listedHouseholds(['sort' => $sort]))->toBe(['Abad household']);
})->with(HouseholdList::sorts());

it('pages the households while the summary covers all of them', function () {
    foreach (range('A', 'N') as $letter) {
        householdOf($letter, [], []);
    }

    $props = householdPage(['per_page' => 12, 'page' => 2]);

    expect(array_column($props['households']['rows'], 'household'))->toBe(['M household', 'N household'])
        ->and($props['households']['from'])->toBe(13)
        ->and($props['households']['lastPage'])->toBe(2)
        ->and($props['summary'])->toBe(['households' => 14, 'voters' => 28, 'toVisit' => 28]);
});

it('rejects filters it does not know', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('households.index', ['sort' => 'password', 'visit' => 'maybe']))
        ->assertSessionHasErrors(['sort', 'visit']);
});

it('steps from household to household on a record opened from the list', function () {
    [$abad] = householdOf('Abad', []);
    [$bello, $child] = householdOf('Bello', ['recorded_age' => 60], ['recorded_age' => 20]);
    [$cruz] = householdOf('Cruz', []);
    $user = User::factory()->create();

    foreach ([$bello, $child] as $member) {
        $this->actingAs($user)
            ->get(route('households.show', [$member, 'at' => 2, 'per_page' => 12]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('voters/show')
                ->where('record.uuid', $member->uuid)
                ->where('list.source', 'households')
                ->where('list.at', 2)
                ->where('list.total', 3)
                ->where('list.previous', $abad->uuid)
                ->where('list.next', $cruz->uuid));
    }
});

it('forgets the row number when it belongs to another household', function () {
    householdOf('Abad', []);
    [$bello] = householdOf('Bello', []);
    $alone = Person::factory()->create();
    $user = User::factory()->create();

    foreach ([$bello, $alone] as $person) {
        $this->actingAs($user)
            ->get(route('households.show', [$person, 'at' => 1]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('list.at', null)
                ->where('list.opened', true));
    }
});

it('copies the filtered households and writes it to the history', function () {
    [$main] = householdOf('=Cruz', ['first_name' => 'Ana', 'middle_name' => null, 'purok' => 4, 'affiliation' => Affiliation::GroupOneFirm]);
    householdOf('Santos', []);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(route('households.copy'), ['barangay' => $main->barangay_id])
        ->assertOk()
        ->assertExactJson([
            'header' => ['No.', 'Household', 'Main person', 'Voters', 'Red', 'Orange', 'Neutral', 'To visit', 'Barangay', 'Purok', 'Municipality'],
            'rows' => [['1', "'=Cruz household", 'Ana =Cruz', '1', '1', '0', '0', '1', $main->barangay->name, '4', $main->barangay->municipality->name]],
            'truncated' => false,
        ]);

    expect(ActivityLog::query()->sole())
        ->user_id->toBe($user->id)
        ->description->toBe('Copied 1 rows of the Household list');
});

it('orders puroks by their number, letters included', function () {
    foreach (['Tan' => '10', 'Uy' => '2', 'Go' => '1-A', 'Lim' => '1'] as $lastName => $purok) {
        householdOf($lastName, ['purok' => $purok]);
    }

    expect(array_column(householdPage(['sort' => 'purok'])['households']['rows'], 'purok'))->toBe(['1', '1-A', '2', '10'])
        ->and(listedHouseholds(['purok' => '1-A']))->toBe(['Go household']);
});
