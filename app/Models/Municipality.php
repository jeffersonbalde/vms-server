<?php

namespace App\Models;

use Database\Factories\MunicipalityFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Municipality extends Model
{
    /** @use HasFactory<MunicipalityFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'district',
        'population',
        'registered_voters',
    ];

    /**
     * The municipalities that reach into the area assigned to an account.
     *
     * @param  Builder<Municipality>  $query
     */
    #[Scope]
    protected function withinAreaOf(Builder $query, User $user): void
    {
        if (! $user->isAdministrator()) {
            $query->whereHas('barangays', fn (Builder $query) => $query->withinAreaOf($user));
        }
    }

    /**
     * The places an account can choose from, in name order: each municipality
     * that reaches into its area, with the barangays inside it.
     *
     * @param  Builder<Municipality>  $query
     */
    #[Scope]
    protected function withBarangaysFor(Builder $query, User $user): void
    {
        $query->withinAreaOf($user)
            ->with(['barangays' => fn ($query) => $query->withinAreaOf($user)->select('id', 'municipality_id', 'name')->orderBy('name')])
            ->orderBy('name');
    }

    /**
     * @return HasMany<Barangay, $this>
     */
    public function barangays(): HasMany
    {
        return $this->hasMany(Barangay::class);
    }
}
