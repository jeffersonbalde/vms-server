<?php

use App\Enums\Affiliation;
use App\Enums\Concern;
use App\Enums\VisitResult;
use App\Models\ActivityLog;
use App\Models\AffiliationChange;
use App\Models\Barangay;
use App\Models\Person;
use App\Models\PersonConcern;
use App\Models\PersonVisit;
use App\Models\User;
use App\Services\VisitLog;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->home = Barangay::factory()->create();
    $this->president = User::factory()->purokPresident($this->home, 1)->create();
    $this->voter = Person::factory()->create([
        'barangay_id' => $this->home->id,
        'purok' => 1,
        'affiliation' => Affiliation::GroupOneFirm,
    ]);
});

/** A request from a signed-in phone. */
function phone(User $user): mixed
{
    $token = $user->createToken('Test phone', ['app'], now()->addDay())->plainTextToken;
    app('auth')->forgetGuards();

    return test()->withToken($token);
}

it('writes down who a voter first supported and each time that changed', function () {
    $newcomer = Person::factory()->create(['affiliation' => Affiliation::Neutral]);

    expect($newcomer->affiliationChanges()->sole())
        ->from_affiliation->toBeNull()
        ->to_affiliation->toBe(Affiliation::Neutral);

    $this->actingAs($this->president);
    $newcomer->update(['affiliation' => Affiliation::GroupTwoFirm]);
    $newcomer->update(['affiliation' => Affiliation::GroupOneLeaning]);
    $newcomer->update(['first_name' => 'Other']);

    $changes = $newcomer->affiliationChanges()->orderBy('id')->get();

    expect($changes)->toHaveCount(3)
        ->and($changes[1])->from_affiliation->toBe(Affiliation::Neutral)->to_affiliation->toBe(Affiliation::GroupTwoFirm)->user_id->toBe($this->president->id)
        ->and($changes[2])->from_affiliation->toBe(Affiliation::GroupTwoFirm)->to_affiliation->toBe(Affiliation::GroupOneLeaning);
});

it('does not write down anything for a person with no affiliation', function () {
    $before = AffiliationChange::query()->count();

    Person::factory()->minor()->create();
    Person::factory()->deceased()->create();

    expect(AffiliationChange::query()->count())->toBe($before);
});

it('tells a switch of group from a move inside the same group', function () {
    $log = app(VisitLog::class);

    expect($log->switched(Affiliation::GroupOneFirm->value, Affiliation::GroupTwoFirm->value))->toBeTrue()
        ->and($log->switched(Affiliation::GroupOneFirm->value, Affiliation::Neutral->value))->toBeTrue()
        ->and($log->switched(Affiliation::GroupOneFirm->value, Affiliation::GroupOneLeaning->value))->toBeFalse()
        ->and($log->switched(null, Affiliation::GroupOneFirm->value))->toBeFalse();
});

it('records a visit with what was found, what was needed and when to come back', function () {
    phone($this->president)
        ->postJson(route('api.voters.visits.store', $this->voter->uuid), [
            'uuid' => $uuid = (string) Str::uuid(),
            'result' => 'met',
            'visited_at' => '2026-12-01T09:30:00+08:00',
            'notes' => 'Asked about the road.',
            'follow_up_on' => now()->addWeek()->toDateString(),
            'concerns' => ['road', 'water'],
        ])
        ->assertOk()
        ->assertJsonPath('data.trail.visits.0.uuid', $uuid)
        ->assertJsonPath('data.trail.visits.0.result', 'met')
        ->assertJsonPath('data.trail.followUpOn', now()->addWeek()->toDateString())
        ->assertJsonCount(2, 'data.trail.concerns')
        ->assertJsonPath('data.record.visited', true);

    expect($this->voter->refresh())
        ->visited_at->not->toBeNull()
        ->follow_up_on->toDateString()->toBe(now()->addWeek()->toDateString())
        ->and(PersonVisit::query()->sole())->notes->toBe('Asked about the road.')->user_id->toBe($this->president->id)
        ->and(ActivityLog::query()->latest('id')->first()->description)->toStartWith('Visit: Met the person');
});

