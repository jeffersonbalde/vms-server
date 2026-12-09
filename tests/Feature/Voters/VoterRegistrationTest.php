<?php

use App\Enums\Affiliation;
use App\Enums\Relation;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Person;
use App\Models\User;
use App\Services\HouseholdLinker;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * What the Add voter form would send after the given changes.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function newVoter(Barangay $barangay, array $changes = []): array
{
    return [
        'first_name' => 'Maria',
        'middle_name' => 'Santos',
        'last_name' => 'Reyes',
        'sex' => 'F',
        'birthdate' => null,
        'recorded_age' => 34,
        'contact_number' => null,
        'barangay_id' => $barangay->id,
        'purok' => 3,
        'household' => 'new',
        'relative_of' => null,
        'relation' => null,
        'also_child_of_spouse' => true,
        'affiliation' => Affiliation::Neutral->value,
        'income_level' => null,
        'education' => null,
        'government_program' => null,
        'uses_social_media' => false,
        'has_consent' => true,
        'different_person' => false,
        ...$changes,
    ];
}

it('keeps guests away from adding people', function () {
    $person = Person::factory()->create();

    $this->get(route('voters.create'))->assertRedirect(route('login'));
    $this->post(route('voters.store'), newVoter($person->barangay))->assertRedirect(route('login'));
    $this->get(route('voters.duplicates'))->assertRedirect(route('login'));
    $this->get(route('voters.residents'))->assertRedirect(route('login'));
    $this->get(route('voters.household', $person->uuid))->assertRedirect(route('login'));

    expect(Person::query()->count())->toBe(1);
});

it('opens the form with the address choices', function () {
    $barangay = Barangay::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('voters.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('voters/create')
            ->where('choices.municipalities.0.barangays.0.id', $barangay->id)
            ->has('levels', 5)
            ->where('saved', null));
});

it('saves a new voter, opens the record, and notes it in the history', function () {
    $user = User::factory()->create();
    $barangay = Barangay::factory()->create();

    $response = $this->actingAs($user)->post(route('voters.store'), newVoter($barangay, ['first_name' => '  Maria   Clara ']));

    $person = Person::query()->sole();
    $response->assertRedirect(route('voters.show', $person->uuid))->assertSessionHas('saved.name', 'Maria Clara S. Reyes');
    expect($person)
        ->first_name->toBe('Maria Clara')
        ->affiliation->toBe(Affiliation::Neutral)
        ->consented_at->not->toBeNull()
        ->household_id->toBeNull()
        ->created_by->toBe($user->id)
        ->and(ActivityLog::query()->sole()->description)->toBe('Added to the list');
});

it('returns to the form when another person will be added', function () {
    $barangay = Barangay::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('voters.store'), newVoter($barangay, ['another' => true]))
        ->assertRedirect(route('voters.create'))
        ->assertSessionHas('saved.uuid', Person::query()->sole()->uuid);
});

it('records someone under 18 without an affiliation', function () {
    $barangay = Barangay::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('voters.store'), newVoter($barangay, ['birthdate' => now()->subYears(9)->toDateString(), 'recorded_age' => null]))
        ->assertSessionHasNoErrors();

    expect(Person::query()->sole())->affiliation->toBeNull();
});

it('refuses incomplete details', function (array $changes, string $field) {
    $barangay = Barangay::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('voters.store'), newVoter($barangay, $changes))
        ->assertSessionHasErrors($field);

    expect(Person::query()->count())->toBe(0);
})->with([
    'no first name' => [['first_name' => ''], 'first_name'],
    'no sex' => [['sex' => null], 'sex'],
    'neither birthdate nor age' => [['recorded_age' => null], 'recorded_age'],
    'no barangay' => [['barangay_id' => null], 'barangay_id'],
    'no purok' => [['purok' => null], 'purok'],
    'an adult without an affiliation' => [['affiliation' => null], 'affiliation'],
    'no consent' => [['has_consent' => false], 'has_consent'],
    'joining without choosing someone' => [['household' => 'join', 'relation' => 'daughter'], 'relative_of'],
    'joining without a relationship' => [['household' => 'join'], 'relation'],
]);

