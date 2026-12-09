<?php

use App\Enums\Affiliation;
use App\Enums\IncomeLevel;
use App\Enums\Relation;
use App\Enums\Sex;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\User;
use App\Services\HouseholdLinker;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

test('authenticated users can visit the dashboard', function () {
    $this->actingAs($user = User::factory()->create());

    $this->get('/dashboard')->assertOk();
});

test('voters are counted in the five levels for the whole province', function () {
    $town = Municipality::factory()->create(['district' => 2, 'registered_voters' => 1200]);
    $barangay = Barangay::factory()->create(['municipality_id' => $town->id]);
    Person::factory()->count(3)->create(['barangay_id' => $barangay->id, 'affiliation' => Affiliation::GroupOneLeaning]);
    Person::factory()->create(['barangay_id' => $barangay->id, 'affiliation' => Affiliation::GroupTwoFirm]);
    Person::factory()->create(['barangay_id' => $barangay->id, 'affiliation' => Affiliation::Neutral]);
    Person::factory()->create(['barangay_id' => $barangay->id, 'affiliation' => null]);
    Person::factory()->minor()->create(['barangay_id' => $barangay->id]);
    Person::factory()->deceased()->create(['barangay_id' => $barangay->id]);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('levels.0.label', 'Red Advocate')
            ->where('levels.1.label', 'Red Supporter')
            ->where('levels.3.label', 'Orange Supporter')
            ->where('levels.4.label', 'Orange Advocate')
            ->has('ladder', 1)
            ->where('ladder.0.level', 'province')
            ->where('ladder.0.name', 'Zamboanga del Sur')
            ->where('ladder.0.total', 6)
            ->where('ladder.0.counts', [0, 3, 2, 0, 1])
            ->where('area.name', 'Zamboanga del Sur')
            ->where('area.registered', 1200)
            ->where('ladder.0.choices.level', 'district')
            ->where('ladder.0.choices.rows.0.name', 'District 1')
            ->where('ladder.0.choices.rows.0.counts', [0, 0, 0, 0, 0])
            ->where('ladder.0.choices.rows.1.name', 'District 2')
            ->where('ladder.0.choices.rows.1.counts', [0, 3, 2, 0, 1])
            ->where('ladder.0.choices.rows.1.area', ['district' => 2, 'municipality' => null, 'barangay' => null, 'purok' => null])
            ->missing('details'));
});

test('choosing a place narrows the numbers and shows the level below it', function () {
    $chosen = Barangay::factory()->create(['municipality_id' => Municipality::factory()->create(['district' => 1])->id]);
    $elsewhere = Barangay::factory()->create(['municipality_id' => Municipality::factory()->create(['district' => 2])->id]);
    Person::factory()->create(['barangay_id' => $chosen->id, 'purok' => 2, 'affiliation' => Affiliation::GroupOneFirm]);
    Person::factory()->create(['barangay_id' => $chosen->id, 'purok' => 1, 'affiliation' => Affiliation::GroupTwoFirm]);
    Person::factory()->count(2)->create(['barangay_id' => $elsewhere->id]);
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard', ['municipality' => $chosen->municipality_id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.district', $chosen->municipality->district)
            ->has('ladder', 3)
            ->where('ladder.1.level', 'district')
            ->where('ladder.2.name', $chosen->municipality->name)
            ->where('ladder.2.counts', [1, 0, 0, 0, 1])
            ->where('ladder.2.area.barangay', null)
            ->has('ladder.0.choices.rows', 2)
            ->where('ladder.1.choices.level', 'municipality')
            ->where('ladder.1.choices.rows.0.name', $chosen->municipality->name)
            ->where('ladder.2.choices.level', 'barangay')
            ->has('ladder.2.choices.rows', 1)
            ->where('ladder.2.choices.rows.0.area.barangay', $chosen->id));

    $this->get(route('dashboard', ['barangay' => $chosen->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.municipality', $chosen->municipality_id)
            ->where('area.name', "Barangay {$chosen->name}")
            ->where('area.registered', null)
            ->has('ladder', 4)
            ->where('ladder.3.level', 'barangay')
            ->where('ladder.3.choices.level', 'purok')
            ->where('ladder.3.choices.rows.0.name', 'Purok 1')
            ->where('ladder.3.choices.rows.0.counts', [0, 0, 0, 0, 1])
            ->where('ladder.3.choices.rows.1.counts', [1, 0, 0, 0, 0])
            ->where('ladder.3.choices.rows.1.area.purok', '2'));

    $this->get(route('dashboard', ['barangay' => $chosen->id, 'purok' => '2']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.purok', '2')
            ->where('area.name', "Purok 2, Barangay {$chosen->name}")
            ->has('ladder', 5)
            ->where('ladder.4.counts', [1, 0, 0, 0, 0])
            ->where('ladder.4.choices.level', null)
            ->has('ladder.4.choices.rows', 0));
});

test('a purok is only part of a chosen barangay', function () {
    $barangay = Barangay::factory()->create();
    Person::factory()->create(['barangay_id' => $barangay->id, 'purok' => '1-A']);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard', ['purok' => '1-A']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.purok', null)->has('ladder', 1));

    $this->get(route('dashboard', ['barangay' => $barangay->id, 'purok' => '1-A']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.purok', '1-A')->where('ladder.4.name', 'Purok 1-A'));
});

test('the details are counted right after the page shows', function () {
    $barangay = Barangay::factory()->create();
    $leader = Person::factory()->male()->create(['barangay_id' => $barangay->id, 'is_leader' => true, 'affiliation' => Affiliation::GroupOneFirm, 'income_level' => IncomeLevel::High]);
    $wife = Person::factory()->female()->create(['barangay_id' => $barangay->id, 'affiliation' => Affiliation::Neutral, 'visited_at' => null]);
    $child = Person::factory()->minor()->create(['barangay_id' => $barangay->id]);
    $household = app(HouseholdLinker::class);
    $household->link($leader, $wife, Relation::Spouse);
    $household->link($leader->refresh(), $child, $child->sex === Sex::Male ? Relation::Son : Relation::Daughter);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly('details', fn (Assert $reload) => $reload
            ->where('details.income.2', ['label' => 'High', 'total' => 1])
            ->where('details.income.3', ['label' => 'Not recorded', 'total' => 1])
            ->where('details.visits.2', ['total' => 1, 'done' => 0])
            ->where('details.neutral.people.0.uuid', $wife->uuid)
            ->where('details.leaders.total', 1)
            ->where('details.leaders.rows.0.members', 3)
            ->where('details.leaders.rows.0.counts', [1, 0, 1])));
});

test('a place that does not exist is refused', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard', ['barangay' => 999999]))
        ->assertSessionHasErrors('barangay');
});
