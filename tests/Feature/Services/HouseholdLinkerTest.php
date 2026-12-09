<?php

use App\Enums\Relation;
use App\Exceptions\InvalidHouseholdLink;
use App\Models\Barangay;
use App\Models\Household;
use App\Models\Person;
use App\Services\HouseholdLinker;

function linker(): HouseholdLinker
{
    return app(HouseholdLinker::class);
}

function man(): Person
{
    return Person::factory()->male()->create();
}

function woman(): Person
{
    return Person::factory()->female()->create();
}

it('creates one household for two spouses', function () {
    [$husband, $wife] = [man(), woman()];

    linker()->link($husband, $wife, Relation::Spouse);

    expect($husband->refresh()->spouse_id)->toBe($wife->id)
        ->and($wife->refresh()->spouse_id)->toBe($husband->id)
        ->and($wife->household_id)->toBe($husband->household_id)->not->toBeNull();
});

it('records a child under both spouses', function () {
    [$husband, $wife, $son] = [man(), woman(), man()];
    linker()->link($husband, $wife, Relation::Spouse);

    linker()->link($husband, $son, Relation::Son);

    expect($son->refresh()->father_id)->toBe($husband->id)
        ->and($son->mother_id)->toBe($wife->id)
        ->and($son->household_id)->toBe($husband->refresh()->household_id);
});

it('records a child under one parent when the spouse is left out', function () {
    [$husband, $wife, $daughter] = [man(), woman(), woman()];
    linker()->link($husband, $wife, Relation::Spouse);

    linker()->link($husband, $daughter, Relation::Daughter, alsoChildOfSpouse: false);

    expect($daughter->refresh()->father_id)->toBe($husband->id)
        ->and($daughter->mother_id)->toBeNull();
});

it('joins siblings through an unrecorded parent until the parent is added', function () {
    [$older, $younger, $mother] = [man(), woman(), woman()];

    linker()->link($older, $younger, Relation::Sister);

    $placeholder = $older->refresh()->father;
    expect($placeholder->is_placeholder)->toBeTrue()
        ->and($younger->refresh()->father_id)->toBe($placeholder->id)
        ->and($younger->household_id)->toBe($older->household_id);

    linker()->link($older, $mother, Relation::Mother);

    expect($older->refresh()->mother_id)->toBe($mother->id)
        ->and($younger->refresh()->mother_id)->toBe($mother->id)
        ->and($younger->father_id)->toBeNull()
        ->and(Person::query()->where('is_placeholder', true)->exists())->toBeFalse();
});

it('merges two households when they are connected', function () {
    [$first, $firstWife, $second, $secondWife] = [man(), woman(), man(), woman()];
    linker()->link($first, $firstWife, Relation::Spouse);
    linker()->link($second, $secondWife, Relation::Spouse);

    linker()->link($first, $second, Relation::Brother);

    expect(Person::query()->where('is_placeholder', false)->pluck('household_id')->unique())->toHaveCount(1)
        ->and(Household::query()->count())->toBe(1);
});

it('splits the household when a connection is removed', function () {
    [$husband, $wife, $son] = [man(), woman(), man()];
    linker()->link($husband, $wife, Relation::Spouse);
    linker()->link($husband, $son, Relation::Son, alsoChildOfSpouse: false);

    linker()->unlink($husband, $son);

    expect($son->refresh()->household_id)->toBeNull()
        ->and($son->father_id)->toBeNull()
        ->and($husband->refresh()->household_id)->not->toBeNull();
});

it('deletes the household when nobody is left connected', function () {
    [$husband, $wife] = [man(), woman()];
    linker()->link($husband, $wife, Relation::Spouse);

    linker()->unlink($wife, $husband);

    expect(Household::query()->count())->toBe(0)
        ->and($husband->refresh()->household_id)->toBeNull()
        ->and($wife->refresh()->spouse_id)->toBeNull();
});

it('rejects a relation that does not match the recorded sex', function () {
    expect(fn () => linker()->link(man(), woman(), Relation::Son))
        ->toThrow(InvalidHouseholdLink::class, 'does not match');
});

it('rejects a second spouse', function () {
    $husband = man();
    linker()->link($husband, woman(), Relation::Spouse);

    expect(fn () => linker()->link($husband, woman(), Relation::Spouse))
        ->toThrow(InvalidHouseholdLink::class, 'already has a spouse');
});

it('rejects a spouse under 18', function () {
    $minor = Person::factory()->female()->minor()->create();

    expect(fn () => linker()->link(man(), $minor, Relation::Spouse))
        ->toThrow(InvalidHouseholdLink::class, 'under 18');
});

it('rejects siblings as spouses', function () {
    [$brother, $sister] = [man(), woman()];
    linker()->link($brother, $sister, Relation::Sister);

    expect(fn () => linker()->link($brother, $sister, Relation::Spouse))
        ->toThrow(InvalidHouseholdLink::class, 'Close relatives');
});

it('rejects a second father', function () {
    $child = man();
    linker()->link($child, man(), Relation::Father);

    expect(fn () => linker()->link($child, man(), Relation::Father))
        ->toThrow(InvalidHouseholdLink::class, 'already has a father');
});

it('rejects a grandchild as a parent', function () {
    [$grandfather, $father, $son] = [man(), man(), man()];
    linker()->link($grandfather, $father, Relation::Son);
    linker()->link($father, $son, Relation::Son);

    expect(fn () => linker()->link($grandfather, $son, Relation::Father))
        ->toThrow(InvalidHouseholdLink::class, 'descendant');
});

it('leaves nothing changed when a connection is rejected', function () {
    $barangay = Barangay::factory()->create();
    [$husband, $wife, $son, $otherMother] = [
        Person::factory()->male()->recycle($barangay)->create(),
        Person::factory()->female()->recycle($barangay)->create(),
        Person::factory()->male()->recycle($barangay)->create(),
        Person::factory()->female()->recycle($barangay)->create(),
    ];
    linker()->link($husband, $wife, Relation::Spouse);
    linker()->link($son, $otherMother, Relation::Mother);

    expect(fn () => linker()->link($husband, $son, Relation::Son))
        ->toThrow(InvalidHouseholdLink::class, 'already has a mother');

    expect($son->refresh()->father_id)->toBeNull();
});