it('saves a visit once when the phone sends it again', function () {
    $body = ['uuid' => (string) Str::uuid(), 'result' => 'met', 'concerns' => ['road']];

    phone($this->president)->postJson(route('api.voters.visits.store', $this->voter->uuid), $body)->assertOk();
    phone($this->president)->postJson(route('api.voters.visits.store', $this->voter->uuid), $body)->assertOk();

    expect(PersonVisit::query()->count())->toBe(1)->and(PersonConcern::query()->count())->toBe(1);
});

it('counts only a meeting as the person being visited', function (string $result, bool $visited) {
    phone($this->president)->postJson(route('api.voters.visits.store', $this->voter->uuid), ['result' => $result])->assertOk();

    expect($this->voter->refresh()->visited_at !== null)->toBe($visited);
})->with([
    'met' => ['met', true],
    'not home' => ['not_home', false],
    'moved away' => ['moved', false],
    'did not want to talk' => ['refused', false],
]);

it('keeps one open need of each kind and lets it be resolved', function () {
    $visit = fn (array $concerns) => phone($this->president)
        ->postJson(route('api.voters.visits.store', $this->voter->uuid), ['result' => 'met', 'concerns' => $concerns])->assertOk();

    $visit(['road', 'water']);
    $visit(['road']);

    expect(PersonConcern::query()->whereNull('resolved_at')->count())->toBe(2);

    phone($this->president)
        ->postJson(route('api.voters.concerns.resolve', [$this->voter->uuid, 'road']))
        ->assertOk()
        ->assertJsonPath('data.trail.concerns.0.concern', 'water');

    expect(PersonConcern::query()->whereNull('resolved_at')->sole()->concern)->toBe(Concern::Water);

    // A road need raised again after it was resolved is a new one.
    $visit(['road']);
    expect(PersonConcern::query()->whereNull('resolved_at')->count())->toBe(2);
});

it('moves the come-back date with the newest visit only', function () {
    $visit = fn (string $at, ?string $followUp) => phone($this->president)->postJson(route('api.voters.visits.store', $this->voter->uuid), [
        'result' => 'not_home',
        'visited_at' => $at,
        'follow_up_on' => $followUp,
    ])->assertOk();

    $visit(now()->subDay()->toIso8601String(), '2026-12-20');
    $visit(now()->subDays(5)->toIso8601String(), '2026-12-10');

    expect($this->voter->refresh()->follow_up_on->toDateString())->toBe('2026-12-20');

    $visit(now()->toIso8601String(), null);

    expect($this->voter->refresh()->follow_up_on)->toBeNull();
});

it('never places a visit in the future', function () {
    phone($this->president)
        ->postJson(route('api.voters.visits.store', $this->voter->uuid), ['result' => 'met', 'visited_at' => now()->addDays(3)->toIso8601String()])
        ->assertOk();

    expect(PersonVisit::query()->sole()->visited_at->lte(now()))->toBeTrue();
});

it('refuses a visit that is not valid', function (array $body) {
    phone($this->president)->postJson(route('api.voters.visits.store', $this->voter->uuid), $body)->assertUnprocessable();

    expect(PersonVisit::query()->count())->toBe(0);
})->with([
    'no result' => [[]],
    'an unknown result' => [['result' => 'dancing']],
    'an unknown need' => [['result' => 'met', 'concerns' => ['pizza']]],
    'a come-back date that is not a date' => [['result' => 'met', 'follow_up_on' => 'next week']],
    'notes that are far too long' => [['result' => 'met', 'notes' => str_repeat('a', 1001)]],
]);

it('keeps visits to voters inside the account\'s own purok and to voters only', function () {
    $outsider = Person::factory()->create(['barangay_id' => $this->home->id, 'purok' => 2]);
    $child = Person::factory()->minor()->create(['barangay_id' => $this->home->id, 'purok' => 1]);
    $viewer = User::factory()->barangayCoordinator($this->home)->create();

    phone($this->president)->postJson(route('api.voters.visits.store', $outsider->uuid), ['result' => 'met'])->assertForbidden();
    phone($this->president)->postJson(route('api.voters.visits.store', $child->uuid), ['result' => 'met'])->assertUnprocessable();
    phone($this->president)->postJson(route('api.voters.concerns.resolve', [$outsider->uuid, 'road']))->assertForbidden();
    phone($viewer)->postJson(route('api.voters.visits.store', $this->voter->uuid), ['result' => 'met'])->assertForbidden();
    app('auth')->forgetGuards();
    $this->flushHeaders()->postJson(route('api.voters.visits.store', $this->voter->uuid), ['result' => 'met'])->assertUnauthorized();

    expect(PersonVisit::query()->count())->toBe(0);
});

