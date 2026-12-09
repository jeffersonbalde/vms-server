<?php

use App\Models\Activity;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->town = Municipality::factory()->create(['name' => 'Aurora']);
    $this->home = Barangay::factory()->create(['municipality_id' => $this->town->id, 'name' => 'Alegria']);
    $this->far = Barangay::factory()->create(['municipality_id' => Municipality::factory()->create(['name' => 'Bayog'])->id]);
});

/**
 * What the activity form would send.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function activityForm(Barangay $barangay, array $changes = []): array
{
    return [
        'type' => 'ours',
        'held_on' => '2026-11-20',
        'description' => 'Barangay meeting',
        'barangay_id' => $barangay->id,
        'person_in_charge' => 'Juan Dela Cruz',
        'attendees' => 40,
        ...$changes,
    ];
}

it('sends guests to the login page', function () {
    $activity = Activity::factory()->create(['barangay_id' => $this->home->id]);

    $this->get(route('activities.index'))->assertRedirect(route('login'));
    $this->get(route('activities.create'))->assertRedirect(route('login'));
    $this->post(route('activities.store'))->assertRedirect(route('login'));
    $this->get(route('activities.edit', $activity->uuid))->assertRedirect(route('login'));
    $this->put(route('activities.update', $activity->uuid))->assertRedirect(route('login'));
});

it('lists the activities newest first', function () {
    Activity::factory()->create(['barangay_id' => $this->home->id, 'held_on' => '2026-10-01', 'description' => 'Older']);
    Activity::factory()->opponent()->create([
        'barangay_id' => $this->home->id,
        'held_on' => '2026-11-01',
        'description' => 'Newer',
        'attendees' => null,
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('activities.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('activities/index')
            ->where('activities.total', 2)
            ->where('activities.rows.0.description', 'Newer')
            ->where('activities.rows.0.date', '2026-11-01')
            ->where('activities.rows.0.isOpponent', true)
            ->where('activities.rows.0.attendees', null)
            ->where('activities.rows.0.barangay', 'Alegria')
            ->where('activities.rows.0.municipality', 'Aurora')
            ->where('activities.rows.1.description', 'Older'));
});

it('filters by type and municipality', function () {
    Activity::factory()->create(['barangay_id' => $this->home->id, 'description' => 'Ours here']);
    Activity::factory()->opponent()->create(['barangay_id' => $this->home->id, 'description' => 'Theirs here']);
    Activity::factory()->create(['barangay_id' => $this->far->id, 'description' => 'Ours far']);
    Municipality::factory()->create(['name' => 'Nothing recorded']);

    $this->actingAs(User::factory()->create())
        ->get(route('activities.index', ['type' => 'ours', 'municipality' => $this->town->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activities.total', 1)
            ->where('activities.rows.0.description', 'Ours here')
            ->has('municipalities', 2));

    $this->get(route('activities.index', ['type' => 'opponent']))
        ->assertInertia(fn (Assert $page) => $page->where('activities.rows.0.description', 'Theirs here'));
});

it('records an activity and notes it in the history', function () {
    $admin = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('activities.store'), activityForm($this->home, ['description' => '  Barangay   meeting ', 'person_in_charge' => '', 'attendees' => '']))
        ->assertRedirect(route('activities.index'))
        ->assertSessionHas('saved');

    expect(Activity::query()->sole())
        ->description->toBe('Barangay meeting')
        ->is_opponent->toBeFalse()
        ->held_on->toDateString()->toBe('2026-11-20')
        ->barangay_id->toBe($this->home->id)
        ->person_in_charge->toBeNull()
        ->attendees->toBeNull()
        ->created_by->toBe($admin->id)
        ->and(ActivityLog::query()->sole()->description)->toBe('Added the activity: Barangay meeting');
});

it('refuses an incomplete or impossible activity', function (array $changes, string $field) {
    $this->actingAs(User::factory()->create())
        ->post(route('activities.store'), activityForm($this->home, $changes))
        ->assertSessionHasErrors($field);

    expect(Activity::query()->count())->toBe(0);
})->with([
    'no type' => [['type' => ''], 'type'],
    'an unknown type' => [['type' => 'theirs'], 'type'],
    'no date' => [['held_on' => ''], 'held_on'],
    'a date that is not one' => [['held_on' => '2026-02-31'], 'held_on'],
    'a date years ahead' => [['held_on' => '2099-01-01'], 'held_on'],
    'no description' => [['description' => '   '], 'description'],
    'no barangay' => [['barangay_id' => ''], 'barangay_id'],
    'a barangay that does not exist' => [['barangay_id' => 999999], 'barangay_id'],
    'fewer than no attendees' => [['attendees' => -1], 'attendees'],
]);

it('corrects an activity and notes only real changes', function () {
    $admin = User::factory()->create();
    $this->actingAs($admin)->post(route('activities.store'), activityForm($this->home));
    $activity = Activity::query()->sole();

    $this->put(route('activities.update', $activity->uuid), activityForm($this->home))->assertSessionHasNoErrors();

    expect(ActivityLog::query()->count())->toBe(1);

    $this->put(route('activities.update', $activity->uuid), activityForm($this->far, ['type' => 'opponent', 'attendees' => 75]))
        ->assertRedirect(route('activities.index'));

    expect($activity->refresh())
        ->is_opponent->toBeTrue()
        ->barangay_id->toBe($this->far->id)
        ->attendees->toBe(75)
        ->and(ActivityLog::query()->latest('id')->first()->description)->toBe('Changed the activity: Barangay meeting');
});

it('keeps activities inside the assigned area', function () {
    $own = Activity::factory()->create(['barangay_id' => $this->home->id, 'description' => 'Own']);
    $outside = Activity::factory()->create(['barangay_id' => $this->far->id, 'description' => 'Outside']);
    $president = User::factory()->purokPresident($this->home, 1)->create();

    $this->actingAs($president)
        ->get(route('activities.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activities.total', 1)
            ->where('activities.rows.0.uuid', $own->uuid)
            ->has('municipalities', 1));

    $this->get(route('activities.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('activities/form')
            ->has('municipalities', 1)
            ->has('municipalities.0.barangays', 1));

    $this->get(route('activities.edit', $own->uuid))->assertOk();
    $this->get(route('activities.edit', $outside->uuid))->assertForbidden();
    $this->put(route('activities.update', $outside->uuid), activityForm($this->home))->assertForbidden();
    $this->post(route('activities.store'), activityForm($this->far))->assertSessionHasErrors('barangay_id');
    $this->put(route('activities.update', $own->uuid), activityForm($this->far))->assertSessionHasErrors('barangay_id');

    expect(Activity::query()->count())->toBe(2)
        ->and($outside->refresh()->description)->toBe('Outside')
        ->and($own->refresh()->barangay_id)->toBe($this->home->id);
});
