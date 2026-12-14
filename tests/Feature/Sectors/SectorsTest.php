<?php

use App\Enums\Affiliation;
use App\Enums\Sector;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Person;
use App\Models\User;
use App\Services\VoterRecord;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->home = Barangay::factory()->create();
    $this->admin = User::factory()->administrator()->create();
    $this->person = Person::factory()->create([
        'barangay_id' => $this->home->id,
        'purok' => 1,
        'recorded_age' => 40,
        'affiliation' => Affiliation::Neutral,
    ]);
});

/** The values the edit form would send for a person, with some changed. */
function sectorForm(Person $person, array $changes = []): array
{
    return [...app(VoterRecord::class)->details($person->fresh())['form'], ...$changes];
}

it('counts a person of sixty or older as a senior citizen without anything being ticked', function () {
    $sixty = Person::factory()->create(['recorded_age' => 60]);
    $younger = Person::factory()->create(['recorded_age' => 59]);

    expect($sixty->sectorList())->toBe([Sector::Senior])
        ->and($younger->sectorList())->toBe([])
        ->and(Person::query()->inSector(Sector::Senior)->pluck('id')->all())->toBe([$sixty->id]);
});

it('ticks sectors on a record and writes the change to its history', function () {
    $this->actingAs($this->admin)
        ->putJson(route('voters.update', $this->person->uuid), sectorForm($this->person, ['sectors' => ['farmer', 'pwd']]))
        ->assertRedirect();

    expect($this->person->refresh()->sectors)->toBe(['pwd', 'farmer'])
        ->and(ActivityLog::query()->where('person_id', $this->person->id)->latest('id')->first()->description)->toContain('Sectors');
});

it('removes the ticks when none are sent, and writes nothing when nothing changed', function () {
    $this->person->update(['sectors' => ['pwd']]);
    $logged = ActivityLog::query()->count();

    $this->actingAs($this->admin)
        ->putJson(route('voters.update', $this->person->uuid), sectorForm($this->person, ['sectors' => ['pwd']]))
        ->assertRedirect();

    expect(ActivityLog::query()->count())->toBe($logged);

    $this->putJson(route('voters.update', $this->person->uuid), sectorForm($this->person, ['sectors' => []]));

    expect($this->person->refresh()->sectors)->toBeNull();
});

it('refuses a sector that does not exist and one that is worked out from the age', function (string $value) {
    $this->actingAs($this->admin)
        ->putJson(route('voters.update', $this->person->uuid), sectorForm($this->person, ['sectors' => [$value]]))
        ->assertJsonValidationErrors('sectors.0');

    expect($this->person->refresh()->sectors)->toBeNull();
})->with(['unknown' => 'astronaut', 'senior' => 'senior']);

it('shows the sectors on the record, with senior citizen added from the age', function () {
    $this->person->update(['sectors' => ['solo_parent'], 'recorded_age' => 72]);

    $this->actingAs($this->admin)
        ->get(route('voters.show', $this->person->uuid))
        ->assertInertia(fn (Assert $page) => $page
            ->where('record.sectors', [['value' => 'senior', 'label' => 'Senior citizen'], ['value' => 'solo_parent', 'label' => 'Solo parent']])
            ->where('record.form.sectors', ['solo_parent']));
});

it('narrows the Master List to one sector', function () {
    $pwd = Person::factory()->create(['barangay_id' => $this->home->id, 'recorded_age' => 40, 'sectors' => ['pwd']]);
    $senior = Person::factory()->create(['barangay_id' => $this->home->id, 'recorded_age' => 65]);

    $names = fn (string $sector) => $this->actingAs($this->admin)
        ->get(route('voters.index', ['sector' => $sector]))
        ->viewData('page')['props']['voters']['rows'];

    expect(collect($names('pwd'))->pluck('uuid')->all())->toBe([$pwd->uuid])
        ->and(collect($names('senior'))->pluck('uuid')->all())->toBe([$senior->uuid]);

    $this->getJson(route('voters.index', ['sector' => 'astronaut']))->assertJsonValidationErrors('sector');
});

it('leaves minors and the dead out of a sector list', function () {
    Person::factory()->minor()->create(['barangay_id' => $this->home->id, 'sectors' => ['pwd']]);
    Person::factory()->deceased()->create(['barangay_id' => $this->home->id, 'sectors' => ['pwd']]);

    $this->actingAs($this->admin)
        ->get(route('voters.index', ['sector' => 'pwd']))
        ->assertInertia(fn (Assert $page) => $page->where('voters.total', 0));
});

it('counts each sector on the dashboard with how many were visited', function () {
    Person::factory()->create(['barangay_id' => $this->home->id, 'recorded_age' => 40, 'sectors' => ['pwd'], 'visited_at' => now()]);
    Person::factory()->create(['barangay_id' => $this->home->id, 'recorded_age' => 40, 'sectors' => ['pwd', 'farmer']]);
    Person::factory()->create(['barangay_id' => $this->home->id, 'recorded_age' => 80, 'visited_at' => now()]);

    $this->actingAs($this->admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly('details', fn (Assert $reload) => $reload
            ->where('details.sectors.0.sector', 'senior')
            ->where('details.sectors.0.total', 1)
            ->where('details.sectors.0.done', 1)
            ->where('details.sectors.1.sector', 'pwd')
            ->where('details.sectors.1.total', 2)
            ->where('details.sectors.1.done', 1)
            ->where('details.sectors.4.sector', 'farmer')
            ->where('details.sectors.4.total', 1)
            ->where('details.sectors.4.done', 0)));
});

it('lets a purok president tick sectors from the app without losing them on a later edit', function () {
    $president = User::factory()->purokPresident($this->home, 1)->create();
    $token = $president->createToken('Test phone', ['app'], now()->addDay())->plainTextToken;
    app('auth')->forgetGuards();

    $this->withToken($token)
        ->putJson("/api/v1/voters/{$this->person->uuid}", ['sectors' => ['pwd']])
        ->assertOk();

    expect($this->person->refresh()->sectors)->toBe(['pwd']);

    $this->putJson("/api/v1/voters/{$this->person->uuid}", ['contact_number' => '09170000000'])->assertOk();

    expect($this->person->refresh()->sectors)->toBe(['pwd']);
});

it('sends the sectors of each person to the app', function () {
    $president = User::factory()->purokPresident($this->home, 1)->create();
    $this->person->update(['sectors' => ['indigenous']]);
    $token = $president->createToken('Test phone', ['app'], now()->addDay())->plainTextToken;
    app('auth')->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/snapshot')
        ->assertOk()
        ->assertJsonPath('data.choices.sectors.0', ['value' => 'pwd', 'label' => 'PWD'])
        ->assertJsonPath('data.records.0.form.sectors', ['indigenous'])
        ->assertJsonPath('data.records.0.record.sectors.0.value', 'indigenous');
});
