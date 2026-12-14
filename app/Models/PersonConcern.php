<?php

namespace App\Models;

use App\Enums\Concern;
use Database\Factories\PersonConcernFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a household needs, kept until someone marks it resolved.
 */
class PersonConcern extends Model
{
    /** @use HasFactory<PersonConcernFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'person_id',
        'visit_id',
        'concern',
        'noted_by',
        'noted_at',
        'resolved_at',
        'resolved_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'concern' => Concern::class,
            'noted_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /**
     * @return BelongsTo<PersonVisit, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(PersonVisit::class);
    }
}
