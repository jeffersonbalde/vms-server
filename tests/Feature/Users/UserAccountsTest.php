<?php

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * What the user form would send for a new purok president.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function accountForm(Barangay $barangay, array $changes = []): array
{
    return [
        'name' => 'Juan Dela Cruz',
        'username' => 'juan.delacruz',
        'email' => '',
        'password' => 'a-long-password',
        'role' => UserRole::PurokPresident->value,
        'district' => null,
        'municipality_id' => $barangay->municipality_id,
        'barangay_id' => $barangay->id,
        'purok' => 3,
        'is_active' => true,
        ...$changes,
    ];
}

it('sends guests to the login page', function () {
    $user = User::factory()->create();

    $this->get(route('users.index'))->assertRedirect(route('login'));
    $this->get(route('users.create'))->assertRedirect(route('login'));
    $this->post(route('users.store'))->assertRedirect(route('login'));
    $this->get(route('users.edit', $user))->assertRedirect(route('login'));
    $this->put(route('users.update', $user))->assertRedirect(route('login'));
});

it('is closed to anyone but an administrator', function () {
    $barangay = Barangay::factory()->create();
    $coordinator = User::factory()->barangayCoordinator($barangay)->create();
    $this->actingAs($coordinator);

    $this->get(route('users.index'))->assertForbidden();
    $this->get(route('users.create'))->assertForbidden();
    $this->post(route('users.store'), accountForm($barangay))->assertForbidden();
    $this->get(route('users.edit', $coordinator))->assertForbidden();
    $this->put(route('users.update', $coordinator), accountForm($barangay, ['role' => 'administrator']))->assertForbidden();

    expect(User::query()->count())->toBe(1)
        ->and($coordinator->refresh()->role)->toBe(UserRole::BarangayCoordinator);
});

it('shows the history on the activity log tab only', function () {
    $admin = User::factory()->create(['name' => 'Ana Admin']);
    ActivityLog::query()->create(['user_id' => $admin->id, 'description' => 'Copied 2 rows of the Master List']);

    $this->actingAs($admin)
        ->get(route('users.index', ['level' => 'log']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('users/index')
            ->where('filters.level', 'log')
            ->where('history.0.by', 'Ana Admin')
            ->where('history.0.description', 'Copied 2 rows of the Master List')
            ->where('places.rows', []));

    $this->get(route('users.index'))->assertInertia(fn (Assert $page) => $page->where('history', []));
});

it('adds an account that can sign in', function () {
    $barangay = Barangay::factory()->create();
    $admin = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('users.store'), accountForm($barangay, ['username' => ' Juan.DelaCruz ', 'district' => 2]))
        ->assertRedirect(route('users.index'));

    $account = User::query()->where('username', 'juan.delacruz')->sole();

    expect($account)
        ->email->toBeNull()
        ->role->toBe(UserRole::PurokPresident)
        ->barangay_id->toBe($barangay->id)
        ->purok->toBe('3')
        ->district->toBeNull()
        ->is_active->toBeTrue()
        ->and(Hash::check('a-long-password', $account->password))->toBeTrue()
        ->and(ActivityLog::query()->sole()->description)->toBe('Added the account juan.delacruz (Purok President)');

    $this->post('/logout');
    $this->post('/login', ['login' => 'juan.delacruz', 'password' => 'a-long-password']);
    $this->assertAuthenticatedAs($account);
});

it('keeps only the area that belongs to the role', function () {
    $barangay = Barangay::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('users.store'), accountForm($barangay, ['role' => 'district_coordinator', 'district' => 2]))
        ->assertSessionHasNoErrors();

    expect(User::query()->where('username', 'juan.delacruz')->sole())
        ->district->toBe(2)
        ->municipality_id->toBeNull()
        ->barangay_id->toBeNull()
        ->purok->toBeNull();
});

it('adds a provincial coordinator without any area, who cannot manage accounts', function () {
    $barangay = Barangay::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('users.create'))
        ->assertInertia(fn (Assert $page) => $page->where('roles.0', ['value' => 'provincial_coordinator', 'label' => 'Provincial Coordinator']));

    $this->post(route('users.store'), accountForm($barangay, ['role' => 'provincial_coordinator', 'district' => 2]))
        ->assertSessionHasNoErrors();

    $account = User::query()->where('username', 'juan.delacruz')->sole();

    expect($account)
        ->role->toBe(UserRole::ProvincialCoordinator)
        ->district->toBeNull()
        ->municipality_id->toBeNull()
        ->barangay_id->toBeNull()
        ->purok->toBeNull()
        ->and($account->areaName())->toBe('Whole province')
        ->and(ActivityLog::query()->sole()->description)->toBe('Added the account juan.delacruz (Provincial Coordinator)');

    $this->actingAs($account)->get(route('users.index'))->assertForbidden();
    $this->get(route('dashboard'))->assertOk();
});

it('refuses an incomplete or clashing account', function (array $changes, string $field) {
    User::factory()->create(['username' => 'taken', 'email' => 'taken@example.com']);
    $barangay = Barangay::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('users.store'), accountForm($barangay, $changes))
        ->assertSessionHasErrors($field);

    expect(User::query()->count())->toBe(2);
})->with([
    'no name' => [['name' => ' '], 'name'],
    'a username in use' => [['username' => 'TAKEN'], 'username'],
    'a username with a space' => [['username' => 'juan cruz'], 'username'],
    'a username that reads as an email' => [['username' => 'juan@vms'], 'username'],
    'an email in use' => [['email' => 'taken@example.com'], 'email'],
    'no password' => [['password' => ''], 'password'],
    'a short password' => [['password' => 'short'], 'password'],
    'an unknown role' => [['role' => 'owner'], 'role'],
    'a district coordinator without a district' => [['role' => 'district_coordinator'], 'district'],
    'no municipality' => [['municipality_id' => ''], 'municipality_id'],
    'no barangay' => [['barangay_id' => ''], 'barangay_id'],
    'a barangay that does not exist' => [['barangay_id' => 999999], 'barangay_id'],
    'a purok president without a purok' => [['purok' => ''], 'purok'],
]);

