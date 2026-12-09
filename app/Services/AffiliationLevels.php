<?php

namespace App\Services;

use App\Enums\Affiliation;
use App\Enums\GroupColor;
use App\Models\ActivityLog;
use App\Models\Person;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The voter groups and the levels of each one, as set in Settings. Any number
 * of groups from two to Affiliation::MAX_GROUPS can be kept; each has a name
 * and a color, and a firm and a leaning level.
 *
 * @phpstan-type Group array{slot: int, name: string, color: string}
 * @phpstan-type Level array{value: int, group: string, label: string, color: string, leaning: bool}
 */
class AffiliationLevels
{
    public const MIN_GROUPS = 2;

    /** @var array<string, mixed>|null The saved settings, read once. */
    private ?array $stored = null;

    /**
     * The groups voters are totalled in: every color group in the order they
     * were set, then neutral last.
     *
     * @return list<array{name: string, color: string}>
     */
    public function groups(): array
    {
        $neutral = $this->neutral();

        return [
            ...array_map(fn (array $group): array => ['name' => $group['name'], 'color' => $group['color']], $this->choices()),
            ['name' => $neutral['name'], 'color' => $neutral['color']],
        ];
    }

    /**
     * The color groups as chosen in Settings, in the order they are shown.
     *
     * @return list<Group>
     */
    public function choices(): array
    {
        $saved = $this->stored('groups');

        if (! is_array($saved) || $saved === []) {
            return array_map(
                fn (GroupColor $color, int $slot): array => ['slot' => $slot, 'name' => $color->label(), 'color' => $color->hex()],
                GroupColor::defaults(),
                [0, 1],
            );
        }

        // Groups saved before there could be more than two have no slot: they were first and second.
        return array_values(array_map(
            fn (array $group, int $index): array => ['slot' => (int) ($group['slot'] ?? $index), 'name' => $group['name'], 'color' => strtolower($group['color'])],
            $saved,
            array_keys($saved),
        ));
    }

    /**
     * @return array{name: string, color: string}
     */
    public function neutral(): array
    {
        return $this->stored('neutral') ?? ['name' => 'Neutral', 'color' => '#b6bfcc'];
    }

    /**
     * Every level a voter can have, in the order they are shown. With two
     * groups the scale runs from one group's firm level to the other's, with
     * neutral in the middle; with more it lists each group in turn, then neutral.
     *
     * @return list<Level>
     */
    public function all(): array
    {
        $groups = $this->choices();
        $neutral = $this->neutral();
        $level = fn (array $group, bool $leaning): array => [
            'value' => Affiliation::forSlot($group['slot'], $leaning)->value,
            'group' => $group['name'],
            'label' => $group['name'].($leaning ? ' Supporter' : ' Advocate'),
            'color' => $group['color'],
            'leaning' => $leaning,
        ];
        $neutralLevel = ['value' => Affiliation::Neutral->value, 'group' => $neutral['name'], 'label' => $neutral['name'], 'color' => $neutral['color'], 'leaning' => false];

        if (count($groups) === 2) {
            return [$level($groups[0], false), $level($groups[0], true), $neutralLevel, $level($groups[1], true), $level($groups[1], false)];
        }

        return [...array_merge(...array_map(fn (array $group): array => [$level($group, false), $level($group, true)], $groups)), $neutralLevel];
    }

    /**
     * Every value a voter may be given.
     *
     * @return list<int>
     */
    public function values(): array
    {
        return array_column($this->all(), 'value');
    }

    /**
     * Where a level's group sits in groups(): the neutral group is last, and
     * so is a voter with nothing recorded.
     */
    public function groupIndexOf(?Affiliation $level): int
    {
        $neutral = count($this->choices());
        $slot = $level?->slot();

        if ($slot === null) {
            return $neutral;
        }

        $index = array_search($slot, array_column($this->choices(), 'slot'), true);

        return $index === false ? $neutral : $index;
    }

