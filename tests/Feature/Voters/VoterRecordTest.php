<?php

use App\Enums\Relation;
use App\Models\ActivityLog;
use App\Models\Person;
use App\Models\User;
use App\Services\HouseholdLinker;
use Inertia\Testing\AssertableInertia as Assert;

it('sends guests to the login page', function () {
    $person = Person::factory()->create();

    $this->get(route('voters.show', $person->uuid))->assertRedirect(route('login'));
    $this->post(route('voters.visit', $person->uuid), ['visited' => true])->assertRedirect(route('login'));

    expect($person->refresh()->visited_at)->toBeNull();
});

it('shows a record with everyone in the household', function () {
    $father = Person::factory()->male()->create(['first_name' => 'Jose', 'middle_name' => null, 'last_name' => 'Reyes']);
    $mother = Person::factory()->female()->create();
    $child = Person::factory()->minor()->create();
    Person::factory()->create();
    app(HouseholdLinker::class)->link($father, $mother, Relation::Spouse);
    app(HouseholdLinker::class)->link($father->refresh(), $child, $child->sex->value === 'M' ? Relation::Son : Relation::Daughter);

    $this->actingAs(User::factory()->create())
        ->get(route('voters.show', $father->uuid))
        ->assertInertia(fn (Assert $page) => $page
            ->component('voters/show')
            ->where('record.name', 'Jose Reyes')
            ->where('record.code', sprintf('VMS-%06d', $father->id))
            ->where('record.barangay', $father->barangay->name)
            ->has('household', 3)
            ->where('household.0.spouseId', $mother->id)
            ->where('household.2.fatherId', $father->id)
            ->where('household.2.motherId', $mother->id)
            ->where('household.2.status', 'Under 18')
            ->where('list.opened', false));
});

it('does not open a stand-in parent as a record', function () {
    $placeholder = Person::factory()->create();
    $placeholder->forceFill(['is_placeholder' => true])->save();

    $this->actingAs(User::factory()->create())
        ->get(route('voters.show', $placeholder->uuid))
        ->assertNotFound();
});

it('steps through the same filtered list the record was opened from', function () {
    [$first, $second, $third] = collect(['Abad', 'Bello', 'Cruz'])
        ->map(fn (string $name): Person => Person::factory()->create(['last_name' => $name]))
        ->all();

    $this->actingAs(User::factory()->create())
        ->get(route('voters.show', [$second->uuid, 'direction' => 'desc', 'at' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('list.at', 2)
            ->where('list.total', 3)
            ->where('list.previous', $third->uuid)
            ->where('list.next', $first->uuid));
});

it('drops the position when that row now holds someone else', function () {
    $person = Person::factory()->create(['last_name' => 'Cruz']);
    Person::factory()->create(['last_name' => 'Abad']);

    $this->actingAs(User::factory()->create())
        ->get(route('voters.show', [$person->uuid, 'at' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('list.opened', true)
            ->where('list.at', null)
            ->where('list.next', null));
});

it('marks a visit once, keeps it in the history, and can take it back', function () {
    $user = User::factory()->create();
    $person = Person::factory()->create();
    $this->actingAs($user);

    $this->post(route('voters.visit', $person->uuid), ['visited' => true]);
    $this->post(route('voters.visit', $person->uuid), ['visited' => true]);

    expect($person->refresh())
        ->visited_at->not->toBeNull()
        ->updated_by->toBe($user->id)
        ->and(ActivityLog::query()->where('person_id', $person->id)->count())->toBe(1);

    $this->post(route('voters.visit', $person->uuid), ['visited' => false]);

    expect($person->refresh()->visited_at)->toBeNull();

    $this->get(route('voters.show', $person->uuid))
        ->assertInertia(fn (Assert $page) => $page
            ->has('history', 2)
            ->where('history.0.description', 'Removed the visit')
            ->where('history.0.by', $user->name));
});

it('does not mark someone who is not a voter', function () {
    $child = Person::factory()->minor()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('voters.visit', $child->uuid), ['visited' => true])
        ->assertStatus(422);

    expect($child->refresh()->visited_at)->toBeNull();
});
