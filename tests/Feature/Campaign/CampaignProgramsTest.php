<?php

use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\CampaignProgram;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->town = Municipality::factory()->create(['name' => 'Aurora']);
    $this->home = Barangay::factory()->create(['municipality_id' => $this->town->id, 'name' => 'Alegria']);
    $this->far = Barangay::factory()->create(['municipality_id' => Municipality::factory()->create(['name' => 'Bayog'])->id]);
});

/**
 * What the program form would send.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function programForm(Barangay $barangay, array $changes = []): array
{
    return [
        'name' => 'Pulong-pulong with farmers',
        'held_on' => '2026-11-20',
        'barangay_id' => $barangay->id,
        ...$changes,
    ];
}

it('sends guests to the login page', function () {
    $program = CampaignProgram::factory()->create(['barangay_id' => $this->home->id]);
    $person = Person::factory()->create(['barangay_id' => $this->home->id]);

    $this->get(route('campaign.index'))->assertRedirect(route('login'));
    $this->get(route('campaign.create'))->assertRedirect(route('login'));
    $this->post(route('campaign.store'))->assertRedirect(route('login'));
    $this->get(route('campaign.show', $program->uuid))->assertRedirect(route('login'));
    $this->put(route('campaign.update', $program->uuid))->assertRedirect(route('login'));
    $this->delete(route('campaign.destroy', $program->uuid))->assertRedirect(route('login'));
    $this->post(route('campaign.join', [$program->uuid, $person->uuid]))->assertRedirect(route('login'));
    $this->delete(route('campaign.leave', [$program->uuid, $person->uuid]))->assertRedirect(route('login'));
});

it('lists the programs newest first with how many joined', function () {
    $older = CampaignProgram::factory()->create(['barangay_id' => $this->home->id, 'held_on' => '2026-10-01', 'name' => 'Older']);
    CampaignProgram::factory()->create(['barangay_id' => $this->far->id, 'held_on' => '2026-11-01', 'name' => 'Newer']);
    $older->people()->attach(Person::factory()->count(2)->create(['barangay_id' => $this->home->id]));

    $this->actingAs(User::factory()->create())
        ->get(route('campaign.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('campaign/index')
            ->has('programs', 2)
            ->where('programs.0.name', 'Newer')
            ->where('programs.0.date', '2026-11-01')
            ->where('programs.0.joined', 0)
            ->where('programs.1.name', 'Older')
            ->where('programs.1.barangay', 'Alegria')
            ->where('programs.1.municipality', 'Aurora')
            ->where('programs.1.joined', 2));
});

it('filters the programs by municipality', function () {
    CampaignProgram::factory()->create(['barangay_id' => $this->home->id, 'name' => 'Here']);
    CampaignProgram::factory()->create(['barangay_id' => $this->far->id, 'name' => 'There']);
    Municipality::factory()->create(['name' => 'Nothing held']);

    $this->actingAs(User::factory()->create())
        ->get(route('campaign.index', ['municipality' => $this->town->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('programs', 1)
            ->where('programs.0.name', 'Here')
            ->has('municipalities', 2));
});

it('adds a program, notes it in the history and opens it', function () {
    $admin = User::factory()->create();

    $response = $this->actingAs($admin)
        ->post(route('campaign.store'), programForm($this->home, ['name' => '  Pulong-pulong   with farmers ']));

    $program = CampaignProgram::query()->sole();
    $response->assertRedirect(route('campaign.show', $program->uuid))->assertSessionHas('saved');

    expect($program)
        ->name->toBe('Pulong-pulong with farmers')
        ->held_on->toDateString()->toBe('2026-11-20')
        ->barangay_id->toBe($this->home->id)
        ->created_by->toBe($admin->id)
        ->and(ActivityLog::query()->sole()->description)->toBe('Added the campaign program: Pulong-pulong with farmers');
});

it('refuses an incomplete or impossible program', function (array $changes, string $field) {
    $this->actingAs(User::factory()->create())
        ->post(route('campaign.store'), programForm($this->home, $changes))
        ->assertSessionHasErrors($field);

    expect(CampaignProgram::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => '   '], 'name'],
    'a name that could be a formula' => [['name' => '=SUM(A1)'], 'name'],
    'a name that is too long' => [['name' => str_repeat('a', 151)], 'name'],
    'no date' => [['held_on' => ''], 'held_on'],
    'a date that is not one' => [['held_on' => '2026-02-31'], 'held_on'],
    'a date years ahead' => [['held_on' => '2099-01-01'], 'held_on'],
    'no barangay' => [['barangay_id' => ''], 'barangay_id'],
    'a barangay that does not exist' => [['barangay_id' => 999999], 'barangay_id'],
    'a purok that is not a name or a number' => [['purok' => '=1+1'], 'purok'],
    'a purok that is too long' => [['purok' => str_repeat('a', 31)], 'purok'],
]);

it('records the purok where a program is held, or none for the whole barangay', function (string $typed, ?string $stored) {
    $this->actingAs(User::factory()->create())
        ->post(route('campaign.store'), programForm($this->home, ['purok' => $typed]))
        ->assertSessionHasNoErrors();

    $program = CampaignProgram::query()->sole();

    expect($program->purok)->toBe($stored);

    $this->get(route('campaign.index'))->assertInertia(fn (Assert $page) => $page->where('programs.0.purok', $stored));
    $this->get(route('campaign.show', $program->uuid))->assertInertia(fn (Assert $page) => $page->where('program.purok', $stored));
    $this->get(route('campaign.edit', $program->uuid))->assertInertia(fn (Assert $page) => $page->where('program.purok', $stored));
})->with([
    'a number' => ['3', '3'],
    'with the word typed' => ['  Purok   1-A ', '1-A'],
    'left empty' => ['', null],
]);

it('changes the purok of a program, even one with people in it', function () {
    $program = CampaignProgram::factory()->create(['barangay_id' => $this->home->id, 'purok' => '1']);
    $program->people()->attach(Person::factory()->create(['barangay_id' => $this->home->id]));

    $this->actingAs(User::factory()->create())
        ->put(route('campaign.update', $program->uuid), programForm($this->home, ['purok' => '2']))
        ->assertSessionHasNoErrors();

    expect($program->refresh()->purok)->toBe('2')
        ->and($program->people()->count())->toBe(1);
});

it('suggests the puroks recorded in each barangay on the form', function () {
    foreach (['10', '2', '2'] as $purok) {
        Person::factory()->create(['barangay_id' => $this->home->id, 'purok' => $purok]);
    }

    $this->actingAs(User::factory()->create())
        ->get(route('campaign.create'))
        ->assertInertia(fn (Assert $page) => $page->where("puroks.{$this->home->id}", ['2', '10']));
});

it('corrects a program and notes only real changes', function () {
    $this->actingAs(User::factory()->create())->post(route('campaign.store'), programForm($this->home));
    $program = CampaignProgram::query()->sole();

    $this->put(route('campaign.update', $program->uuid), programForm($this->home))->assertSessionHasNoErrors();

    expect(ActivityLog::query()->count())->toBe(1);

    $this->put(route('campaign.update', $program->uuid), programForm($this->far, ['name' => 'Rally']))
        ->assertRedirect(route('campaign.show', $program->uuid));

    expect($program->refresh())
        ->name->toBe('Rally')
        ->barangay_id->toBe($this->far->id)
        ->and(ActivityLog::query()->latest('id')->first()->description)->toBe('Changed the campaign program: Rally');
});

it('does not move a program with people in it to another barangay', function () {
    $program = CampaignProgram::factory()->create(['barangay_id' => $this->home->id, 'name' => 'Rally']);
    $program->people()->attach(Person::factory()->create(['barangay_id' => $this->home->id]));

    $this->actingAs(User::factory()->create())
        ->put(route('campaign.update', $program->uuid), programForm($this->far, ['name' => 'Rally']))
        ->assertSessionHasErrors('barangay_id');

    expect($program->refresh()->barangay_id)->toBe($this->home->id);
});

it('deletes a program together with its list of people, and keeps the voters', function () {
    $program = CampaignProgram::factory()->create(['barangay_id' => $this->home->id, 'name' => 'Rally']);
    $person = Person::factory()->create(['barangay_id' => $this->home->id]);
    $program->people()->attach($person);

    $this->actingAs(User::factory()->create())
        ->delete(route('campaign.destroy', $program->uuid))
        ->assertRedirect(route('campaign.index'));

    expect(CampaignProgram::query()->count())->toBe(0)
        ->and(Person::query()->whereKey($person->id)->exists())->toBeTrue()
        ->and(ActivityLog::query()->sole()->description)->toBe('Deleted the campaign program: Rally');
});

it('shows the voters of the barangay, who joined first', function () {
    $program = CampaignProgram::factory()->create(['barangay_id' => $this->home->id]);
    $joined = Person::factory()->create(['barangay_id' => $this->home->id, 'last_name' => 'Zamora', 'first_name' => 'Ana']);
    $other = Person::factory()->create(['barangay_id' => $this->home->id, 'last_name' => 'Abad', 'first_name' => 'Ben']);
    Person::factory()->create(['barangay_id' => $this->far->id, 'last_name' => 'Elsewhere']);
    Person::factory()->minor()->create(['barangay_id' => $this->home->id, 'last_name' => 'Child']);
    Person::factory()->deceased()->create(['barangay_id' => $this->home->id, 'last_name' => 'Late']);
    $program->people()->attach($joined);

    $this->actingAs(User::factory()->create())
        ->get(route('campaign.show', $program->uuid))
        ->assertInertia(fn (Assert $page) => $page
            ->component('campaign/show')
            ->where('program.joined', 1)
            ->where('people.total', 2)
            ->where('people.rows.0.uuid', $other->uuid)
            ->where('people.rows.0.joined', false)
            ->where('people.rows.1.uuid', $joined->uuid)
            ->where('people.rows.1.joined', true));

    $this->get(route('campaign.show', [$program->uuid, 'joined' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('people.total', 1)
            ->where('people.rows.0.uuid', $joined->uuid));

    $this->get(route('campaign.show', [$program->uuid, 'q' => 'abad']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('people.total', 1)
            ->where('people.rows.0.uuid', $other->uuid));
});

it('ticks and unticks a voter and notes each in the history', function () {
    $program = CampaignProgram::factory()->create(['barangay_id' => $this->home->id, 'name' => 'Rally']);
    $person = Person::factory()->create(['barangay_id' => $this->home->id]);

    $this->actingAs(User::factory()->create())
        ->post(route('campaign.join', [$program->uuid, $person->uuid]))
        ->assertRedirect();

    // Ticking again changes nothing.
    $this->post(route('campaign.join', [$program->uuid, $person->uuid]));

    expect($program->people()->pluck('people.id')->all())->toBe([$person->id])
        ->and(ActivityLog::query()->count())->toBe(1)
        ->and(ActivityLog::query()->sole())
        ->person_id->toBe($person->id)
        ->description->toBe('Marked as joined in the campaign program: Rally');

    $this->delete(route('campaign.leave', [$program->uuid, $person->uuid]))->assertRedirect();

    expect($program->people()->count())->toBe(0)
        ->and(ActivityLog::query()->latest('id')->first()->description)->toBe('Removed from the campaign program: Rally');
});

it('does not tick people from another barangay, minors or the dead', function (string $kind) {
    $program = CampaignProgram::factory()->create(['barangay_id' => $this->home->id]);
    $person = match ($kind) {
        'another barangay' => Person::factory()->create(['barangay_id' => $this->far->id]),
        'a minor' => Person::factory()->minor()->create(['barangay_id' => $this->home->id]),
        'a deceased person' => Person::factory()->deceased()->create(['barangay_id' => $this->home->id]),
    };

    $this->actingAs(User::factory()->create())
        ->post(route('campaign.join', [$program->uuid, $person->uuid]))
        ->assertNotFound();

    expect($program->people()->count())->toBe(0);
})->with(['another barangay', 'a minor', 'a deceased person']);

it('keeps programs and their people inside the assigned area', function () {
    $own = CampaignProgram::factory()->create(['barangay_id' => $this->home->id, 'name' => 'Own']);
    $outside = CampaignProgram::factory()->create(['barangay_id' => $this->far->id, 'name' => 'Outside']);
    $mine = Person::factory()->create(['barangay_id' => $this->home->id, 'purok' => 1]);
    $otherPurok = Person::factory()->create(['barangay_id' => $this->home->id, 'purok' => 2]);
    $outsider = Person::factory()->create(['barangay_id' => $this->far->id]);
    $president = User::factory()->purokPresident($this->home, 1)->create();

    $this->actingAs($president)
        ->get(route('campaign.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('programs', 1)
            ->where('programs.0.uuid', $own->uuid)
            ->has('municipalities', 1));

    $this->get(route('campaign.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('campaign/form')
            ->has('municipalities', 1)
            ->has('municipalities.0.barangays', 1));

    // A purok president sees only the voters of their own purok.
    $this->get(route('campaign.show', $own->uuid))
        ->assertInertia(fn (Assert $page) => $page
            ->where('people.total', 1)
            ->where('people.rows.0.uuid', $mine->uuid));

    $this->get(route('campaign.show', $outside->uuid))->assertForbidden();
    $this->get(route('campaign.edit', $outside->uuid))->assertForbidden();
    $this->put(route('campaign.update', $outside->uuid), programForm($this->home))->assertForbidden();
    $this->delete(route('campaign.destroy', $outside->uuid))->assertForbidden();
    $this->post(route('campaign.join', [$outside->uuid, $outsider->uuid]))->assertForbidden();
    $this->post(route('campaign.join', [$own->uuid, $otherPurok->uuid]))->assertNotFound();
    $this->post(route('campaign.store'), programForm($this->far))->assertSessionHasErrors('barangay_id');

    expect(CampaignProgram::query()->count())->toBe(2)
        ->and($own->people()->count())->toBe(0);
});
