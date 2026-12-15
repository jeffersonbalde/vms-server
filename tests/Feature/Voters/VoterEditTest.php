<?php

use App\Enums\Affiliation;
use App\Enums\Relation;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Person;
use App\Models\User;
use App\Services\HouseholdLinker;
use App\Services\VoterRecord;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * What the edit form would send for a person after the given changes.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function editForm(Person $person, array $changes = []): array
{
    return [...app(VoterRecord::class)->details($person->fresh())['form'], ...$changes];
}

function connect(Person $person, Person $relative, Relation $relation): void
{
    app(HouseholdLinker::class)->link($person->fresh(), $relative->fresh(), $relation);
}

it('keeps guests from changing anything', function () {
    [$person, $other] = Person::factory()->count(2)->create();

    $this->put(route('voters.update', $person->uuid), editForm($person, ['first_name' => 'Changed']))->assertRedirect(route('login'));
    $this->get(route('voters.relatives', $person->uuid))->assertRedirect(route('login'));
    $this->post(route('voters.links.store', $person->uuid))->assertRedirect(route('login'));
    $this->delete(route('voters.links.destroy', [$person->uuid, $other->uuid]))->assertRedirect(route('login'));

    expect($person->fresh()->first_name)->toBe($person->first_name);
});

it('saves changes and writes what changed to the history', function () {
    $user = User::factory()->create();
    $person = Person::factory()->create(['affiliation' => Affiliation::Neutral, 'contact_number' => null]);

    $this->actingAs($user)
        ->put(route('voters.update', $person->uuid), editForm($person, ['contact_number' => '09170000001', 'affiliation' => 0]))
        ->assertSessionHasNoErrors();

    expect($person->refresh())
        ->contact_number->toBe('09170000001')
        ->affiliation->toBe(Affiliation::GroupOneFirm)
        ->updated_by->toBe($user->id)
        ->and(ActivityLog::query()->sole()->description)->toBe('Updated: Contact, Affiliation (Neutral to Red Advocate)');
});

it('asks before a rename gives someone the name of another person on the list', function () {
    $user = User::factory()->create();
    $barangay = Barangay::factory()->create();
    Person::factory()->create(['first_name' => 'Ramon', 'last_name' => 'Abad', 'middle_name' => null, 'barangay_id' => $barangay->id]);
    $person = Person::factory()->create(['first_name' => 'Rolando', 'last_name' => 'Abad', 'barangay_id' => $barangay->id]);
    $rename = editForm($person, ['first_name' => 'ramon', 'middle_name' => null]);

    $this->actingAs($user)->put(route('voters.update', $person->uuid), $rename)->assertSessionHasErrors('different_person');
    expect($person->fresh()->first_name)->toBe('Rolando');

    $this->put(route('voters.update', $person->uuid), [...$rename, 'different_person' => true])->assertSessionHasNoErrors();
    expect($person->fresh()->first_name)->toBe('ramon');
});

it('does not ask about a name when the name was not changed', function () {
    $barangay = Barangay::factory()->create();
    [$person] = Person::factory()->count(2)->create(['first_name' => 'Ramon', 'last_name' => 'Abad', 'middle_name' => null, 'barangay_id' => $barangay->id]);

    $this->actingAs(User::factory()->create())
        ->put(route('voters.update', $person->uuid), editForm($person, ['contact_number' => '09170000002', 'middle_name' => 'Cruz']))
        ->assertSessionHasNoErrors();

    expect($person->fresh()->contact_number)->toBe('09170000002');
});

it('keeps a person from being warned about their own name', function () {
    $person = Person::factory()->create(['first_name' => 'Ramon', 'last_name' => 'Abad', 'middle_name' => null]);

    $this->actingAs(User::factory()->create())
        ->put(route('voters.update', $person->uuid), editForm($person, ['first_name' => ' RAMON ']))
        ->assertSessionHasNoErrors();
});

it('adds nothing to the history when nothing changed', function () {
    $person = Person::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('voters.update', $person->uuid), editForm($person))
        ->assertSessionHasNoErrors();

    expect(ActivityLog::query()->count())->toBe(0);
});

it('stops counting a person as a voter once the birthdate puts them under 18', function () {
    $person = Person::factory()->create(['recorded_age' => 30, 'is_leader' => true]);
    $birthdate = now()->subYears(10)->toDateString();

    $this->actingAs(User::factory()->create())
        ->put(route('voters.update', $person->uuid), editForm($person, ['birthdate' => $birthdate]));

    expect($person->refresh())
        ->birthdate->toDateString()->toBe($birthdate)
        ->recorded_age->toBeNull()
        ->affiliation->toBeNull()
        ->is_leader->toBeFalse();
});

it('refuses incomplete or impossible details', function (array $changes, string $field) {
    $person = Person::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('voters.update', $person->uuid), editForm($person, $changes))
        ->assertSessionHasErrors($field);

    expect(ActivityLog::query()->count())->toBe(0);
})->with([
    'no last name' => [['last_name' => ''], 'last_name'],
    'neither birthdate nor age' => [['birthdate' => null, 'recorded_age' => null], 'recorded_age'],
    'a birthdate in the future' => [['birthdate' => '2999-01-01'], 'birthdate'],
    'a barangay that does not exist' => [['barangay_id' => 999999], 'barangay_id'],
    'no purok' => [['purok' => ''], 'purok'],
]);