it('places the new person in an existing household', function () {
    $mother = Person::factory()->female()->create();
    $father = Person::factory()->male()->create();
    app(HouseholdLinker::class)->link($mother, $father, Relation::Spouse);

    $this->actingAs(User::factory()->create())
        ->post(route('voters.store'), newVoter($mother->barangay, ['household' => 'join', 'relative_of' => $mother->uuid, 'relation' => 'daughter']))
        ->assertSessionHasNoErrors();

    $daughter = Person::query()->latest('id')->first();
    expect($daughter)
        ->mother_id->toBe($mother->id)
        ->father_id->toBe($father->id)
        ->household_id->toBe($mother->refresh()->household_id)->not->toBeNull()
        ->and(ActivityLog::query()->where('person_id', $daughter->id)->orderBy('id')->pluck('description')->all())
        ->toBe(['Added to the list', "Added as daughter of {$mother->full_name}"]);
});

it('saves nothing when the family connection is refused', function () {
    $child = Person::factory()->male()->minor()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('voters.store'), newVoter($child->barangay, ['household' => 'join', 'relative_of' => $child->uuid, 'relation' => 'spouse']))
        ->assertSessionHasErrors(['relation' => 'A person under 18 cannot be recorded as a spouse.']);

    expect(Person::query()->count())->toBe(1)
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('saves a name that is already listed only after it is confirmed as a different person', function () {
    $listed = Person::factory()->create(['first_name' => 'Maria', 'middle_name' => null, 'last_name' => 'Reyes']);
    $this->actingAs(User::factory()->create());
    $form = newVoter($listed->barangay, ['first_name' => 'maria', 'last_name' => 'REYES']);

    $this->post(route('voters.store'), $form)->assertSessionHasErrors('different_person');
    expect(Person::query()->count())->toBe(1);

    $this->post(route('voters.store'), [...$form, 'different_person' => true])->assertSessionHasNoErrors();
    expect(Person::query()->count())->toBe(2);
});

it('lists possible duplicates, telling apart different middle names', function () {
    $same = Person::factory()->create(['first_name' => 'Maria', 'middle_name' => 'Santos', 'last_name' => 'Reyes']);
    $unknown = Person::factory()->create(['first_name' => 'Maria', 'middle_name' => null, 'last_name' => 'Reyes']);
    Person::factory()->create(['first_name' => 'Maria', 'middle_name' => 'Cruz', 'last_name' => 'Reyes']);
    Person::factory()->create(['first_name' => 'Marian', 'middle_name' => null, 'last_name' => 'Reyes']);

    $this->actingAs(User::factory()->create())
        ->getJson(route('voters.duplicates', ['first_name' => 'Maria', 'middle_name' => 'S', 'last_name' => 'Reyes']))
        ->assertOk()
        ->assertJsonCount(2, 'people')
        ->assertJsonPath('people.0.uuid', $same->uuid)
        ->assertJsonPath('people.1.uuid', $unknown->uuid);
});

it('suggests household members only from the chosen barangay, the same purok first', function () {
    $barangay = Barangay::factory()->create();
    $farther = Person::factory()->create(['last_name' => 'Reyes', 'first_name' => 'Ana', 'barangay_id' => $barangay->id, 'purok' => 1]);
    $nearer = Person::factory()->create(['last_name' => 'Reyes', 'first_name' => 'Zeny', 'barangay_id' => $barangay->id, 'purok' => 3]);
    Person::factory()->create(['last_name' => 'Reyes']);

    $this->actingAs(User::factory()->create())
        ->getJson(route('voters.residents', ['barangay_id' => $barangay->id, 'purok' => 3, 'q' => 'reyes']))
        ->assertOk()
        ->assertJsonCount(2, 'people')
        ->assertJsonPath('people.0.uuid', $nearer->uuid)
        ->assertJsonPath('people.1.uuid', $farther->uuid);
});
