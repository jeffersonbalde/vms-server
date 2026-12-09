<?php

namespace App\Models;

use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'is_opponent',
        'held_on',
        'description',
        'barangay_id',
        'person_in_charge',
        'attendees',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_opponent' => 'boolean',
            'held_on' => 'date',
            'attendees' => 'integer',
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
     * Activities held inside the area assigned to an account. An activity
     * belongs to a whole barangay, so a purok president sees all of theirs.
     *
     * @param  Builder<Activity>  $query
     */
    #[Scope]
    protected function withinAreaOf(Builder $query, User $user): void
    {
        if (! $user->isAdministrator()) {
            $query->whereIn('activities.barangay_id', Barangay::query()->withinAreaOf($user)->select('barangays.id'));
        }
    }

    /**
     * @return BelongsTo<Barangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }
}
