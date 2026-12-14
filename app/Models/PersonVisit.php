<?php

namespace App\Models;

use App\Enums\VisitResult;
use Database\Factories\PersonVisitFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One visit to a person: when, how it went, and when to come back.
 */
class PersonVisit extends Model
{
    /** @use HasFactory<PersonVisitFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'person_id',
        'user_id',
        'result',
        'visited_at',
        'notes',
        'follow_up_on',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'result' => VisitResult::class,
            'visited_at' => 'datetime',
            'follow_up_on' => 'date',
        ];
    }

    /**
     * The client may name a visit itself, so one sent twice is saved once.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PersonConcern, $this>
     */
    public function concerns(): HasMany
    {
        return $this->hasMany(PersonConcern::class, 'visit_id');
    }
}
