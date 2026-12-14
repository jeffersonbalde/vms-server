<?php

use App\Enums\Sex;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\DuplicateDismissal;
use App\Models\Person;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->home = Barangay::factory()->create();
    $this->admin = User::factory()->administrator()->create();
});

/** A person with the name fixed, so that two of them can be the same name. */
function twin(Barangay $barangay, array $attributes = []): Person
{
    return Person::factory()->create([
        'first_name' => 'Maria',
        'last_name' => 'Santos',
        'sex' => Sex::Female,
        'barangay_id' => $barangay->id,
        'recorded_age' => 40,
        ...$attributes,
    ]);
}

/** The groups the Duplicates page lists, as the uuids of their people. */
function duplicateGroups(User $viewer, array $query = []): array
{
    $page = test()->actingAs($viewer)->get(route('duplicates.index', $query))->viewData('page')['props'];

    return collect($page['clusters'])->map(fn (array $cluster): array => [
        $cluster['strength'],
        collect($cluster['people'])->pluck('uuid')->sort()->values()->all(),
    ])->all();
}

it('lists two people with the same name and birthdate as a sure match', function () {
    $first = twin($this->home, ['birthdate' => '1985-03-02', 'recorded_age' => null]);
    $second = twin($this->home, ['birthdate' => '1985-03-02', 'recorded_age' => null, 'purok' => 5]);

    expect(duplicateGroups($this->admin))->toBe([['birthdate', collect([$first->uuid, $second->uuid])->sort()->values()->all()]]);
});

it('lists the same name in the same barangay when a birthdate is missing', function () {
    $first = twin($this->home);
    $second = twin($this->home, ['recorded_age' => 41]);

    expect(duplicateGroups($this->admin))->toBe([['barangay', collect([$first->uuid, $second->uuid])->sort()->values()->all()]]);
});

it('does not list people who can be told apart', function (array $other) {
    twin($this->home, ['birthdate' => '1985-03-02', 'recorded_age' => null]);
    twin(Barangay::factory()->create(), ['birthdate' => null, ...$other]);
    twin($this->home, ['birthdate' => '1990-01-01', 'recorded_age' => null]);

    expect(duplicateGroups($this->admin))->toBe([]);
})->with([
    'another barangay and no birthdate' => [[]],
    'another barangay and another birthdate' => [['birthdate' => '1970-07-07', 'recorded_age' => null]],
]);

it('does not match people whose middle names start with different letters', function () {
    twin($this->home, ['middle_name' => 'Cruz']);
    twin($this->home, ['middle_name' => 'Dela Rosa']);

    expect(duplicateGroups($this->admin))->toBe([]);
});

it('does not match people of clearly different ages or sexes when no birthdate is known', function () {
    twin($this->home, ['recorded_age' => 30]);
    twin($this->home, ['recorded_age' => 55]);
    Person::factory()->male()->create(['first_name' => 'Jun', 'last_name' => 'Cruz', 'barangay_id' => $this->home->id, 'recorded_age' => 30]);
    Person::factory()->female()->create(['first_name' => 'Jun', 'last_name' => 'Cruz', 'barangay_id' => $this->home->id, 'recorded_age' => 30]);

    expect(duplicateGroups($this->admin))->toBe([]);
});

it('ignores capital letters in a name', function () {
    twin($this->home, ['first_name' => 'MARIA']);
    twin($this->home, ['first_name' => 'maria']);

    expect(duplicateGroups($this->admin))->toHaveCount(1);
});

it('keeps three records of one person in one group', function () {
    twin($this->home);
    twin($this->home);
    twin($this->home);

    $groups = duplicateGroups($this->admin);

    expect($groups)->toHaveCount(1)->and($groups[0][1])->toHaveCount(3);
});

it('lists only people inside the viewers area', function () {
    $elsewhere = Barangay::factory()->create();
    twin($elsewhere);
    twin($elsewhere);
    twin($this->home, ['purok' => 1]);
    twin($this->home, ['purok' => 3]);

    $president = User::factory()->purokPresident($this->home, 3)->create();

    expect(duplicateGroups($this->admin))->toHaveCount(2)
        ->and(duplicateGroups(User::factory()->barangayCoordinator($this->home)->create()))->toHaveCount(1)
        ->and(duplicateGroups($president))->toBe([]);
});

it('can be narrowed to one municipality', function () {
    $elsewhere = Barangay::factory()->create();
    twin($elsewhere);
    twin($elsewhere);
    twin($this->home);
    twin($this->home);

    expect(duplicateGroups($this->admin, ['municipality' => $this->home->municipality_id]))->toHaveCount(1);
});

