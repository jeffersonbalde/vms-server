<?php

namespace App\Services;

use App\Enums\Relation;
use App\Enums\Sex;
use App\Exceptions\InvalidHouseholdLink;
use App\Models\Household;
use App\Models\Person;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class HouseholdLinker
{
    private const PARENT_COLUMNS = ['father_id', 'mother_id'];

    /**
     * Record that $relative is the $relation of $person.
     *
     * @param  bool  $alsoChildOfSpouse  For a son or daughter, record the person's spouse as the other parent.
     *
     * @throws InvalidHouseholdLink
     */
    public function link(Person $person, Person $relative, Relation $relation, bool $alsoChildOfSpouse = true): void
    {
        DB::transaction(function () use ($person, $relative, $relation, $alsoChildOfSpouse): void {
            $person = Person::query()->lockForUpdate()->findOrFail($person->id);
            $relative = Person::query()->lockForUpdate()->findOrFail($relative->id);

            if ($person->is($relative)) {
                throw new InvalidHouseholdLink('A person cannot be connected to themselves.');
            }

            if ($relation->requiredSex() !== null && $relative->sex !== $relation->requiredSex()) {
                throw new InvalidHouseholdLink("The sex recorded for {$relative->full_name} does not match \"{$relation->value}\".");
            }

            match ($relation) {
                Relation::Father => $this->addParent($person, $relative, 'father_id'),
                Relation::Mother => $this->addParent($person, $relative, 'mother_id'),
                Relation::Spouse => $this->addSpouse($person, $relative),
                Relation::Son, Relation::Daughter => $this->addChild($person, $relative, $alsoChildOfSpouse),
                Relation::Brother, Relation::Sister => $this->addSibling($person, $relative),
            };

            $this->refreshHouseholds([$person->id, $relative->id]);
        });
    }

    /**
     * Remove the connection between two people: a direct one (parent, child or
     * spouse), or siblings who are joined only by an unrecorded parent, where
     * $second is taken out of that family.
     *
     * @throws InvalidHouseholdLink
     */
    public function unlink(Person $first, Person $second): void
    {
        DB::transaction(function () use ($first, $second): void {
            $first = Person::query()->lockForUpdate()->findOrFail($first->id);
            $second = Person::query()->lockForUpdate()->findOrFail($second->id);
            $parentIds = array_filter([...array_values($first->only(self::PARENT_COLUMNS)), ...array_values($second->only(self::PARENT_COLUMNS))]);
            $removed = false;

            foreach ([[$first, $second], [$second, $first]] as [$one, $other]) {
                foreach ([...self::PARENT_COLUMNS, 'spouse_id'] as $column) {
                    if ($one->{$column} === $other->id) {
                        $one->forceFill([$column => null])->save();
                        $removed = true;
                    }
                }
            }

            if (! $removed) {
                $this->leaveStandInFamily($first, $second);
            }

            $this->dropUnneededPlaceholders($parentIds);
            $this->refreshHouseholds([$first->id, $second->id]);
        });
    }

    /**
     * Everyone connected to the given people, including unrecorded parents.
     *
     * @param  list<int>  $personIds
     * @return Collection<int, Person>
     */
    public function connectedTo(array $personIds): Collection
    {
        $found = new Collection;
        $seen = [];
        $frontier = $personIds;

        while ($frontier !== []) {
            $batch = Person::query()->whereKey($frontier)->get();
            $found = $found->concat($batch);

            foreach ($frontier as $id) {
                $seen[$id] = true;
            }

            $referenced = $batch->flatMap(fn (Person $person): array => [
                $person->father_id, $person->mother_id, $person->spouse_id,
            ]);

            $referring = Person::query()
                ->whereIn('father_id', $frontier)
                ->orWhereIn('mother_id', $frontier)
                ->orWhereIn('spouse_id', $frontier)
                ->pluck('id');

            $frontier = $referenced->concat($referring)
                ->filter()
                ->unique()
                ->reject(fn (int $id): bool => isset($seen[$id]))
                ->values()
                ->all();
        }

        return $found;
    }

    /**
     * Put every group of connected people in one household. A group with
     * fewer than two recorded people has none.
     *
     * @param  list<int>  $personIds
     */
    public function refreshHouseholds(array $personIds): void
    {
        $handled = [];
        $claimed = [];
        $previous = [];

        foreach ($personIds as $personId) {
            if (isset($handled[$personId])) {
                continue;
            }

            $members = $this->connectedTo([$personId]);

            foreach ($members as $member) {
                $handled[$member->id] = true;
            }

            $existing = $members->pluck('household_id')->filter()->unique()->values();
            $previous = [...$previous, ...$existing->all()];
            $householdId = null;

            if ($members->where('is_placeholder', false)->count() >= 2) {
                $householdId = $existing->first(fn (int $id): bool => ! isset($claimed[$id]))
                    ?? Household::query()->create()->id;
                $claimed[$householdId] = true;
            }

            Person::query()->whereKey($members->modelKeys())->update(['household_id' => $householdId]);
        }

        Household::query()->whereKey($previous)->whereDoesntHave('people')->delete();
    }

    private function addParent(Person $child, Person $parent, string $column): void
    {
        if ($this->isDescendant($parent, $child)) {
            throw new InvalidHouseholdLink("{$parent->full_name} is a descendant and cannot be a parent.");
        }

        if ($child->spouse_id === $parent->id) {
            throw new InvalidHouseholdLink('A spouse cannot also be a parent.');
        }

        $placeholder = $this->placeholderParent($child);
        $current = $child->{$column} === null ? null : Person::query()->find($child->{$column});

        if ($current !== null && ! $current->is_placeholder) {
            throw new InvalidHouseholdLink("{$child->full_name} already has a ".($column === 'father_id' ? 'father' : 'mother').' on record.');
        }

        if ($placeholder !== null) {
            $this->replacePlaceholder($placeholder, $parent, $column);
            $child->refresh();
        }

        $child->forceFill([$column => $parent->id])->save();
    }

    private function addSpouse(Person $person, Person $spouse): void
    {
        if ($person->spouse_id !== null || $spouse->spouse_id !== null) {
            throw new InvalidHouseholdLink('One of them already has a spouse on record.');
        }

        if ($this->isDescendant($person, $spouse) || $this->isDescendant($spouse, $person) || $this->areSiblings($person, $spouse)) {
            throw new InvalidHouseholdLink('Close relatives cannot be recorded as spouses.');
        }

        if ($person->isMinor() || $spouse->isMinor()) {
            throw new InvalidHouseholdLink('A person under 18 cannot be recorded as a spouse.');
        }

        $person->forceFill(['spouse_id' => $spouse->id])->save();
        $spouse->forceFill(['spouse_id' => $person->id])->save();
    }

    private function addChild(Person $parent, Person $child, bool $alsoChildOfSpouse): void
    {
        if ($this->isDescendant($parent, $child) || $parent->spouse_id === $child->id) {
            throw new InvalidHouseholdLink("{$child->full_name} cannot be recorded as a child.");
        }

        if ($parent->sex === null) {
            throw new InvalidHouseholdLink('Record the sex of the parent first.');
        }

        $parents = [$this->parentColumn($parent) => $parent];
        $spouse = $alsoChildOfSpouse ? $parent->spouse : null;

        if ($spouse?->sex !== null && ! isset($parents[$this->parentColumn($spouse)])) {
            $parents[$this->parentColumn($spouse)] = $spouse;
        }

        $changed = false;

        foreach ($parents as $column => $newParent) {
            if ($child->{$column} === $newParent->id) {
                continue;
            }

            $current = $child->{$column} === null ? null : Person::query()->find($child->{$column});

            if ($current !== null && ! $current->is_placeholder) {
                throw new InvalidHouseholdLink("{$child->full_name} already has a ".($column === 'father_id' ? 'father' : 'mother').' on record.');
            }

            if ($current !== null) {
                $this->replacePlaceholder($current, $newParent, $column);
                $child->refresh();
            }

            $child->forceFill([$column => $newParent->id])->save();
            $changed = true;
        }

        if (! $changed) {
            throw new InvalidHouseholdLink('They are already connected.');
        }
    }

    private function addSibling(Person $person, Person $sibling): void
    {
        if ($this->isDescendant($person, $sibling) || $this->isDescendant($sibling, $person) || $person->spouse_id === $sibling->id) {
            throw new InvalidHouseholdLink('They cannot be recorded as siblings.');
        }

        if ($this->areSiblings($person, $sibling)) {
            throw new InvalidHouseholdLink('They are already recorded as siblings.');
        }

        if ($this->hasNoParents($person) && $this->hasNoParents($sibling)) {
            $placeholder = $this->createPlaceholder($person);
            $person->forceFill(['father_id' => $placeholder->id])->save();
            $sibling->forceFill(['father_id' => $placeholder->id])->save();

            return;
        }

        if ($this->hasNoParents($person)) {
            $person->forceFill($sibling->only(self::PARENT_COLUMNS))->save();

            return;
        }

        foreach (self::PARENT_COLUMNS as $column) {
            $person->refresh();
            $sibling->refresh();

            if ($person->{$column} === null || $person->{$column} === $sibling->{$column}) {
                continue;
            }

            if ($sibling->{$column} === null) {
                $sibling->forceFill([$column => $person->{$column}])->save();

                continue;
            }

            $mine = Person::query()->findOrFail($person->{$column});
            $theirs = Person::query()->findOrFail($sibling->{$column});

            if ($theirs->is_placeholder) {
                $this->replacePlaceholder($theirs, $mine, $column);
            } elseif ($mine->is_placeholder) {
                $this->replacePlaceholder($mine, $theirs, $column);
            } else {
                throw new InvalidHouseholdLink("{$sibling->full_name} has different parents on record.");
            }
        }

        $person->refresh();
        $sibling->refresh();

        if (! $this->areSiblings($person, $sibling)) {
            $sibling->forceFill(array_filter($person->only(self::PARENT_COLUMNS)))->save();
        }
    }

    /**
     * Give every child of an unrecorded parent the real parent instead.
     */
    private function replacePlaceholder(Person $placeholder, Person $parent, string $column): void
    {
        foreach (self::PARENT_COLUMNS as $oldColumn) {
            Person::query()->where($oldColumn, $placeholder->id)->get()
                ->each(function (Person $child) use ($oldColumn, $column, $parent): void {
                    $taken = $oldColumn !== $column ? $child->{$column} : null;

                    if ($taken !== null && $taken !== $parent->id) {
                        throw new InvalidHouseholdLink("{$child->full_name} has different parents on record.");
                    }

                    $child->forceFill([$oldColumn => null])->forceFill([$column => $parent->id])->save();
                });
        }

        $placeholder->forceDelete();
    }

    private function leaveStandInFamily(Person $staying, Person $leaving): void
    {
        if (! $this->areSiblings($staying, $leaving)) {
            throw new InvalidHouseholdLink('There is no direct link to remove.');
        }

        $columns = array_values(array_filter(
            self::PARENT_COLUMNS,
            fn (string $column): bool => $leaving->{$column} !== null && $leaving->{$column} === $staying->{$column},
        ));

        $shared = array_map(fn (string $column): int => $leaving->{$column}, $columns);

        if (Person::query()->whereKey($shared)->where('is_placeholder', false)->exists()) {
            throw new InvalidHouseholdLink("They share a recorded parent. Open {$leaving->full_name} and remove the parent link instead.");
        }

        $leaving->forceFill(array_fill_keys($columns, null))->save();
    }

    /**
     * A stand-in parent only means something while it joins two or more children.
     *
     * @param  array<int, int>  $personIds
     */
    private function dropUnneededPlaceholders(array $personIds): void
    {
        Person::query()->whereKey($personIds)->where('is_placeholder', true)->get()
            ->each(function (Person $placeholder): void {
                if ($placeholder->children()->count() >= 2) {
                    return;
                }

                foreach (self::PARENT_COLUMNS as $column) {
                    Person::query()->where($column, $placeholder->id)->update([$column => null]);
                }

                $placeholder->forceDelete();
            });
    }

    private function placeholderParent(Person $person): ?Person
    {
        $ids = array_filter($person->only(self::PARENT_COLUMNS));

        return Person::query()->whereKey($ids)->where('is_placeholder', true)->first();
    }

    private function createPlaceholder(Person $child): Person
    {
        $placeholder = new Person([
            'first_name' => 'Unrecorded parent',
            'barangay_id' => $child->barangay_id,
            'purok' => $child->purok,
        ]);
        $placeholder->forceFill(['is_placeholder' => true])->save();

        return $placeholder;
    }

    private function parentColumn(Person $parent): string
    {
        return $parent->sex === Sex::Female ? 'mother_id' : 'father_id';
    }

    private function hasNoParents(Person $person): bool
    {
        return $person->father_id === null && $person->mother_id === null;
    }

    private function areSiblings(Person $first, Person $second): bool
    {
        return ($first->father_id !== null && $first->father_id === $second->father_id)
            || ($first->mother_id !== null && $first->mother_id === $second->mother_id);
    }

    /**
     * Whether $person descends from $ancestor.
     */
    private function isDescendant(Person $person, Person $ancestor): bool
    {
        $seen = [];
        $frontier = array_values(array_filter($person->only(self::PARENT_COLUMNS)));

        while ($frontier !== []) {
            if (in_array($ancestor->id, $frontier, true)) {
                return true;
            }

            foreach ($frontier as $id) {
                $seen[$id] = true;
            }

            $frontier = Person::query()->whereKey($frontier)->get(self::PARENT_COLUMNS)
                ->flatMap(fn (Person $parent): array => [$parent->father_id, $parent->mother_id])
                ->filter()
                ->reject(fn (int $id): bool => isset($seen[$id]))
                ->values()
                ->all();
        }

        return false;
    }
}
