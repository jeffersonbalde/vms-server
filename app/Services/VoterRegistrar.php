<?php

namespace App\Services;

use App\Enums\Relation;
use App\Enums\Sector;
use App\Exceptions\InvalidHouseholdLink;
use App\Models\ActivityLog;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Adds a new person to the list.
 */
class VoterRegistrar
{
    /** The most possible duplicates shown for one name. */
    public const DUPLICATE_LIMIT = 5;

    private const DETAILS = [
        'first_name',
        'middle_name',
        'last_name',
        'sex',
        'birthdate',
        'contact_number',
        'barangay_id',
        'purok',
        'income_level',
        'education',
        'government_program',
        'uses_social_media',
    ];

    public function __construct(private VoterEditor $editor) {}

    /**
     * Save a new person and, when asked, place them in an existing household.
     * Nothing is saved when the family connection is refused.
     *
     * @param  array<string, mixed>  $input  Validated by StoreVoterRequest.
     *
     * @throws InvalidHouseholdLink
     */
    public function register(array $input, User $by): Person
    {
        return DB::transaction(function () use ($input, $by): Person {
            $person = new Person([
                ...Arr::only($input, [...self::DETAILS, 'uuid']),
                'recorded_age' => $input['birthdate'] ? null : $input['recorded_age'],
                'sectors' => Sector::normalize($input['sectors'] ?? null),
                'consented_at' => now(),
            ]);
            $person->affiliation = $person->isVoter() ? $input['affiliation'] : null;
            $person->forceFill(['created_by' => $by->id, 'updated_by' => $by->id])->save();

            ActivityLog::query()->create([
                'user_id' => $by->id,
                'person_id' => $person->id,
                'description' => 'Added to the list',
            ]);

            if ($input['household'] === 'join') {
                $this->editor->link(
                    Person::query()->where('uuid', $input['relative_of'])->firstOrFail(),
                    $person,
                    Relation::from($input['relation']),
                    (bool) $input['also_child_of_spouse'],
                    $by,
                );
            }

            return $person;
        });
    }

    /**
     * People in the viewer's area already listed under the same first and last
     * name. A middle name only tells two of them apart when both are recorded.
     * The person being edited is never their own duplicate.
     *
     * @return Collection<int, Person>
     */
    public function possibleDuplicates(User $viewer, string $firstName, ?string $middleName, string $lastName, ?Person $except = null): Collection
    {
        $literal = fn (string $text): string => addcslashes($text, '%_\\');

        return Person::query()
            ->with('barangay.municipality')
            ->withinAreaOf($viewer)
            ->where('is_placeholder', false)
            ->when($except, fn (Builder $query) => $query->whereKeyNot($except->id))
            ->whereLike('first_name', $literal($firstName))
            ->whereLike('last_name', $literal($lastName))
            ->when($middleName, fn (Builder $query) => $query->where(function (Builder $query) use ($literal, $middleName): void {
                $query->whereNull('middle_name')
                    ->orWhere('middle_name', '')
                    ->orWhereLike('middle_name', $literal(mb_substr($middleName, 0, 1)).'%');
            }))
            ->orderBy('id')
            ->limit(self::DUPLICATE_LIMIT)
            ->get();
    }
}
