<?php

use App\Enums\Affiliation;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Person;
use App\Models\Setting;
use App\Models\User;
use App\Services\AffiliationLevels;
use App\Services\VoterRecord;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * What the Settings form sends: the groups to keep and where the voters of
 * removed ones go.
 *
 * @param  list<array{slot: int|null, name: string, color: string}>  $groups
 * @param  array<int, int|string|null>  $moves
 * @return array{groups: list<array{slot: int|null, name: string, color: string}>, moves: array<int, int|string|null>}
 */
function groupChoices(array $groups, array $moves = []): array
{
    return ['groups' => $groups, 'moves' => $moves];
}

/**
 * The two groups every system starts with, with changes to either.
 *
 * @param  array<string, mixed>  $first
 * @param  array<string, mixed>  $second
 * @return list<array{slot: int|null, name: string, color: string}>
 */
function startingGroups(array $first = [], array $second = []): array
{
    return [
        ['slot' => 0, 'name' => 'Red', 'color' => '#d92d20', ...$first],
        ['slot' => 1, 'name' => 'Orange', 'color' => '#f97316', ...$second],
    ];
}

it('sends guests to the login page', function () {
    $this->get(route('groups.edit'))->assertRedirect(route('login'));
    $this->put(route('groups.update'), groupChoices(startingGroups()))->assertRedirect(route('login'));
});

it('is closed to anyone but an administrator', function () {
    $user = User::factory()->purokPresident(Barangay::factory()->create(), 1)->create();

    $this->actingAs($user)->get(route('groups.edit'))->assertForbidden();
    $this->actingAs($user)->put(route('groups.update'), groupChoices(startingGroups(['name' => 'Team A'])))->assertForbidden();

    expect(Setting::query()->count())->toBe(0);
});

it('shows the groups with how many voters each has', function () {
    Person::factory()->count(2)->create(['affiliation' => Affiliation::GroupOneFirm]);
    Person::factory()->create(['affiliation' => Affiliation::GroupOneLeaning]);
    Person::factory()->create(['affiliation' => Affiliation::Neutral]);

    $this->actingAs(User::factory()->administrator()->create())
        ->get(route('groups.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/groups')
            ->where('groups', [
                ['slot' => 0, 'name' => 'Red', 'color' => '#d92d20', 'voters' => 3],
                ['slot' => 1, 'name' => 'Orange', 'color' => '#f97316', 'voters' => 0],
            ])
            ->where('minGroups', 2)
            ->where('maxGroups', 12)
            ->has('palette', 10));
});

it('reads groups saved before there could be more than two', function () {
    Setting::query()->create(['key' => 'groups', 'value' => [
        ['name' => 'Team A', 'color' => '#2563EB'],
        ['name' => 'Green', 'color' => '#16a34a'],
    ]]);

    expect(app(AffiliationLevels::class)->choices())->toBe([
        ['slot' => 0, 'name' => 'Team A', 'color' => '#2563eb'],
        ['slot' => 1, 'name' => 'Green', 'color' => '#16a34a'],
    ]);
});

it('applies new names and colors to every list without moving anyone', function () {
    $person = Person::factory()->create(['affiliation' => 0]);
    $admin = User::factory()->administrator()->create();

    $this->actingAs($admin)
        ->from(route('groups.edit'))
        ->put(route('groups.update'), groupChoices(startingGroups(['name' => '  Team   A ', 'color' => '#2563EB'], ['color' => '#16a34a'])))
        ->assertRedirect(route('groups.edit'))
        ->assertSessionHasNoErrors();

    $levels = app(AffiliationLevels::class)->all();

    expect(array_column($levels, 'label'))->toBe(['Team A Advocate', 'Team A Supporter', 'Neutral', 'Orange Supporter', 'Orange Advocate'])
        ->and(array_column($levels, 'color'))->toBe(['#2563eb', '#2563eb', '#b6bfcc', '#16a34a', '#16a34a'])
        ->and($person->refresh()->affiliation)->toBe(Affiliation::GroupOneFirm)
        ->and(ActivityLog::query()->sole())
        ->user_id->toBe($admin->id)
        ->description->toBe('Changed the voter groups to Team A and Orange');
});

