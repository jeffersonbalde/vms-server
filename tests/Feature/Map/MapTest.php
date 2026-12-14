<?php

use App\Enums\Affiliation;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->town = Municipality::factory()->create(['district' => 1]);
    $this->north = Barangay::factory()->create(['municipality_id' => $this->town->id, 'name' => 'North']);
    $this->south = Barangay::factory()->create(['municipality_id' => $this->town->id, 'name' => 'South']);
    $this->admin = User::factory()->administrator()->create();

    Person::factory()->count(3)->create(['barangay_id' => $this->north->id, 'affiliation' => Affiliation::GroupOneFirm, 'visited_at' => now()]);
    Person::factory()->create(['barangay_id' => $this->north->id, 'affiliation' => Affiliation::GroupTwoFirm]);
    Person::factory()->count(2)->create(['barangay_id' => $this->south->id, 'affiliation' => Affiliation::GroupTwoLeaning]);
});

it('needs a signed-in account', function () {
    $this->get(route('map'))->assertRedirect('/login');
});

it('shows the districts first, each with its voters and how many were visited', function () {
    $this->actingAs($this->admin)
        ->get(route('map'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('map')
            ->where('tiles.level', 'district')
            ->where('tiles.rows.0.name', 'District 1')
            ->where('tiles.rows.0.total', 6)
            ->where('tiles.rows.0.visited', 3)
            ->where('tiles.rows.1.name', 'District 2')
            ->where('tiles.rows.1.total', 0)
            ->where('tiles.rows.1.visited', 0)
            ->where('trail.0.name', 'Zamboanga del Sur')
            ->has('levels', 5)
            ->has('groups', 3));
});

it('opens a municipality into its barangays', function () {
    $this->actingAs($this->admin)
        ->get(route('map', ['municipality' => $this->town->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tiles.level', 'barangay')
            ->has('tiles.rows', 2)
            ->where('tiles.rows.0.name', 'North')
            ->where('tiles.rows.0.total', 4)
            ->where('tiles.rows.0.visited', 3)
            ->where('tiles.rows.0.counts', [3, 0, 0, 0, 1])
            ->where('tiles.rows.1.name', 'South')
            ->where('tiles.rows.1.visited', 0)
            ->where('trail.1.name', 'District 1')
            ->where('trail.2.name', $this->town->name));
});

it('opens a barangay into its puroks', function () {
    Person::factory()->create(['barangay_id' => $this->north->id, 'purok' => 9, 'affiliation' => Affiliation::Neutral]);

    $this->actingAs($this->admin)
        ->get(route('map', ['barangay' => $this->north->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tiles.level', 'purok')
            ->where('tiles.rows', fn ($rows) => collect($rows)->pluck('area.purok')->contains('9')));
});

it('keeps a coordinator inside their own area', function () {
    $elsewhere = Barangay::factory()->create();
    Person::factory()->count(5)->create(['barangay_id' => $elsewhere->id]);
    $coordinator = User::factory()->barangayCoordinator($this->south)->create();

    $this->actingAs($coordinator)
        ->get(route('map', ['barangay' => $this->north->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tiles.level', 'purok')
            ->where('trail.0.level', 'barangay')
            ->where('trail.0.name', 'South')
            ->where('tiles.rows', fn ($rows) => collect($rows)->sum('total') === 2));
});

it('counts only living adult voters', function () {
    Person::factory()->minor()->create(['barangay_id' => $this->south->id]);
    Person::factory()->deceased()->create(['barangay_id' => $this->south->id]);

    $this->actingAs($this->admin)
        ->get(route('map', ['municipality' => $this->town->id]))
        ->assertInertia(fn (Assert $page) => $page->where('tiles.rows.1.total', 2));
});
