<?php

use App\Enums\Affiliation;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Person;
use App\Models\User;
use App\Services\VoterRecord;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->home = Barangay::factory()->create(['name' => 'Alegria']);

    $live = fn (string $lastName, int $purok, ?int $program): Person => Person::factory()->male()->create([
        'first_name' => 'Ramon',
        'middle_name' => null,
        'last_name' => $lastName,
        'barangay_id' => $this->home->id,
        'purok' => $purok,
        'affiliation' => Affiliation::Neutral,
        'government_program' => $program,
    ]);

    $this->abad = $live('Abad', 1, 1);
    $this->bello = $live('Bello', 2, 2);
    $this->cruz = $live('Cruz', 1, 0);
    $this->diaz = $live('Diaz', 1, null);
    $this->administrator = User::factory()->administrator()->create();
});

/**
 * Last names listed on the Programs page for the given choices.
 *
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function listedUnder(User $user, array $query = []): array
{
    $response = test()->actingAs($user)->get(route('programs.index', $query))->assertOk();

    return array_map(
        fn (array $row): string => explode(',', $row['name'])[0],
        $response->viewData('page')['props']['people']['rows'],
    );
}

it('keeps guests out', function () {
    $this->get(route('programs.index'))->assertRedirect(route('login'));
    $this->post(route('programs.store'), ['name' => 'SLP'])->assertRedirect(route('login'));
});

it('lists the people of the chosen program', function (array $query, array $names) {
    expect(listedUnder($this->administrator, $query))->toBe($names);
})->with([
    'any program' => [[], ['Abad', 'Bello']],
    'one program' => [['program' => '2'], ['Bello']],
    'any program in one purok' => [['purok' => '2'], ['Bello']],
    'a program nobody in that purok has' => [['program' => '1', 'purok' => '2'], []],
]);

it('counts every program within the chosen place', function () {
    $this->actingAs($this->administrator)
        ->get(route('programs.index', ['purok' => '1', 'program' => '2']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('programs/index')
            ->where('counts.any', 1)
            ->where('counts.programs', [1 => 1])
            ->where('everyone', [1 => 1, 2 => 1])
            ->where('canManage', true));
});

it('shows a purok president only their own purok', function () {
    $president = User::factory()->purokPresident($this->home, 1)->create();

    expect(listedUnder($president))->toBe(['Abad']);

    $this->actingAs($president)
        ->get(route('programs.index'))
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false)->where('everyone', []));
    $this->get(route('programs.show', $this->bello->uuid))->assertForbidden();
});

it('opens a record that leads back to the programs list', function () {
    $this->actingAs($this->administrator)
        ->get(route('programs.show', [$this->bello->uuid, 'at' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('voters/show')
            ->where('record.program', 'AKAP')
            ->where('list.source', 'programs')
            ->where('list.total', 2)
            ->where('list.previous', $this->abad->uuid));
});

it('lets only an administrator manage programs', function () {
    $this->actingAs(User::factory()->provincialCoordinator()->create());

    $this->post(route('programs.store'), ['name' => 'SLP'])->assertForbidden();
    $this->put(route('programs.update', 1), ['name' => 'Pantawid'])->assertForbidden();
    $this->delete(route('programs.destroy', 1))->assertForbidden();
});

it('offers a new or renamed program to the website and the app', function () {
    $this->actingAs($this->administrator);

    $this->post(route('programs.store'), ['name' => '  SLP  '])->assertSessionHasNoErrors();
    $this->put(route('programs.update', 1), ['name' => 'Pantawid'])->assertSessionHasNoErrors();

    expect(app(VoterRecord::class)->editChoices($this->administrator)['programs'])->toBe([
        ['value' => 0, 'label' => 'None'],
        ['value' => 1, 'label' => 'Pantawid'],
        ['value' => 2, 'label' => 'AKAP'],
        ['value' => 3, 'label' => 'TUPAD'],
        ['value' => 4, 'label' => 'AICS'],
        ['value' => 5, 'label' => 'SLP'],
    ])->and($this->abad->fresh()->government_program)->toBe(1)
        ->and(ActivityLog::query()->orderBy('id')->pluck('description')->all())
        ->toBe(['Added the government program SLP', 'Renamed the government program 4Ps to Pantawid']);

    $president = User::factory()->purokPresident($this->home, 1)->create();
    app('auth')->forgetGuards();

    $this->withToken($president->createToken('Phone', ['app'], now()->addDay())->plainTextToken)
        ->getJson(route('api.voters.create'))
        ->assertOk()
        ->assertJsonPath('data.programs.1.label', 'Pantawid')
        ->assertJsonPath('data.programs.5.label', 'SLP');
});

it('leaves everyone in a removed program without one, and does not reuse its number', function () {
    $this->actingAs($this->administrator);

    $this->post(route('programs.store'), ['name' => 'SLP']);
    $this->delete(route('programs.destroy', 5))->assertRedirect(route('programs.index'));
    $this->delete(route('programs.destroy', 1))->assertRedirect(route('programs.index'));
    $this->post(route('programs.store'), ['name' => 'DA']);

    expect($this->abad->fresh()->government_program)->toBe(0)
        ->and($this->bello->fresh()->government_program)->toBe(2)
        ->and(array_column(app(VoterRecord::class)->editChoices($this->administrator)['programs'], 'value'))->toBe([0, 2, 3, 4, 6])
        ->and(ActivityLog::query()->pluck('description'))->toContain('Removed the government program 4Ps (1 person left without one)');
});

it('refuses a name that cannot be used', function (string $name) {
    $this->actingAs($this->administrator)
        ->post(route('programs.store'), ['name' => $name])
        ->assertSessionHasErrors('name');

    expect(ActivityLog::query()->count())->toBe(0);
})->with([
    'empty' => [''],
    'already used' => ['akap'],
    'the word for no program' => ['None'],
    'a spreadsheet formula' => ['=SUM(A1)'],
    'too long' => [str_repeat('a', 31)],
]);

it('answers not found for a program that does not exist', function () {
    $this->actingAs($this->administrator);

    $this->put(route('programs.update', 99), ['name' => 'SLP'])->assertNotFound();
    $this->delete(route('programs.destroy', 99))->assertNotFound();
});

it('writes which program changed in the history of the person', function () {
    $form = [...app(VoterRecord::class)->details($this->abad->fresh())['form'], 'government_program' => 3];

    $this->actingAs($this->administrator)->put(route('voters.update', $this->abad->uuid), $form)->assertSessionHasNoErrors();

    expect(ActivityLog::query()->sole()->description)->toBe("Updated: Gov't program (4Ps to TUPAD)");
});

it('copies the listed people and notes the copy', function () {
    $this->actingAs($this->administrator)
        ->postJson(route('programs.copy'), ['program' => '1'])
        ->assertOk()
        ->assertJsonPath('rows.0.1', 'Abad, Ramon')
        ->assertJsonPath('rows.0.6', '4Ps')
        ->assertJsonCount(1, 'rows');

    expect(ActivityLog::query()->sole()->description)->toBe('Copied 1 rows of the Government Programs list');
});