it('refuses a barangay of another municipality', function () {
    $barangay = Barangay::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('users.store'), accountForm($barangay, ['barangay_id' => Barangay::factory()->create()->id]))
        ->assertSessionHasErrors('barangay_id');
});

it('keeps the password when none is typed and records a new one', function () {
    $barangay = Barangay::factory()->create();
    $account = User::factory()->purokPresident($barangay, 3)->create(['username' => 'juan.delacruz', 'name' => 'Juan Dela Cruz', 'email' => null]);
    $admin = User::factory()->create();
    $old = $account->password;

    $this->actingAs($admin)->put(route('users.update', $account), accountForm($barangay, ['password' => '']))->assertSessionHasNoErrors();

    expect($account->refresh()->password)->toBe($old)
        ->and(ActivityLog::query()->count())->toBe(0);

    $this->put(route('users.update', $account), accountForm($barangay, ['password' => 'another-password', 'purok' => 4]));

    expect(Hash::check('another-password', $account->refresh()->password))->toBeTrue()
        ->and(ActivityLog::query()->orderBy('id')->pluck('description')->all())->toBe([
            'Changed the account juan.delacruz (Purok President)',
            'Set a new password for juan.delacruz',
        ]);
});

it('shuts out a deactivated account, even one already signed in', function () {
    $barangay = Barangay::factory()->create();
    $account = User::factory()->purokPresident($barangay, 3)->create(['username' => 'juan.delacruz']);

    $this->actingAs(User::factory()->create())
        ->put(route('users.update', $account), accountForm($barangay, ['password' => '', 'is_active' => false]))
        ->assertSessionHasNoErrors();

    expect(ActivityLog::query()->pluck('description'))->toContain('Deactivated the account juan.delacruz');

    $this->actingAs($account->refresh())->get(route('voters.index'))->assertRedirect(route('login'));
    $this->assertGuest();

    $this->post('/login', ['login' => 'juan.delacruz', 'password' => 'password'])->assertSessionHasErrors('login');
    $this->assertGuest();
});

it('does not let administrators lock themselves out', function () {
    $barangay = Barangay::factory()->create();
    $admin = User::factory()->create();

    $this->actingAs($admin)
        ->put(route('users.update', $admin), accountForm($barangay, ['is_active' => false]))
        ->assertSessionHasErrors(['role', 'is_active']);

    expect($admin->refresh())->role->toBe(UserRole::Administrator);
});

it('does not add a second administrator', function () {
    $barangay = Barangay::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('users.store'), accountForm($barangay, ['role' => 'administrator']))
        ->assertSessionHasErrors(['role' => 'The system has only one administrator. Choose another role.']);

    expect(User::query()->where('role', UserRole::Administrator)->count())->toBe(1);
});

it('does not turn another account into an administrator', function () {
    $barangay = Barangay::factory()->create();
    $account = User::factory()->purokPresident($barangay, 3)->create();

    $this->actingAs(User::factory()->create())
        ->put(route('users.update', $account), accountForm($barangay, ['role' => 'administrator']))
        ->assertSessionHasErrors('role');

    expect($account->refresh()->role)->toBe(UserRole::PurokPresident);
});

it('offers the administrator role only on the administrator account', function () {
    $admin = User::factory()->create();
    $this->actingAs($admin);

    $this->get(route('users.create', ['role' => 'administrator']))->assertInertia(fn (Assert $page) => $page
        ->has('roles', 5)
        ->where('roles.0.value', 'provincial_coordinator')
        ->where('preset', null));

    $this->get(route('users.edit', $admin))->assertInertia(fn (Assert $page) => $page
        ->has('roles', 6)
        ->where('roles.0.value', 'administrator'));
});

it('lets the administrator save their own account', function () {
    $barangay = Barangay::factory()->create();
    $admin = User::factory()->create();

    $this->actingAs($admin)
        ->put(route('users.update', $admin), accountForm($barangay, ['role' => 'administrator', 'password' => '']))
        ->assertSessionHasNoErrors();

    expect($admin->refresh())->name->toBe('Juan Dela Cruz')->role->toBe(UserRole::Administrator);
});

it('takes a purok with letters, numbers or both', function (string $typed, string $stored) {
    $barangay = Barangay::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('users.store'), accountForm($barangay, ['purok' => $typed]))
        ->assertSessionHasNoErrors();

    expect(User::query()->where('username', 'juan.delacruz')->sole()->purok)->toBe($stored);
})->with([
    'a number' => ['3', '3'],
    'a number and a letter' => ['1-A', '1-A'],
    'a name' => ['  San   Roque ', 'San Roque'],
    'typed with the word itself' => ['Purok 4B', '4B'],
]);

it('refuses a purok that is not a name or a number', function (string $typed) {
    $barangay = Barangay::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('users.store'), accountForm($barangay, ['purok' => $typed]))
        ->assertSessionHasErrors('purok');

    expect(User::query()->count())->toBe(1);
})->with([
    'nothing' => [''],
    'only a dash' => ['-'],
    'symbols' => ['<1>'],
    'too long' => [str_repeat('a', 31)],
]);