it('does not let a change contradict the family connections', function () {
    $husband = Person::factory()->male()->create();
    $wife = Person::factory()->female()->create();
    $child = Person::factory()->male()->minor()->create();
    connect($husband, $wife, Relation::Spouse);
    connect($husband, $child, Relation::Son);
    $this->actingAs(User::factory()->create());

    $this->put(route('voters.update', $husband->uuid), editForm($husband, ['sex' => 'F']))->assertSessionHasErrors('sex');
    $this->put(route('voters.update', $wife->uuid), editForm($wife, ['recorded_age' => 12]))->assertSessionHasErrors('recorded_age');

    expect($husband->fresh()->sex->value)->toBe('M');
});

it('sends the form choices only when they are asked for', function () {
    $person = Person::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->get(route('voters.show', $person->uuid))
        ->assertInertia(fn (Assert $page) => $page->missing('editChoices'));

    $this->get(route('voters.show', $person->uuid), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => Inertia::getVersion(),
        'X-Inertia-Partial-Component' => 'voters/show',
        'X-Inertia-Partial-Data' => 'editChoices',
    ])
        ->assertJsonPath('props.editChoices.municipalities.0.barangays.0.id', $person->barangay_id)
        ->assertJsonPath('props.editChoices.programs.1.label', '4Ps');
});

it('suggests only people who fit the relationship, neighbors first', function () {
    $person = Person::factory()->male()->create(['last_name' => 'Reyes']);
    $neighbor = Person::factory()->female()->create(['last_name' => 'Reyes', 'first_name' => 'Zeny', 'barangay_id' => $person->barangay_id]);
    $distant = Person::factory()->female()->create(['last_name' => 'Reyes', 'first_name' => 'Ana', 'barangay_id' => Barangay::factory()]);
    Person::factory()->male()->create(['last_name' => 'Reyes']);

    $this->actingAs(User::factory()->create())
        ->getJson(route('voters.relatives', [$person->uuid, 'relation' => 'mother', 'q' => 'rey']))
        ->assertOk()
        ->assertJsonCount(2, 'people')
        ->assertJsonPath('people.0.uuid', $neighbor->uuid)
        ->assertJsonPath('people.1.uuid', $distant->uuid);
});

it('links someone on the list and notes it on both records', function () {
    $husband = Person::factory()->male()->create();
    $wife = Person::factory()->female()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('voters.links.store', $husband->uuid), ['relative' => $wife->uuid, 'relation' => 'spouse', 'also_child_of_spouse' => false])
        ->assertSessionHasNoErrors();

    expect($husband->refresh()->spouse_id)->toBe($wife->id)
        ->and($husband->household_id)->toBe($wife->refresh()->household_id)->not->toBeNull()
        ->and(ActivityLog::query()->orderBy('id')->pluck('person_id')->all())->toBe([$husband->id, $wife->id]);
});

it('explains why a connection is refused', function () {
    $man = Person::factory()->male()->create();
    $child = Person::factory()->female()->minor()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('voters.links.store', $man->uuid), ['relative' => $child->uuid, 'relation' => 'spouse', 'also_child_of_spouse' => false])
        ->assertSessionHasErrors(['link' => 'A person under 18 cannot be recorded as a spouse.']);

    expect($man->refresh()->spouse_id)->toBeNull()
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('removes a direct link', function () {
    $husband = Person::factory()->male()->create();
    $wife = Person::factory()->female()->create();
    connect($husband, $wife, Relation::Spouse);

    $this->actingAs(User::factory()->create())
        ->delete(route('voters.links.destroy', [$husband->uuid, $wife->uuid]))
        ->assertSessionHasNoErrors();

    expect($husband->refresh())->spouse_id->toBeNull()->household_id->toBeNull()
        ->and($wife->refresh()->spouse_id)->toBeNull();
});

it('separates brothers joined only by an unrecorded parent', function () {
    [$first, $second] = Person::factory()->male()->count(2)->create();
    connect($first, $second, Relation::Brother);

    $this->actingAs(User::factory()->create())
        ->delete(route('voters.links.destroy', [$first->uuid, $second->uuid]))
        ->assertSessionHasNoErrors();

    expect($first->refresh())->father_id->toBeNull()->household_id->toBeNull()
        ->and($second->refresh()->father_id)->toBeNull()
        ->and(Person::query()->where('is_placeholder', true)->count())->toBe(0);
});

it('keeps the others together when one of three siblings is separated', function () {
    [$first, $second, $third] = Person::factory()->male()->count(3)->create();
    connect($first, $second, Relation::Brother);
    connect($first, $third, Relation::Brother);

    $this->actingAs(User::factory()->create())
        ->delete(route('voters.links.destroy', [$first->uuid, $third->uuid]));

    expect($third->refresh()->father_id)->toBeNull()
        ->and($first->refresh()->father_id)->toBe($second->refresh()->father_id)->not->toBeNull();
});

it('does not separate siblings who share a recorded parent', function () {
    $mother = Person::factory()->female()->create();
    [$first, $second] = Person::factory()->male()->count(2)->create();
    connect($mother, $first, Relation::Son);
    connect($mother, $second, Relation::Son);

    $this->actingAs(User::factory()->create())
        ->delete(route('voters.links.destroy', [$first->uuid, $second->uuid]))
        ->assertSessionHasErrors('link');

    expect($second->refresh()->mother_id)->toBe($mother->id);
});
