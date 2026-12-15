<?php

use App\Enums\Affiliation;
use App\Enums\Relation;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Person;
use App\Models\User;
use App\Services\HouseholdLinker;

beforeEach(function () {
    $this->home = Barangay::factory()->create(['name' => 'Alegria']);
    $this->president = User::factory()->purokPresident($this->home, 1)->create(['username' => 'maria.lopez', 'name' => 'Maria Lopez']);

    $live = fn (string $lastName, int $purok, array $attributes = []): Person => Person::factory()->male()->create([
        'first_name' => 'Ramon',
        'middle_name' => null,
        'last_name' => $lastName,
        'barangay_id' => $this->home->id,
        'purok' => $purok,
        'affiliation' => Affiliation::Neutral,
        ...$attributes,
    ]);

    $this->voter = $live('Abad', 1);
    $this->child = $live('Bello', 1, ['recorded_age' => 10, 'affiliation' => null]);
    $this->outsider = $live('Cruz', 2, ['affiliation' => Affiliation::GroupOneFirm, 'visited_at' => now()]);
});

/**
 * A request carrying the token of a signed-in phone, checked afresh.
 */
function asPhone(User $user): mixed
{
    $token = $user->createToken('Test phone', ['app'], now()->addDay())->plainTextToken;
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

it('signs a purok president in with a token that works', function (string $login) {
    $this->president->update(['email' => 'maria@vms.test']);

    $token = $this->postJson(route('api.login'), ['login' => $login, 'password' => 'password', 'device_name' => 'Pixel'])
        ->assertCreated()
        ->json('data.token');

    $this->withToken($token)->getJson(route('api.purok'))->assertOk()->assertJsonPath('data.user.name', 'Maria Lopez');

    expect($this->president->tokens()->sole())
        ->name->toBe('Pixel')
        ->expires_at->not->toBeNull();
})->with([
    'by username' => ['maria.lopez'],
    'by username as a phone keyboard types it' => [' Maria.Lopez'],
    'by email' => ['maria@vms.test'],
]);

it('refuses a sign-in that should not happen', function (Closure $arrange, string $password) {
    $arrange($this->president);

    $this->postJson(route('api.login'), ['login' => 'maria.lopez', 'password' => $password])
        ->assertJsonValidationErrorFor('login');

    expect($this->president->tokens()->count())->toBe(0);
})->with([
    'a wrong password' => [fn () => null, 'not-the-password'],
    'a deactivated account' => [fn (User $user) => $user->forceFill(['is_active' => false])->save(), 'password'],
    'an administrator, who works on the website' => [fn (User $user) => $user->forceFill(['role' => 'administrator'])->save(), 'password'],
]);

it('slows down someone guessing passwords', function () {
    foreach (range(1, 5) as $attempt) {
        $this->postJson(route('api.login'), ['login' => 'maria.lopez', 'password' => 'guess']);
    }

    $this->postJson(route('api.login'), ['login' => 'maria.lopez', 'password' => 'password'])
        ->assertJsonValidationErrorFor('login');

    expect($this->president->tokens()->count())->toBe(0);
});

it('answers a phone without a token with a refusal, never a redirect', function () {
    $this->get('/api/v1/purok')->assertUnauthorized();
    $this->get('/api/v1/voters/'.$this->voter->uuid)->assertUnauthorized();
    $this->post('/api/v1/voters/'.$this->voter->uuid.'/visit')->assertUnauthorized();
    $this->post('/api/v1/logout')->assertUnauthorized();
});

it('turns away an expired token', function () {
    $token = $this->president->createToken('Old phone', ['app'], now()->subMinute())->plainTextToken;

    $this->withToken($token)->getJson(route('api.purok'))->assertUnauthorized();
});

it('shows the purok of the president only', function () {
    asPhone($this->president)
        ->getJson(route('api.purok'))
        ->assertOk()
        ->assertJsonPath('data.area', ['purok' => '1', 'barangay' => 'Alegria', 'municipality' => $this->home->municipality->name])
        ->assertJsonPath('data.totals', ['voters' => 1, 'visited' => 0, 'forVisit' => 1])
        ->assertJsonCount(2, 'data.people')
        ->assertJsonPath('data.people.0.name', 'Abad, Ramon')
        ->assertJsonPath('data.people.1.status', 'Under 18')
        ->assertJsonCount(5, 'data.levels');
});

it('shows a record with its household, hiding relatives outside the purok', function () {
    app(HouseholdLinker::class)->link($this->voter, $this->outsider, Relation::Brother);

    $response = asPhone($this->president)
        ->getJson(route('api.voters.show', $this->voter->uuid))
        ->assertOk()
        ->assertJsonPath('data.record.name', 'Ramon Abad')
        ->assertJsonPath('data.record.barangay', 'Alegria')
        ->assertJsonMissingPath('data.record.form');

    expect(collect($response->json('data.household'))->firstWhere('uuid', $this->outsider->uuid))
        ->toMatchArray(['outside' => true, 'affiliation' => null, 'visited' => false, 'status' => 'Outside your area']);
});

it('keeps records outside the purok closed', function () {
    $phone = asPhone($this->president);

    $phone->getJson(route('api.voters.show', $this->outsider->uuid))->assertForbidden();
    $phone->postJson(route('api.voters.visit', $this->outsider->uuid), ['visited' => false])->assertForbidden();

    expect($this->outsider->refresh()->visited_at)->not->toBeNull();
});

it('records a visit made from the phone', function () {
    $phone = asPhone($this->president);

    $phone->postJson(route('api.voters.visit', $this->voter->uuid), ['visited' => true])
        ->assertOk()
        ->assertJsonPath('data.record.visited', true);
    $phone->postJson(route('api.voters.visit', $this->voter->uuid), ['visited' => true])->assertOk();

    expect($this->voter->refresh()->visited_at)->not->toBeNull()
        ->and(ActivityLog::query()->sole())
        ->description->toBe('Marked as visited')
        ->user_id->toBe($this->president->id);

    $phone->postJson(route('api.voters.visit', $this->voter->uuid), ['visited' => false])
        ->assertJsonPath('data.record.visited', false);
    $phone->postJson(route('api.voters.visit', $this->child->uuid), ['visited' => true])->assertUnprocessable();
});

it('signs out one phone and keeps the others', function () {
    $this->president->createToken('Other phone');

    asPhone($this->president)->postJson(route('api.logout'))->assertNoContent();

    expect($this->president->tokens()->pluck('name')->all())->toBe(['Other phone']);
});

it('signs the phones out when the account may no longer use the app', function () {
    $phone = asPhone($this->president);
    $this->president->forceFill(['is_active' => false])->save();

    $phone->getJson(route('api.purok'))->assertUnauthorized();

    expect($this->president->tokens()->count())->toBe(0);
});

it('signs the phones out when an administrator sets a new password', function () {
    $this->president->createToken('Phone');

    $this->actingAs(User::factory()->create())->put(route('users.update', $this->president), [
        'name' => 'Maria Lopez',
        'username' => 'maria.lopez',
        'email' => $this->president->email,
        'password' => 'a-brand-new-password',
        'role' => 'purok_president',
        'municipality_id' => $this->home->municipality_id,
        'barangay_id' => $this->home->id,
        'purok' => 1,
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    expect($this->president->tokens()->count())->toBe(0);
});

it('signs the phones out when the password is changed on the website', function () {
    $this->president->createToken('Phone');

    $this->actingAs($this->president)->put(route('password.update'), [
        'current_password' => 'password',
        'password' => 'a-brand-new-password',
        'password_confirmation' => 'a-brand-new-password',
    ])->assertSessionHasNoErrors();

    expect($this->president->tokens()->count())->toBe(0);
});

/**
 * What the app sends when the three register steps are saved.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function newResident(array $changes = []): array
{
    return [
        'first_name' => 'Ana',
        'middle_name' => 'Cruz',
        'last_name' => 'Reyes',
        'sex' => 'F',
        'birthdate' => '1995-03-14',
        'recorded_age' => null,
        'contact_number' => null,
        'household' => 'new',
        'relative_of' => null,
        'relation' => null,
        'also_child_of_spouse' => false,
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

it('gives the app the lists for registering', function () {
    asPhone($this->president)
        ->getJson(route('api.voters.create'))
        ->assertOk()
        ->assertJsonCount(5, 'data.levels')
        ->assertJsonCount(3, 'data.incomeLevels')
        ->assertJsonCount(4, 'data.educationLevels')
        ->assertJsonCount(5, 'data.programs')
        ->assertJsonMissingPath('data.municipalities');
});

it('registers a voter in the president’s own purok, whatever the phone says', function () {
    $response = asPhone($this->president)
        ->postJson(route('api.voters.store'), newResident(['barangay_id' => Barangay::factory()->create()->id, 'purok' => 9]))
        ->assertCreated()
        ->assertJsonPath('data.record.name', 'Ana C. Reyes')
        ->assertJsonPath('data.record.isActiveVoter', true)
        ->assertJsonPath('data.record.visited', false);

    expect(Person::query()->where('uuid', $response->json('data.record.uuid'))->sole())
        ->barangay_id->toBe($this->home->id)
        ->purok->toBe('1')
        ->consented_at->not->toBeNull()
        ->created_by->toBe($this->president->id)
        ->and(ActivityLog::query()->sole()->description)->toBe('Added to the list');
});

it('places a new person in the household of someone in the purok', function () {
    $response = asPhone($this->president)
        ->postJson(route('api.voters.store'), newResident([
            'birthdate' => null,
            'recorded_age' => 8,
            'affiliation' => null,
            'household' => 'join',
            'relative_of' => $this->voter->uuid,
            'relation' => 'daughter',
        ]))
        ->assertCreated()
        ->assertJsonPath('data.record.status', 'Under 18')
        ->assertJsonCount(2, 'data.household');

    expect(Person::query()->where('uuid', $response->json('data.record.uuid'))->sole()->father_id)->toBe($this->voter->id);
});

it('refuses a registration that should not be saved', function (Closure $changes, string $field) {
    $count = Person::query()->count();

    asPhone($this->president)
        ->postJson(route('api.voters.store'), newResident($changes($this)))
        ->assertJsonValidationErrorFor($field);

    expect(Person::query()->count())->toBe($count);
})->with([
    'no consent' => [fn () => ['has_consent' => false], 'has_consent'],
    'a voter without a group' => [fn () => ['affiliation' => null], 'affiliation'],
    'a relative outside the purok' => [fn ($test) => ['household' => 'join', 'relative_of' => $test->outsider->uuid, 'relation' => 'sister'], 'relative_of'],
    'a family link that cannot be true' => [fn ($test) => ['household' => 'join', 'relative_of' => $test->child->uuid, 'relation' => 'spouse'], 'relation'],
    'a name already on the list' => [fn () => ['first_name' => 'Ramon', 'middle_name' => null, 'last_name' => 'Abad', 'sex' => 'M'], 'different_person'],
]);

it('shows who in the purok already has the name being typed', function () {
    $phone = asPhone($this->president);

    $phone->getJson(route('api.voters.duplicates', ['first_name' => 'ramon', 'last_name' => 'abad']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Abad, Ramon');
    $phone->getJson(route('api.voters.duplicates', ['first_name' => 'Ramon', 'last_name' => 'Cruz']))
        ->assertJsonCount(0, 'data');
    $phone->getJson(route('api.voters.duplicates', ['first_name' => 'Ramon', 'last_name' => 'Abad', 'except' => $this->voter->uuid]))
        ->assertJsonCount(0, 'data');
});

it('keeps registering closed to a phone without a token', function () {
    $this->post('/api/v1/voters', newResident())->assertUnauthorized();
    $this->get('/api/v1/voters/choices')->assertUnauthorized();
    $this->get('/api/v1/voters/duplicates?first_name=Ramon&last_name=Abad')->assertUnauthorized();
});

/**
 * What the app sends back after loading a record into its edit screen.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function editedRecord(User $president, Person $person, array $changes = []): array
{
    return [...asPhone($president)->getJson(route('api.voters.edit', $person->uuid))->json('data.form'), ...$changes];
}

it('gives the edit screen the stored values without the address', function () {
    asPhone($this->president)
        ->getJson(route('api.voters.edit', $this->voter->uuid))
        ->assertOk()
        ->assertJsonPath('data.name', 'Ramon Abad')
        ->assertJsonPath('data.form.last_name', 'Abad')
        ->assertJsonPath('data.form.affiliation', Affiliation::Neutral->value)
        ->assertJsonMissingPath('data.form.barangay_id')
        ->assertJsonMissingPath('data.form.purok');
});

it('saves a change made on the phone without moving the person', function () {
    $body = editedRecord($this->president, $this->voter, [
        'contact_number' => '0912 000 0000',
        'affiliation' => Affiliation::GroupOneFirm->value,
        'is_leader' => true,
        'barangay_id' => Barangay::factory()->create()->id,
        'purok' => 9,
    ]);

    asPhone($this->president)
        ->putJson(route('api.voters.update', $this->voter->uuid), $body)
        ->assertOk()
        ->assertJsonPath('data.record.contact', '0912 000 0000')
        ->assertJsonPath('data.record.isLeader', true);

    expect($this->voter->refresh())
        ->barangay_id->toBe($this->home->id)
        ->purok->toBe('1')
        ->affiliation->toBe(Affiliation::GroupOneFirm)
        ->updated_by->toBe($this->president->id)
        ->and(ActivityLog::query()->sole()->description)->toStartWith('Updated: ');
});

it('writes no history when nothing was changed', function () {
    $this->voter->forceFill(['consented_at' => now()])->save();
    $body = editedRecord($this->president, $this->voter);

    asPhone($this->president)->putJson(route('api.voters.update', $this->voter->uuid), $body)->assertOk();

    expect(ActivityLog::query()->count())->toBe(0);
});

it('asks before an edit on the phone gives someone another person\'s name', function () {
    Person::factory()->create(['first_name' => 'Pedro', 'last_name' => 'Abad', 'middle_name' => null, 'barangay_id' => $this->home->id, 'purok' => 1]);
    $body = editedRecord($this->president, $this->voter, ['first_name' => 'Pedro', 'middle_name' => null]);

    asPhone($this->president)
        ->putJson(route('api.voters.update', $this->voter->uuid), $body)
        ->assertJsonValidationErrorFor('different_person');
    expect($this->voter->refresh()->first_name)->toBe('Ramon');

    asPhone($this->president)
        ->putJson(route('api.voters.update', $this->voter->uuid), [...$body, 'different_person' => true])
        ->assertOk();
    expect($this->voter->refresh()->first_name)->toBe('Pedro');
});

it('refuses a change that contradicts the family on record', function () {
    $wife = Person::factory()->female()->create(['barangay_id' => $this->home->id, 'purok' => 1]);
    app(HouseholdLinker::class)->link($this->voter, $wife, Relation::Spouse);

    $body = editedRecord($this->president, $this->voter->refresh(), ['birthdate' => null, 'recorded_age' => 12]);

    asPhone($this->president)
        ->putJson(route('api.voters.update', $this->voter->uuid), $body)
        ->assertJsonValidationErrorFor('recorded_age');

    expect($this->voter->refresh()->age)->toBeGreaterThanOrEqual(18);
});

it('keeps records outside the purok closed to editing', function () {
    $phone = asPhone($this->president);

    $phone->getJson(route('api.voters.edit', $this->outsider->uuid))->assertForbidden();
    $phone->putJson(route('api.voters.update', $this->outsider->uuid), ['first_name' => 'Changed'])->assertForbidden();

    expect($this->outsider->refresh()->first_name)->toBe('Ramon');
});

it('keeps editing closed to a phone without a token', function () {
    $this->get('/api/v1/voters/'.$this->voter->uuid.'/edit')->assertUnauthorized();
    $this->put('/api/v1/voters/'.$this->voter->uuid)->assertUnauthorized();
});

it('gives the phone a copy of its purok to keep', function () {
    app(HouseholdLinker::class)->link($this->voter, $this->child, Relation::Son);
    app(HouseholdLinker::class)->link($this->voter, $this->outsider, Relation::Brother);

    $response = asPhone($this->president)
        ->getJson(route('api.snapshot'))
        ->assertOk()
        ->assertJsonPath('data.userId', $this->president->id)
        ->assertJsonPath('data.area.purok', '1')
        ->assertJsonCount(5, 'data.choices.levels')
        ->assertJsonCount(2, 'data.records')
        ->assertJsonPath('data.records.0.record.name', 'Ramon Abad')
        ->assertJsonPath('data.records.0.form.last_name', 'Abad')
        ->assertJsonMissingPath('data.records.0.record.form')
        ->assertJsonMissingPath('data.records.0.form.barangay_id');

    $household = collect($response->json('data.records.0.household'));

    expect($household->pluck('uuid'))->toContain($this->child->uuid, $this->outsider->uuid)
        ->and($household->firstWhere('uuid', $this->outsider->uuid))->toMatchArray(['outside' => true, 'affiliation' => null])
        ->and($response->json('data.records.1.household'))->toBe($response->json('data.records.0.household'));
});

it('saves a registration only once however often the phone sends it', function () {
    $body = newResident(['uuid' => '5f0c9f0e-2a2b-4d0e-9a6f-0d3f2b1c4a55']);
    $count = Person::query()->count();
    $phone = asPhone($this->president);

    $phone->postJson(route('api.voters.store'), $body)->assertCreated()->assertJsonPath('data.record.uuid', $body['uuid']);
    $phone->postJson(route('api.voters.store'), $body)->assertOk()->assertJsonPath('data.record.uuid', $body['uuid']);

    expect(Person::query()->count())->toBe($count + 1)
        ->and(ActivityLog::query()->count())->toBe(1);
});

it('refuses a name tag that belongs to someone else’s record', function () {
    asPhone($this->president)
        ->postJson(route('api.voters.store'), newResident(['uuid' => $this->outsider->uuid]))
        ->assertJsonValidationErrorFor('uuid');
});

it('changes only what the phone sends, keeping newer work from the website', function () {
    $this->voter->forceFill(['affiliation' => Affiliation::GroupOneFirm])->save();

    asPhone($this->president)
        ->putJson(route('api.voters.update', $this->voter->uuid), ['contact_number' => '0912 111 2222'])
        ->assertOk();

    expect($this->voter->refresh())
        ->contact_number->toBe('0912 111 2222')
        ->affiliation->toBe(Affiliation::GroupOneFirm)
        ->first_name->toBe('Ramon');
});

it('keeps the time a visit happened, never one in the future', function (string $at, string $expected) {
    $this->travelTo('2026-12-04 15:00:00');

    asPhone($this->president)
        ->postJson(route('api.voters.visit', $this->voter->uuid), ['visited' => true, 'at' => $at])
        ->assertOk();

    expect($this->voter->refresh()->visited_at->utc()->format('Y-m-d H:i'))->toBe($expected);
})->with([
    'earlier that day, without a signal' => ['2026-12-04T09:30:00Z', '2026-12-04 09:30'],
    'from a phone whose clock is ahead' => ['2027-01-01T00:00:00Z', '2026-12-04 15:00'],
]);

it('keeps the copy of the purok closed to a phone without a token', function () {
    $this->get('/api/v1/snapshot')->assertUnauthorized();
});

it('works the same for a purok named with letters', function () {
    $president = User::factory()->purokPresident($this->home, '1-A')->create();
    $phone = asPhone($president);

    $uuid = $phone->postJson(route('api.voters.store'), newResident())
        ->assertCreated()
        ->assertJsonPath('data.record.purok', '1-A')
        ->json('data.record.uuid');

    $phone->putJson(route('api.voters.update', $uuid), ['contact_number' => '0917 000 0000'])->assertOk();
    $phone->getJson(route('api.snapshot'))
        ->assertJsonPath('data.area.purok', '1-A')
        ->assertJsonCount(1, 'data.records');
});
