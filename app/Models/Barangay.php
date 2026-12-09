<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\BarangayFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Barangay extends Model
{
    /** @use HasFactory<BarangayFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'municipality_id',
        'name',
    ];

    /**
     * Barangays inside the area assigned to an account. An account without a
     * complete assignment gets none.
     *
     * @param  Builder<Barangay>  $query
     */
    #[Scope]
    protected function withinAreaOf(Builder $query, User $user): void
    {
        match ($user->role) {
            UserRole::Administrator, UserRole::ProvincialCoordinator => null,
            UserRole::DistrictCoordinator => $user->district === null
                ? $query->whereRaw('1 = 0')
                : $query->whereIn('barangays.municipality_id', Municipality::query()->select('id')->where('district', $user->district)),
            UserRole::MunicipalCoordinator => $query->where('barangays.municipality_id', $user->municipality_id),
            UserRole::BarangayCoordinator, UserRole::PurokPresident => $query->where('barangays.id', $user->barangay_id),
            null => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * @return BelongsTo<Municipality, $this>
     */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /**
     * @return HasMany<Person, $this>
     */
    public function people(): HasMany
    {
        return $this->hasMany(Person::class);
    }
}