it('writes nothing when the choices are the ones already in use', function () {
    $this->actingAs(User::factory()->administrator()->create())
        ->put(route('groups.update'), groupChoices(startingGroups()))
        ->assertSessionHasNoErrors();

    expect(ActivityLog::query()->count())->toBe(0)
        ->and(Setting::query()->count())->toBe(0);
});

it('adds a third group whose voters are counted everywhere', function () {
    $barangay = Barangay::factory()->create();
    $admin = User::factory()->administrator()->create();

    $this->actingAs($admin)
        ->put(route('groups.update'), groupChoices([...startingGroups(), ['slot' => null, 'name' => 'Green', 'color' => '#16a34a']]))
        ->assertSessionHasNoErrors();

    $levels = app(AffiliationLevels::class);

    expect(array_column($levels->all(), 'label'))->toBe(['Red Advocate', 'Red Supporter', 'Orange Advocate', 'Orange Supporter', 'Green Advocate', 'Green Supporter', 'Neutral'])
        ->and(array_column($levels->all(), 'value'))->toBe([0, 1, 4, 3, 5, 6, 2])
        ->and(array_column($levels->groups(), 'name'))->toBe(['Red', 'Orange', 'Green', 'Neutral']);

    Person::factory()->create(['barangay_id' => $barangay->id, 'affiliation' => Affiliation::GroupThreeFirm]);
    Person::factory()->create(['barangay_id' => $barangay->id, 'affiliation' => Affiliation::GroupThreeLeaning]);
    Person::factory()->create(['barangay_id' => $barangay->id, 'affiliation' => Affiliation::GroupTwoFirm]);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('levels', 7)
            ->where('ladder.0.counts', [0, 0, 1, 0, 1, 1, 0])
            ->where('groups.2', ['name' => 'Green', 'color' => '#16a34a']));

    $this->get(route('voters.index'))
        ->assertInertia(fn (Assert $page) => $page->where('counts.levels.5', 1)->where('counts.levels.6', 1)->where('counts.levels.4', 1));

    $this->get(route('households.index', ['sort' => 'group-2']))
        ->assertInertia(fn (Assert $page) => $page->has('groups', 4));
});

it('moves the voters of a removed group to the group chosen, or to neutral', function () {
    Setting::query()->create(['key' => 'groups', 'value' => [
        ['slot' => 0, 'name' => 'Red', 'color' => '#d92d20'],
        ['slot' => 1, 'name' => 'Orange', 'color' => '#f97316'],
        ['slot' => 2, 'name' => 'Green', 'color' => '#16a34a'],
        ['slot' => 3, 'name' => 'Blue', 'color' => '#2563eb'],
    ]]);
    $green = Person::factory()->count(2)->create(['affiliation' => Affiliation::GroupThreeFirm]);
    $greenLeaning = Person::factory()->create(['affiliation' => Affiliation::GroupThreeLeaning]);
    $blue = Person::factory()->create(['affiliation' => Affiliation::GroupFourFirm]);
    $admin = User::factory()->administrator()->create();

    $this->actingAs($admin)
        ->put(route('groups.update'), groupChoices(startingGroups(), [2 => 1]))
        ->assertSessionHasNoErrors();

    expect($green->first()->refresh()->affiliation)->toBe(Affiliation::GroupTwoFirm)
        ->and($greenLeaning->refresh()->affiliation)->toBe(Affiliation::GroupTwoLeaning)
        ->and($blue->refresh()->affiliation)->toBe(Affiliation::Neutral)
        ->and(ActivityLog::query()->sole()->description)->toBe('Changed the voter groups to Red and Orange; removed Green (3 voters moved to Orange), removed Blue (1 voter moved to Neutral)')
        ->and(array_column(app(AffiliationLevels::class)->choices(), 'slot'))->toBe([0, 1]);
});

