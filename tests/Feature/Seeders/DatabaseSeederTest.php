<?php

use App\Enums\UserRole;
use App\Models\Barangay;
use App\Models\CampaignProgram;
use App\Models\Municipality;
use App\Models\Person;
use App\Models\Setting;
use App\Models\User;
use App\Services\HouseholdLinker;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\CampaignProgramSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\GeoSeeder;

it('loads every place and setting without creating accounts', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Municipality::query()->count())->toBe(27)
        ->and(Barangay::query()->count())->toBe(681)
        ->and(Setting::query()->count())->toBe(2)
        ->and(User::query()->count())->toBe(0)
        ->and(Person::query()->count())->toBe(0);
});

it('creates demonstration households that match their family connections', function () {
    $this->seed([GeoSeeder::class, DemoSeeder::class]);
    $before = Person::query()->orderBy('id')->pluck('household_id', 'id')->all();

    app(HouseholdLinker::class)->refreshHouseholds(array_keys($before));

    expect(count($before))->toBeGreaterThan(100)
        ->and(Person::query()->orderBy('id')->pluck('household_id', 'id')->all())->toBe($before);
});

it('creates demonstration campaign programs once, with people ticked only in past programs', function () {
    $this->seed([GeoSeeder::class, DemoSeeder::class, CampaignProgramSeeder::class]);
    $programs = CampaignProgram::query()->withCount('people')->get();
    $barangays = Person::query()->distinct()->count('barangay_id');

    $this->seed(CampaignProgramSeeder::class);

    expect($programs)->toHaveCount($barangays * 3)
        ->and(CampaignProgram::query()->count())->toBe($barangays * 3)
        ->and($programs->where('held_on', '>', now())->count())->toBeGreaterThan(0)
        ->and($programs->where('held_on', '>', now())->sum('people_count'))->toBe(0)
        ->and($programs->where('held_on', '<=', now())->sum('people_count'))->toBeGreaterThan(0);
});

it('creates no campaign programs when nobody is recorded', function () {
    $this->seed([GeoSeeder::class, CampaignProgramSeeder::class]);

    expect(CampaignProgram::query()->count())->toBe(0);
});

it('refuses to create demonstration campaign programs on a live server', function () {
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => (new CampaignProgramSeeder)->run())->toThrow(RuntimeException::class);
    expect(CampaignProgram::query()->count())->toBe(0);
});

it('creates the default administrator once without resetting a changed password', function () {
    $this->seed(AdminUserSeeder::class);
    User::query()->sole()->forceFill(['password' => 'a-new-password'])->save();

    $this->seed(AdminUserSeeder::class);

    expect(User::query()->sole()->role)->toBe(UserRole::Administrator);
    $this->post('/login', ['login' => 'admin', 'password' => 'a-new-password']);
    $this->assertAuthenticated();
});

it('refuses to create the default administrator on a live server', function () {
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => (new AdminUserSeeder)->run())->toThrow(RuntimeException::class);
    expect(User::query()->count())->toBe(0);
});
