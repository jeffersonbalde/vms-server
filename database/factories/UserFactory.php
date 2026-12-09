<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => UserRole::Administrator,
        ];
    }

    public function administrator(): static
    {
        return $this->state(['role' => UserRole::Administrator]);
    }

    public function provincialCoordinator(): static
    {
        return $this->state(['role' => UserRole::ProvincialCoordinator]);
    }

    public function districtCoordinator(int $district): static
    {
        return $this->state(['role' => UserRole::DistrictCoordinator, 'district' => $district]);
    }

    public function municipalCoordinator(Municipality $municipality): static
    {
        return $this->state(['role' => UserRole::MunicipalCoordinator, 'municipality_id' => $municipality->id]);
    }

    public function barangayCoordinator(Barangay $barangay): static
    {
        return $this->state([
            'role' => UserRole::BarangayCoordinator,
            'municipality_id' => $barangay->municipality_id,
            'barangay_id' => $barangay->id,
        ]);
    }

    public function purokPresident(Barangay $barangay, int|string $purok): static
    {
        return $this->barangayCoordinator($barangay)->state(['role' => UserRole::PurokPresident, 'purok' => $purok]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