    /**
     * The values that make up each group in groups(), neutral last (as the
     * values of the groups that are not neutral, so it is empty).
     *
     * @return list<list<int>>
     */
    public function groupValues(): array
    {
        return array_map(
            fn (array $group): array => [Affiliation::forSlot($group['slot'], false)->value, Affiliation::forSlot($group['slot'], true)->value],
            $this->choices(),
        );
    }

    /**
     * How many voters each group has now, by slot.
     *
     * @return array<int, int>
     */
    public function voterCounts(): array
    {
        $totals = Person::query()->voters()->toBase()->selectRaw('people.affiliation as level, count(*) as total')->groupBy('people.affiliation')->pluck('total', 'level');
        $counts = [];

        foreach ($this->choices() as $group) {
            $counts[$group['slot']] = (int) ($totals[Affiliation::forSlot($group['slot'], false)->value] ?? 0) + (int) ($totals[Affiliation::forSlot($group['slot'], true)->value] ?? 0);
        }

        return $counts;
    }

    /**
     * Keep new groups. A group is told apart by its slot, so renaming or
     * recoloring one never moves anyone; a group left out is removed and its
     * voters go to the group named in $moves (by slot), or to neutral.
     *
     * @param  list<array{slot: int|null, name: string, color: string}>  $groups
     * @param  array<int, int|string|null>  $moves  Removed slot => the slot that takes its voters, or null for neutral.
     */
    public function save(array $groups, array $moves, User $by): void
    {
        $before = $this->choices();
        $kept = array_values(array_filter(array_column($groups, 'slot'), fn (mixed $slot): bool => $slot !== null));
        $free = array_values(array_diff(range(0, Affiliation::MAX_GROUPS - 1), $kept));
        $value = array_map(function (array $group) use (&$free): array {
            return ['slot' => $group['slot'] ?? array_shift($free), 'name' => $group['name'], 'color' => strtolower($group['color'])];
        }, $groups);

        if ($value == $before) {
            return;
        }

        $removed = array_values(array_filter($before, fn (array $group): bool => ! in_array($group['slot'], array_column($value, 'slot'), true)));
        $names = array_column($value, 'name', 'slot');
        $notes = [];

        DB::transaction(function () use ($value, $removed, $moves, $names, $by, &$notes): void {
            foreach ($removed as $group) {
                $to = $moves[$group['slot']] ?? null;
                $to = $to !== null && isset($names[(int) $to]) ? (int) $to : null;
                $moved = 0;

                foreach ([false, true] as $leaning) {
                    $target = $to === null ? Affiliation::Neutral : Affiliation::forSlot($to, $leaning);
                    $moved += Person::query()->where('affiliation', Affiliation::forSlot($group['slot'], $leaning)->value)->update(['affiliation' => $target->value]);
                }

                $notes[] = $moved === 0 ? "removed {$group['name']}" : "removed {$group['name']} ({$moved} ".($moved === 1 ? 'voter' : 'voters').' moved to '.($to === null ? $this->neutral()['name'] : $names[$to]).')';
            }

            Setting::query()->updateOrCreate(['key' => 'groups'], ['value' => $value]);

            ActivityLog::query()->create([
                'user_id' => $by->id,
                'description' => 'Changed the voter groups to '.$this->join(array_column($value, 'name')).($notes === [] ? '' : '; '.implode(', ', $notes)),
            ]);
        });

        $this->stored = null;
    }

    /**
     * @param  list<string>  $names
     */
    private function join(array $names): string
    {
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode(', ', $names).' and '.$last;
    }

    /**
     * One saved setting. Both are read together, because each read is a trip to the database.
     */
    private function stored(string $key): mixed
    {
        $this->stored ??= Setting::query()->whereIn('key', ['groups', 'neutral'])->get()->mapWithKeys(fn (Setting $setting): array => [$setting->key => $setting->value])->all();

        return $this->stored[$key] ?? null;
    }
}
