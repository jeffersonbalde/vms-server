<?php

namespace App\Models;

use App\Enums\Affiliation;
use App\Enums\Education;
use App\Enums\IncomeLevel;
use App\Enums\Sector;
use App\Enums\Sex;
use App\Enums\UserRole;
use Database\Factories\PersonFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Person extends Model
{
    /** @use HasFactory<PersonFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    public const VOTING_AGE = 18;

    /** What a purok may be called: a number, letters or both, such as 1-A. */
    public const PUROK_RULES = ['string', 'max:30', 'regex:/^[\pL\pN][\pL\pN .\'-]*$/u'];

    public const PUROK_HINT = 'Use letters, numbers, spaces and dashes only.';

    /**
     * Family columns are deliberately absent: they change only through
     * App\Services\HouseholdLinker.
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'first_name',
        'middle_name',
        'last_name',
        'sex',
        'birthdate',
        'recorded_age',
        'contact_number',
        'barangay_id',
        'purok',
        'income_level',
        'education',
        'government_program',
        'sectors',
        'uses_social_media',
        'is_active_voter',
        'affiliation',
        'is_leader',
        'is_deceased',
        'visited_at',
        'follow_up_on',
        'voted_at',
        'consented_at',
    ];

    /**
     * A typed purok as it is stored. The word itself is left out, because
     * screens already write "Purok" before the value.
     */
    public static function purokName(mixed $typed): mixed
    {
        if (! is_string($typed) && ! is_int($typed)) {
            return $typed;
        }

        return preg_replace('/^purok\s+(?=\S)/i', '', Str::squish((string) $typed));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sex' => Sex::class,
            'birthdate' => 'date',
            'recorded_age' => 'integer',
            'purok' => 'string',
            'income_level' => IncomeLevel::class,
            'education' => Education::class,
            'government_program' => 'integer',
            'sectors' => 'array',
            'affiliation' => Affiliation::class,
            'uses_social_media' => 'boolean',
            'is_active_voter' => 'boolean',
            'is_leader' => 'boolean',
            'is_deceased' => 'boolean',
            'is_placeholder' => 'boolean',
            'visited_at' => 'datetime',
            'follow_up_on' => 'date',
            'voted_at' => 'datetime',
            'consented_at' => 'datetime',
        ];
    }

    /**
     * Every time a voter's affiliation is set or changed, it is written down
     * with the old value, wherever the change came from.
     */
    protected static function booted(): void
    {
        static::created(function (self $person): void {
            if ($person->affiliation !== null) {
                $person->noteAffiliation(null);
            }
        });

        static::updated(function (self $person): void {
            if ($person->wasChanged('affiliation') && $person->affiliation !== null) {
                $person->noteAffiliation($person->getOriginal('affiliation'));
            }
        });
    }

    private function noteAffiliation(?Affiliation $from): void
    {
        $this->affiliationChanges()->create([
            'user_id' => auth()->id(),
            'from_affiliation' => $from,
            'to_affiliation' => $this->affiliation,
            'changed_at' => now(),
        ]);
    }

    /**
     * The integer id stays the primary key; the uuid lets the mobile app
     * create records while offline.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => collect([
            $this->first_name,
            $this->middle_name ? mb_substr($this->middle_name, 0, 1).'.' : null,
            $this->last_name,
        ])->filter()->implode(' '));
    }

    /**
     * The name as lists show it, last name first.
     *
     * @return Attribute<string, never>
     */
    protected function listName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->last_name.', '.$this->first_name.($this->middle_name ? ' '.mb_substr($this->middle_name, 0, 1).'.' : ''), ', '));
    }

    /**
     * @return Attribute<int|null, never>
     */
    protected function age(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->birthdate
            ? (int) $this->birthdate->age
            : $this->recorded_age);
    }

    /**
     * The age as the database works it out, from the birthdate when there is
     * one and the recorded age otherwise.
     */
    public static function ageExpression(): string
    {
        $fromBirthdate = DB::connection()->getDriverName() === 'sqlite'
            ? "cast((julianday('now') - julianday(people.birthdate)) / 365.25 as integer)"
            : 'timestampdiff(year, people.birthdate, curdate())';

        return "coalesce({$fromBirthdate}, people.recorded_age)";
    }

    /**
     * The sectors this person belongs to, as people read them: the ones ticked
     * on the record, with senior citizen added from the age.
     *
     * @return list<Sector>
     */
    public function sectorList(): array
    {
        $ticked = array_map(Sector::from(...), $this->sectors ?? []);
        $senior = $this->age !== null && $this->age >= Sector::SENIOR_AGE ? [Sector::Senior] : [];

        return [...$senior, ...$ticked];
    }

    /**
     * People who belong to one sector.
     *
     * @param  Builder<Person>  $query
     */
    #[Scope]
    protected function inSector(Builder $query, Sector $sector): void
    {
        if ($sector === Sector::Senior) {
            $query->whereRaw(self::ageExpression().' >= ?', [Sector::SENIOR_AGE]);

            return;
        }

        $query->whereJsonContains('people.sectors', $sector->value);
    }

    public function isMinor(): bool
    {
        return $this->age !== null && $this->age < self::VOTING_AGE;
    }

    public function isVoter(): bool
    {
        return ! $this->is_placeholder && ! $this->is_deceased && ! $this->isMinor();
    }

    /**
     * Everyone who counts as a voter: a recorded, living adult.
     *
     * @param  Builder<Person>  $query
     */
    #[Scope]
    protected function voters(Builder $query): void
    {
        $latestAdultBirthdate = now()->subYears(self::VOTING_AGE)->toDateString();

        $query->where('is_placeholder', false)
            ->where('is_deceased', false)
            ->where(function (Builder $query) use ($latestAdultBirthdate): void {
                $query->whereDate('birthdate', '<=', $latestAdultBirthdate)
                    ->orWhere(function (Builder $query): void {
                        $query->whereNull('birthdate')
                            ->where(function (Builder $query): void {
                                $query->whereNull('recorded_age')
                                    ->orWhere('recorded_age', '>=', self::VOTING_AGE);
                            });
                    });
            });
    }

    /**
     * People inside the area assigned to an account. Everything an account
     * lists, counts or opens goes through this.
     *
     * @param  Builder<Person>  $query
     */
    #[Scope]
    protected function withinAreaOf(Builder $query, User $user): void
    {
        if ($user->isAdministrator()) {
            return;
        }

        $query->whereIn('people.barangay_id', Barangay::query()->withinAreaOf($user)->select('barangays.id'));

        if ($user->role === UserRole::PurokPresident) {
            $user->purok === null ? $query->whereRaw('1 = 0') : $query->where('people.purok', $user->purok);
        }
    }

    /**
     * Every typed word must appear in the name, or in the phone number when
     * asked.
     *
     * @param  Builder<Person>  $query
     */
    #[Scope]
    protected function matchingWords(Builder $query, string $words, bool $withContact = false): void
    {
        $columns = ['first_name', 'middle_name', 'last_name', ...($withContact ? ['contact_number'] : [])];

        foreach (preg_split('/[\s,]+/', $words, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';

            $query->where(function (Builder $query) use ($columns, $like): void {
                foreach ($columns as $column) {
                    $query->orWhereLike($query->qualifyColumn($column), $like);
                }
            });
        }
    }

    /**
     * @return Builder<Person>
     */
    public function children(): Builder
    {
        return static::query()->where(function (Builder $query): void {
            $query->where('father_id', $this->id)->orWhere('mother_id', $this->id);
        });
    }

    /**
     * @return BelongsTo<Barangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function father(): BelongsTo
    {
        return $this->belongsTo(self::class, 'father_id');
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function mother(): BelongsTo
    {
        return $this->belongsTo(self::class, 'mother_id');
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function spouse(): BelongsTo
    {
        return $this->belongsTo(self::class, 'spouse_id');
    }

    /**
     * @return HasMany<PersonVisit, $this>
     */
    public function visits(): HasMany
    {
        return $this->hasMany(PersonVisit::class);
    }

    /**
     * @return HasMany<PersonConcern, $this>
     */
    public function concerns(): HasMany
    {
        return $this->hasMany(PersonConcern::class);
    }

    /**
     * @return HasMany<AffiliationChange, $this>
     */
    public function affiliationChanges(): HasMany
    {
        return $this->hasMany(AffiliationChange::class);
    }
}
