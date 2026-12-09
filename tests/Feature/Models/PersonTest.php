<?php

use App\Models\Person;

it('counts only living recorded adults as voters', function () {
    $adult = Person::factory()->create();
    $adultByBirthdate = Person::factory()->create(['birthdate' => now()->subYears(18), 'recorded_age' => null]);
    Person::factory()->minor()->create();
    Person::factory()->create(['birthdate' => now()->subYears(18)->addDay(), 'recorded_age' => null]);
    Person::factory()->deceased()->create();

    expect(Person::query()->voters()->pluck('id')->all())->toEqualCanonicalizing([$adult->id, $adultByBirthdate->id]);
});

it('gives a new person a uuid for offline syncing', function () {
    expect(Person::factory()->create()->uuid)->toBeUuid();
});