it('lets a coordinator record a visit on the website', function () {
    $coordinator = User::factory()->barangayCoordinator($this->home)->create();

    $this->actingAs($coordinator)
        ->post(route('voters.visits.store', $this->voter->uuid), ['result' => 'refused', 'notes' => 'Busy.', 'concerns' => ['medical']])
        ->assertRedirect();

    expect(PersonVisit::query()->sole())->result->toBe(VisitResult::Refused)->and($this->voter->concerns()->sole()->concern)->toBe(Concern::Medical);

    $this->actingAs($coordinator)->post(route('voters.concerns.resolve', [$this->voter->uuid, 'medical']))->assertRedirect();

    expect($this->voter->concerns()->sole()->resolved_at)->not->toBeNull();
    $this->post(route('voters.concerns.resolve', [$this->voter->uuid, 'nonsense']))->assertNotFound();
});

it('sends the visits, needs and affiliation changes with the record and the snapshot', function () {
    $this->voter->update(['affiliation' => Affiliation::GroupTwoFirm]);
    phone($this->president)->postJson(route('api.voters.visits.store', $this->voter->uuid), ['result' => 'met', 'concerns' => ['road']])->assertOk();

    phone($this->president)->getJson(route('api.snapshot'))
        ->assertOk()
        ->assertJsonPath('data.choices.results.0.value', 'met')
        ->assertJsonPath('data.choices.concerns.0.value', 'water')
        ->assertJsonPath('data.records.0.trail.visits.0.result', 'met')
        ->assertJsonPath('data.records.0.trail.concerns.0.concern', 'road')
        ->assertJsonPath('data.records.0.trail.affiliation.0.from', Affiliation::GroupOneFirm->value)
        ->assertJsonPath('data.records.0.trail.affiliation.0.to', Affiliation::GroupTwoFirm->value)
        ->assertJsonPath('data.records.0.trail.affiliation.0.switched', true);

    phone($this->president)->getJson(route('api.voters.show', $this->voter->uuid))
        ->assertJsonPath('data.trail.affiliation.1.from', null);
});

it('lists a purok president\'s come-back dates in the purok list', function () {
    phone($this->president)->postJson(route('api.voters.visits.store', $this->voter->uuid), ['result' => 'not_home', 'follow_up_on' => '2026-12-30'])->assertOk();

    phone($this->president)->getJson(route('api.purok'))->assertJsonPath('data.people.0.followUpOn', '2026-12-30');
});

it('shows on the dashboard who switched lately and what is still needed', function () {
    $other = Person::factory()->create(['barangay_id' => $this->home->id, 'purok' => 1, 'affiliation' => Affiliation::GroupOneFirm]);
    $other->update(['affiliation' => Affiliation::GroupTwoFirm]);
    $this->voter->update(['affiliation' => Affiliation::GroupOneLeaning]);
    // A change from long ago is not counted.
    AffiliationChange::factory()->create(['person_id' => $other->id, 'changed_at' => now()->subDays(90)]);
    PersonConcern::factory()->create(['person_id' => $this->voter->id, 'concern' => Concern::Road]);
    PersonConcern::factory()->create(['person_id' => $other->id, 'concern' => Concern::Road]);
    PersonConcern::factory()->resolved()->create(['person_id' => $other->id, 'concern' => Concern::Water]);
    $this->voter->update(['follow_up_on' => today()]);

    $this->actingAs(User::factory()->administrator()->create())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->reloadOnly('details', fn (Assert $reload) => $reload
            ->where('details.switches.total', 1)
            ->where('details.switches.rows', [['from' => Affiliation::GroupOneFirm->value, 'to' => Affiliation::GroupTwoFirm->value, 'total' => 1]])
            ->where('details.concerns', [['concern' => 'road', 'label' => 'Road', 'total' => 2]])
            ->where('details.followUps', 1)));
});
