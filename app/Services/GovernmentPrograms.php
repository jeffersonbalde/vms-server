<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Person;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The government programs a person can be recorded under. A person keeps the
 * program's number, so renaming a program never moves anyone. Until the list is
 * first changed it holds the four programs the system started with.
 *
 * @phpstan-type Program array{id: int, name: string}
 */
class GovernmentPrograms
{
    /** What a person without any program is recorded as. */
    public const NONE = 0;

    public const NAME_LIMIT = 30;

    public const MAX_PROGRAMS = 30;

    /** The largest number the people table can hold. */
    private const LARGEST_ID = 255;

    private const DEFAULTS = [
        ['id' => 1, 'name' => '4Ps'],
        ['id' => 2, 'name' => 'AKAP'],
        ['id' => 3, 'name' => 'TUPAD'],
        ['id' => 4, 'name' => 'AICS'],
    ];

    /** @var array{list: list<Program>, next: int}|null The saved list, read once. */
    private ?array $stored = null;

    /**
     * The programs in the order they were added.
     *
     * @return list<Program>
     */
    public function all(): array
    {
        return $this->stored()['list'];
    }

    /**
     * @return array<int, string> keyed by number
     */
    public function names(): array
    {
        return array_column($this->all(), 'name', 'id');
    }

    /** The name to show for what a person is recorded under; nothing when it was never recorded. */
    public function label(?int $id): ?string
    {
        return match ($id) {
            null => null,
            self::NONE => 'None',
            default => $this->names()[$id] ?? null,
        };
    }

    /**
     * The choices offered while a record is filled in, "None" first.
     *
     * @return list<array{value: int, label: string}>
     */
    public function options(): array
    {
        return [
            ['value' => self::NONE, 'label' => 'None'],
            ...array_map(fn (array $program): array => ['value' => $program['id'], 'label' => $program['name']], $this->all()),
        ];
    }

    public function add(string $name, User $by): void
    {
        ['list' => $list, 'next' => $next] = $this->stored();

        // Numbers are not used again while there are new ones, so a phone that
        // is offline cannot put someone into a different program by mistake.
        $id = $next <= self::LARGEST_ID ? $next : min(array_diff(range(1, self::LARGEST_ID), array_column($list, 'id')));

        DB::transaction(function () use ($list, $next, $id, $name, $by): void {
            $this->keep([...$list, ['id' => $id, 'name' => $name]], max($next, $id + 1));
            $this->log($by, "Added the government program {$name}");
        });
    }

    public function rename(int $id, string $name, User $by): void
    {
        ['list' => $list, 'next' => $next] = $this->stored();
        $before = $this->names()[$id];

        if ($before === $name) {
            return;
        }

        $list = array_map(fn (array $program): array => $program['id'] === $id ? ['id' => $id, 'name' => $name] : $program, $list);

        DB::transaction(function () use ($list, $next, $before, $name, $by): void {
            $this->keep($list, $next);
            $this->log($by, "Renamed the government program {$before} to {$name}");
        });
    }

    /** Removes a program; everyone in it is left without one. */
    public function remove(int $id, User $by): void
    {
        ['list' => $list, 'next' => $next] = $this->stored();
        $name = $this->names()[$id];
        $list = array_values(array_filter($list, fn (array $program): bool => $program['id'] !== $id));

        DB::transaction(function () use ($list, $next, $id, $name, $by): void {
            $moved = Person::query()->withTrashed()->where('government_program', $id)->update(['government_program' => self::NONE]);
            $this->keep($list, $next);
            $this->log($by, "Removed the government program {$name}".($moved === 0 ? '' : " ({$moved} ".($moved === 1 ? 'person' : 'people').' left without one)'));
        });
    }

    /**
     * @return array{list: list<Program>, next: int}
     */
    private function stored(): array
    {
        return $this->stored ??= Setting::query()->find('programs')?->value ?? ['list' => self::DEFAULTS, 'next' => count(self::DEFAULTS) + 1];
    }

    /**
     * @param  list<Program>  $list
     */
    private function keep(array $list, int $next): void
    {
        Setting::query()->updateOrCreate(['key' => 'programs'], ['value' => ['list' => $list, 'next' => $next]]);
        $this->stored = null;
    }

    private function log(User $by, string $description): void
    {
        ActivityLog::query()->create(['user_id' => $by->id, 'description' => $description]);
    }
}