it('leaves out records that are not people on the list', function () {
    twin($this->home);
    twin($this->home, ['is_placeholder' => true]);
    twin($this->home)->delete();

    expect(duplicateGroups($this->admin))->toBe([]);
});

it('stops listing a group once someone checked they are different people', function () {
    $first = twin($this->home);
    $second = twin($this->home);

    $this->actingAs($this->admin)
        ->post(route('duplicates.dismiss'), ['people' => [$first->uuid, $second->uuid]])
        ->assertRedirect();

    expect(duplicateGroups($this->admin))->toBe([])
        ->and(DuplicateDismissal::query()->sole())->person_id->toBe($first->id)->other_person_id->toBe($second->id)->user_id->toBe($this->admin->id)
        ->and(ActivityLog::query()->where('person_id', $first->id)->latest('id')->first()->description)->toContain('different person');
});

it('keeps listing a record that still matches one that was not checked', function () {
    $first = twin($this->home);
    $second = twin($this->home);
    $third = twin($this->home);

    $this->actingAs($this->admin)->post(route('duplicates.dismiss'), ['people' => [$first->uuid, $second->uuid]]);

    $groups = duplicateGroups($this->admin);

    expect($groups)->toHaveCount(1)->and($groups[0][1])->toHaveCount(3);

    $this->post(route('duplicates.dismiss'), ['people' => [$first->uuid, $second->uuid, $third->uuid]]);

    expect(duplicateGroups($this->admin))->toBe([])->and(DuplicateDismissal::query()->count())->toBe(3);
});

it('only records a check for people the viewer can open', function () {
    $first = twin($this->home);
    $second = twin($this->home);
    $outsider = User::factory()->barangayCoordinator(Barangay::factory()->create())->create();

    $this->actingAs($outsider)
        ->post(route('duplicates.dismiss'), ['people' => [$first->uuid, $second->uuid]])
        ->assertRedirect();

    expect(DuplicateDismissal::query()->count())->toBe(0);
});

it('asks for at least two people to check', function () {
    $this->actingAs($this->admin)
        ->postJson(route('duplicates.dismiss'), ['people' => [twin($this->home)->uuid]])
        ->assertJsonValidationErrors('people');
});

it('lets an administrator remove a duplicate and writes it to the history', function () {
    $keep = twin($this->home);
    $duplicate = twin($this->home);

    $this->actingAs($this->admin)
        ->delete(route('duplicates.destroy', $duplicate->uuid))
        ->assertRedirect();

    expect(Person::query()->find($duplicate->id))->toBeNull()
        ->and(Person::withTrashed()->find($duplicate->id))->not->toBeNull()
        ->and(Person::query()->find($keep->id))->not->toBeNull()
        ->and(ActivityLog::query()->where('person_id', $duplicate->id)->latest('id')->first()->description)->toBe('Removed as a duplicate')
        ->and(duplicateGroups($this->admin))->toBe([]);
});

it('does not let anyone but an administrator remove a record', function () {
    $duplicate = twin($this->home);
    $coordinator = User::factory()->barangayCoordinator($this->home)->create();

    $this->actingAs($coordinator)->delete(route('duplicates.destroy', $duplicate->uuid))->assertForbidden();

    expect(Person::query()->find($duplicate->id))->not->toBeNull();
});

it('refuses to remove someone who is part of a family', function () {
    $mother = twin($this->home);
    $child = twin($this->home, ['first_name' => 'Ana']);
    $child->forceFill(['mother_id' => $mother->id])->save();

    $this->actingAs($this->admin)
        ->deleteJson(route('duplicates.destroy', $mother->uuid))
        ->assertJsonValidationErrors('person');
    $this->deleteJson(route('duplicates.destroy', $child->uuid))->assertJsonValidationErrors('person');

    expect(Person::query()->whereKey([$mother->id, $child->id])->count())->toBe(2);
});

it('needs a signed-in account', function () {
    $this->get(route('duplicates.index'))->assertRedirect('/login');
});

it('tells the page whether the viewer may remove records', function () {
    $this->actingAs($this->admin)->get(route('duplicates.index'))->assertInertia(fn (Assert $page) => $page->where('canRemove', true));
    $this->actingAs(User::factory()->barangayCoordinator($this->home)->create())
        ->get(route('duplicates.index'))
        ->assertInertia(fn (Assert $page) => $page->where('canRemove', false));
});
