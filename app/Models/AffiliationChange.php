<?php

namespace App\Models;

use App\Enums\Affiliation;
use Database\Factories\AffiliationChangeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A moment a voter's affiliation was set or changed. Entries are only ever added.
 */
class AffiliationChange extends Model
{
    /** @use HasFactory<AffiliationChangeFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'person_id',
        'user_id',
        'from_affiliation',
        'to_affiliation',
        'changed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_affiliation' => Affiliation::class,
            'to_affiliation' => Affiliation::class,
            'changed_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
