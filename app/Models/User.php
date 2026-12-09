<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'district' => 'integer',
            'municipality_id' => 'integer',
            'barangay_id' => 'integer',
            'purok' => 'string',
        ];
    }

    /** Administrators see every area and manage accounts and settings. */
    public function isAdministrator(): bool
    {
        return $this->role === UserRole::Administrator;
    }

    /**
     * Every active account with an area can sign in to the mobile app.
     * Administrators work on the website.
     */
    public function canUseApp(): bool
    {
        return (bool) ($this->is_active ?? true) && $this->role !== null && ! $this->isAdministrator();
    }

    /** Only purok presidents change records in the app; the others only view. */
    public function canEditInApp(): bool
    {
        return $this->canUseApp() && $this->role === UserRole::PurokPresident;
    }

    /** Whether removing this account would leave nobody to manage the system. */
    public function isOnlyActiveAdministrator(): bool
    {
        return $this->isAdministrator() && self::query()
            ->whereKeyNot($this->getKey())
            ->where('role', UserRole::Administrator)
            ->where('is_active', true)
            ->doesntExist();
    }

    /**
     * The assigned area in words.
     */
    public function areaName(): string
    {
        $municipality = $this->municipality?->name;
        $barangay = $this->barangay?->name;

        $parts = match ($this->role) {
            UserRole::Administrator => ['All areas'],
            UserRole::ProvincialCoordinator => ['Whole province'],
            UserRole::DistrictCoordinator => [$this->district ? "District {$this->district}" : null],
            UserRole::MunicipalCoordinator => [$municipality],
            UserRole::BarangayCoordinator => [$barangay, $municipality],
            UserRole::PurokPresident => [$this->purok ? "Purok {$this->purok}" : null, $barangay, $municipality],
            null => [],
        };

        return implode(', ', array_filter($parts)) ?: 'No area';
    }

    /**
     * @return BelongsTo<Municipality, $this>
     */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /**
     * @return BelongsTo<Barangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }
}
