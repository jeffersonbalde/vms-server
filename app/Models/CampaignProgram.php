<?php

namespace App\Models;

use Database\Factories\CampaignProgramFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A campaign program held in a barangay, or in one purok of it, and the voters
 * who joined it.
 */
class CampaignProgram extends Model
{
    /** @use HasFactory<CampaignProgramFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'name',
        'held_on',
        'barangay_id',
        'purok',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'held_on' => 'date',
            'purok' => 'string',
        ];
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * Programs held inside the area assigned to an account.
     *
     * @param  Builder<CampaignProgram>  $query
     */
    #[Scope]
    protected function withinAreaOf(Builder $query, User $user): void
    {
        if (! $user->isAdministrator()) {
            $query->whereIn('campaign_programs.barangay_id', Barangay::query()->withinAreaOf($user)->select('barangays.id'));
        }
    }

    /**
     * @return BelongsTo<Barangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /**
     * @return BelongsToMany<Person, $this>
     */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'campaign_program_person')->withTimestamps();
    }
}