it('gives a new group the first slot that is free', function () {
    Setting::query()->create(['key' => 'groups', 'value' => [
        ['slot' => 0, 'name' => 'Red', 'color' => '#d92d20'],
        ['slot' => 2, 'name' => 'Green', 'color' => '#16a34a'],
    ]]);

    $this->actingAs(User::factory()->administrator()->create())
        ->put(route('groups.update'), groupChoices([
            ['slot' => 0, 'name' => 'Red', 'color' => '#d92d20'],
            ['slot' => 2, 'name' => 'Green', 'color' => '#16a34a'],
            ['slot' => null, 'name' => 'Blue', 'color' => '#2563eb'],
        ]))
        ->assertSessionHasNoErrors();

    expect(array_column(app(AffiliationLevels::class)->choices(), 'slot'))->toBe([0, 2, 1]);
});

it('only lets a voter be given a level of a group that exists', function () {
    $person = Person::factory()->create(['affiliation' => Affiliation::Neutral]);
    $user = User::factory()->create();
    $form = app(VoterRecord::class)->details($person->fresh())['form'];

    $this->actingAs($user)->put(route('voters.update', $person->uuid), [...$form, 'affiliation' => Affiliation::GroupThreeFirm->value])->assertSessionHasErrors('affiliation');

    $this->put(route('groups.update'), groupChoices([...startingGroups(), ['slot' => null, 'name' => 'Green', 'color' => '#16a34a']]));
    $this->put(route('voters.update', $person->uuid), [...$form, 'affiliation' => Affiliation::GroupThreeFirm->value])->assertSessionHasNoErrors();

    expect($person->refresh()->affiliation)->toBe(Affiliation::GroupThreeFirm);
});

it('refuses choices that would leave the groups hard to tell apart or unsafe', function (array $choices, string $field) {
    $this->actingAs(User::factory()->administrator()->create())
        ->put(route('groups.update'), $choices)
        ->assertSessionHasErrors($field);

    expect(Setting::query()->count())->toBe(0);
})->with([
    'one color twice' => [groupChoices(startingGroups([], ['color' => '#D92D20'])), 'groups.1.color'],
    'a color that is not a color code' => [groupChoices(startingGroups(['color' => 'blue'])), 'groups.0.color'],
    'one name twice' => [groupChoices(startingGroups(['name' => 'Team'], ['name' => 'team'])), 'groups.1.name'],
    'no name' => [groupChoices(startingGroups(['name' => ' '])), 'groups.0.name'],
    'the neutral name' => [groupChoices(startingGroups([], ['name' => 'neutral'])), 'groups.1.name'],
    'a name that reads as a formula' => [groupChoices(startingGroups(['name' => '=1+1'])), 'groups.0.name'],
    'a name that is too long' => [groupChoices(startingGroups(['name' => str_repeat('a', 21)])), 'groups.0.name'],
    'a group that does not exist' => [groupChoices(startingGroups([], ['slot' => 7])), 'groups.1.slot'],
    'a slot used twice' => [groupChoices(startingGroups([], ['slot' => 0])), 'groups.1.slot'],
    'only one group' => [groupChoices([startingGroups()[0]]), 'groups'],
    'more groups than there can be' => [groupChoices(array_map(fn (int $number): array => ['slot' => null, 'name' => "Group {$number}", 'color' => sprintf('#%02x0000', $number * 10)], range(1, 13))), 'groups'],
    'voters moved from a group that is kept' => [groupChoices(startingGroups(), [1 => 0]), 'moves.1'],
    'voters moved to a group that is gone' => [groupChoices([...startingGroups(), ['slot' => null, 'name' => 'Green', 'color' => '#16a34a']], [5 => 1]), 'moves.5'],
    'no groups' => [[], 'groups'],
]);
