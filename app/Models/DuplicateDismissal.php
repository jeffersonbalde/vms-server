<?php

namespace App\Models;

use Database\Factories\DuplicateDismissalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Two records someone checked and decided are different people, so the list
 * of possible duplicates stops showing them together.
 */
class DuplicateDismissal extends Model
{
    /** @use HasFactory<DuplicateDismissalFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'person_id',
        'other_person_id',
        'user_id',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
