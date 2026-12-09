<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Users page. Every place has its own account, so the page is built one
 * level at a time: a row is a place (the whole system, the province, a
 * district, a municipality, a barangay or a purok) with the accounts that
 * look after it. Places with no active account are the ones to fill in.
 *
 * @phpstan-type Filters array{level: string, q: string, municipality: int|null, barangay: int|null, gaps: bool, user: int|null, per_page: string, page: int}
 * @phpstan-type Holder array{id: int, name: string, isActive: bool}
 * @phpstan-type Place array{key: string, place: string, level: string, parent: string|null, grandparent: string|null, users: list<Holder>, covered: int|null, known: int|null, count: int|null, add: array<string, string|int>}
 */
class UserDirectory
{
    public const LEVELS = ['top', 'municipality', 'barangay', 'purok', 'log'];

    public const DISTRICTS = [1, 2];

    public const PROVINCE = 'Zamboanga del Sur';

    /** The most rows "All" shows at once, so the browser stays usable. */
    public const SHOW_ALL_LIMIT = 2000;

    /**
     * How many accounts each tab holds.
     *
     * @return array{top: int, municipality: int, barangay: int, purok: int}
     */
    public function counts(): array
    {
        $byRole = User::query()->toBase()->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');
        $of = fn (UserRole ...$roles): int => (int) collect($roles)->sum(fn (UserRole $role): int => (int) ($byRole[$role->value] ?? 0));

        return [
            'top' => $of(UserRole::Administrator, UserRole::ProvincialCoordinator, UserRole::DistrictCoordinator),
            'municipality' => $of(UserRole::MunicipalCoordinator),
            'barangay' => $of(UserRole::BarangayCoordinator),
            'purok' => $of(UserRole::PurokPresident),
        ];
    }

    /**
     * Accounts that cannot be shown in a place because the role has no
     * complete area, so nobody would otherwise notice them.
     *
     * @return array{total: int, people: list<array{id: int, name: string}>}
     */
    public function unplaced(): array
    {
        $query = User::query()->where(fn (EloquentBuilder $query) => $query
            ->whereNull('role')
            ->orWhere(fn (EloquentBuilder $query) => $query->where('role', UserRole::DistrictCoordinator)->whereNull('district'))
            ->orWhere(fn (EloquentBuilder $query) => $query->where('role', UserRole::MunicipalCoordinator)->whereNull('municipality_id'))
            ->orWhere(fn (EloquentBuilder $query) => $query->where('role', UserRole::BarangayCoordinator)->whereNull('barangay_id'))
            ->orWhere(fn (EloquentBuilder $query) => $query->where('role', UserRole::PurokPresident)
                ->where(fn (EloquentBuilder $query) => $query->whereNull('barangay_id')->orWhereNull('purok'))));

        $shown = (clone $query)->orderBy('name')->limit(5)->get(['id', 'name']);

        return [
            'total' => $shown->count() < 5 ? $shown->count() : $query->count(),
            'people' => $shown->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])->all(),
        ];
    }

    /**
     * The rows of a tab, one page of them.
     *
     * @param  Filters  $filters
     * @return array{rows: list<Place>, total: int, from: int, to: int, lastPage: int, page: int}
     */
    public function page(array $filters): array
    {
        return match ($filters['level']) {
            'top' => $this->top(),
            'municipality' => $this->municipalities($filters),
            'barangay' => $this->barangays($filters),
            'purok' => $this->puroks($filters),
            default => $this->shape([], 0, 1, 0, 1),
        };
    }

    /**
     * The choices for the municipality and barangay lists.
     *
     * @param  Filters  $filters
     * @return array{municipalities: list<array{id: int, name: string}>, barangays: list<array{id: int, name: string}>}
     */
    public function options(array $filters): array
    {
        if (! in_array($filters['level'], ['barangay', 'purok'], true)) {
            return ['municipalities' => [], 'barangays' => []];
        }

        return [
            'municipalities' => Municipality::query()->orderBy('name')->get(['id', 'name'])->map(fn (Municipality $place): array => ['id' => $place->id, 'name' => $place->name])->all(),
            'barangays' => $filters['level'] === 'purok' && $filters['municipality'] !== null
                ? Barangay::query()->where('municipality_id', $filters['municipality'])->orderBy('name')->get(['id', 'name'])->map(fn (Barangay $place): array => ['id' => $place->id, 'name' => $place->name])->all()
                : [],
        ];
    }

    /**
     * The whole system, the province and the districts.
     *
     * @return array{rows: list<Place>, total: int, from: int, to: int, lastPage: int, page: int}
     */
    private function top(): array
    {
        $users = User::query()
            ->whereIn('role', [UserRole::Administrator, UserRole::ProvincialCoordinator, UserRole::DistrictCoordinator])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'role', 'district', 'is_active']);

        $holders = fn (UserRole $role, ?int $district = null): array => $users
            ->filter(fn (User $user): bool => $user->role === $role && ($district === null || $user->district === $district))
            ->map(fn (User $user): array => $this->holder($user))
            ->values()
            ->all();

        $rows = [
            $this->place('system', 'Whole system', 'System', ['role' => UserRole::Administrator->value], $holders(UserRole::Administrator)),
            $this->place('province', self::PROVINCE, 'Province', ['role' => UserRole::ProvincialCoordinator->value], $holders(UserRole::ProvincialCoordinator)),
            ...array_map(
                fn (int $district): array => $this->place("district-{$district}", "District {$district}", 'District', ['role' => UserRole::DistrictCoordinator->value, 'district' => $district], $holders(UserRole::DistrictCoordinator, $district)),
                self::DISTRICTS,
            ),
        ];

        return $this->shape($rows, count($rows), 1, 0, 1);
    }

    /**
     * @param  Filters  $filters
     * @return array{rows: list<Place>, total: int, from: int, to: int, lastPage: int, page: int}
     */
    private function municipalities(array $filters): array
    {
        $like = $this->like($filters['q']);
        $query = Municipality::query()
            ->withCount('barangays')
            ->when($like, fn (EloquentBuilder $query, string $like) => $query->where(fn (EloquentBuilder $query) => $query
                ->where('municipalities.name', 'like', $like)
                ->orWhereIn('municipalities.id', $this->named(UserRole::MunicipalCoordinator, 'municipality_id', $like))))
            ->when($filters['gaps'], fn (EloquentBuilder $query) => $query->whereNotIn('municipalities.id', $this->active(UserRole::MunicipalCoordinator, 'municipality_id')))
            ->orderBy('municipalities.name');

        [$total, $page, $lastPage, $offset, $limit] = $this->window($query, $filters);
        $municipalities = $query->offset($offset)->limit($limit)->get();
        $holders = $this->holdersOf(UserRole::MunicipalCoordinator, 'municipality_id', $municipalities->modelKeys());

        $rows = $municipalities->map(fn (Municipality $municipality): array => [
            ...$this->place(
                "municipality-{$municipality->id}",
                $municipality->name,
                'Municipality',
                ['role' => UserRole::MunicipalCoordinator->value, 'municipality_id' => $municipality->id],
                $holders[$municipality->id] ?? [],
                parent: "District {$municipality->district}",
            ),
            'count' => (int) $municipality->getAttribute('barangays_count'),
        ])->all();

        return $this->shape($rows, $total, $page, $offset, $lastPage);
    }

    /**
     * @param  Filters  $filters
     * @return array{rows: list<Place>, total: int, from: int, to: int, lastPage: int, page: int}
     */
    private function barangays(array $filters): array
    {
        $like = $this->like($filters['q']);
        $query = Barangay::query()
            ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
            ->select(['barangays.id', 'barangays.name', 'barangays.municipality_id', 'municipalities.name as municipality_name'])
            ->when($filters['municipality'], fn (EloquentBuilder $query, int $id) => $query->where('barangays.municipality_id', $id))
            ->when($like, fn (EloquentBuilder $query, string $like) => $query->where(fn (EloquentBuilder $query) => $query
                ->where('barangays.name', 'like', $like)
                ->orWhere('municipalities.name', 'like', $like)
                ->orWhereIn('barangays.id', $this->named(UserRole::BarangayCoordinator, 'barangay_id', $like))))
            ->when($filters['gaps'], fn (EloquentBuilder $query) => $query->whereNotIn('barangays.id', $this->active(UserRole::BarangayCoordinator, 'barangay_id')))
            ->orderBy('municipalities.name')
            ->orderBy('barangays.name');

        [$total, $page, $lastPage, $offset, $limit] = $this->window($query, $filters);
        $barangays = $query->offset($offset)->limit($limit)->get();
        $ids = $barangays->modelKeys();
        $holders = $this->holdersOf(UserRole::BarangayCoordinator, 'barangay_id', $ids);
        $puroks = $this->purokCoverage($ids);

        $rows = $barangays->map(fn (Barangay $barangay): array => [
            ...$this->place(
                "barangay-{$barangay->id}",
                $barangay->name,
                'Barangay',
                ['role' => UserRole::BarangayCoordinator->value, 'municipality_id' => $barangay->municipality_id, 'barangay_id' => $barangay->id],
                $holders[$barangay->id] ?? [],
                parent: (string) $barangay->getAttribute('municipality_name'),
            ),
            'covered' => $puroks[$barangay->id]['covered'] ?? 0,
            'known' => $puroks[$barangay->id]['known'] ?? 0,
        ])->all();

        return $this->shape($rows, $total, $page, $offset, $lastPage);
    }

    /**
     * A purok is known from the voters recorded in it or from the president
     * that was given to it, so a purok nobody has written down does not exist yet.
     *
     * @param  Filters  $filters
     * @return array{rows: list<Place>, total: int, from: int, to: int, lastPage: int, page: int}
     */
    private function puroks(array $filters): array
    {
        $recorded = DB::table('people')
            ->select(['barangay_id', 'purok'])
            ->where('is_placeholder', false)
            ->whereNotNull('purok')
            ->where('purok', '!=', '')
            ->groupBy('barangay_id', 'purok');

        $given = DB::table('users')
            ->select(['barangay_id', 'purok'])
            ->where('role', UserRole::PurokPresident->value)
            ->whereNotNull('barangay_id')
            ->whereNotNull('purok')
            ->where('purok', '!=', '')
            ->groupBy('barangay_id', 'purok');

        $like = $this->like($filters['q']);
        $presidents = fn (bool $activeOnly, ?string $like = null) => fn (QueryBuilder $sub) => $sub
            ->from('users')
            ->selectRaw('1')
            ->where('users.role', UserRole::PurokPresident->value)
            ->whereColumn('users.barangay_id', 'places.barangay_id')
            ->whereColumn('users.purok', 'places.purok')
            ->when($activeOnly, fn (QueryBuilder $sub) => $sub->where('users.is_active', true))
            ->when($like, fn (QueryBuilder $sub, string $like) => $sub->where('users.name', 'like', $like));

        $query = DB::query()
            ->fromSub($recorded->union($given), 'places')
            ->join('barangays', 'barangays.id', '=', 'places.barangay_id')
            ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
            ->select(['places.barangay_id', 'places.purok', 'barangays.name as barangay_name', 'municipalities.name as municipality_name'])
            ->when($filters['municipality'], fn (QueryBuilder $query, int $id) => $query->where('barangays.municipality_id', $id))
            ->when($filters['barangay'], fn (QueryBuilder $query, int $id) => $query->where('places.barangay_id', $id))
            ->when($like, fn (QueryBuilder $query, string $like) => $query->where(fn (QueryBuilder $query) => $query
                ->where('places.purok', 'like', $like)
                ->orWhere('barangays.name', 'like', $like)
                ->orWhere('municipalities.name', 'like', $like)
                ->orWhereExists($presidents(false, $like))))
            ->when($filters['gaps'], fn (QueryBuilder $query) => $query->whereNotExists($presidents(true)))
            ->orderBy('municipalities.name')
            ->orderBy('barangays.name')
            ->orderByRaw('places.purok + 0')
            ->orderBy('places.purok');

        [$total, $page, $lastPage, $offset, $limit] = $this->window($query, $filters);
        $places = $query->offset($offset)->limit($limit)->get();

        $holders = User::query()
            ->where('role', UserRole::PurokPresident)
            ->whereIn('barangay_id', $places->pluck('barangay_id')->unique()->all())
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'barangay_id', 'purok', 'is_active'])
            ->groupBy(fn (User $user): string => $this->purokKey($user->barangay_id, $user->purok));

        $barangayIds = Barangay::query()->whereIn('id', $places->pluck('barangay_id')->unique()->all())->get(['id', 'municipality_id'])->pluck('municipality_id', 'id');

        $rows = $places->map(fn (object $place): array => $this->place(
            "purok-{$place->barangay_id}-{$place->purok}",
            "Purok {$place->purok}",
            'Purok',
            ['role' => UserRole::PurokPresident->value, 'municipality_id' => $barangayIds[$place->barangay_id] ?? '', 'barangay_id' => $place->barangay_id, 'purok' => $place->purok],
            ($holders[$this->purokKey($place->barangay_id, $place->purok)] ?? collect())->map(fn (User $user): array => $this->holder($user))->all(),
            parent: $place->barangay_name,
            grandparent: $place->municipality_name,
        ))->all();

        return $this->shape($rows, $total, $page, $offset, $lastPage);
    }

    /**
     * For each barangay, the puroks that have an active president and the
     * puroks it is known to have.
     *
     * @param  list<int>  $barangayIds
     * @return array<int, array{covered: int, known: int}>
     */
    private function purokCoverage(array $barangayIds): array
    {
        if ($barangayIds === []) {
            return [];
        }

        $known = [];
        $covered = [];

        $recorded = DB::table('people')
            ->whereIn('barangay_id', $barangayIds)
            ->where('is_placeholder', false)
            ->whereNotNull('purok')
            ->where('purok', '!=', '')
            ->distinct()
            ->get(['barangay_id', 'purok']);

        foreach ($recorded as $row) {
            $known[$row->barangay_id][$this->purokKey($row->barangay_id, $row->purok)] = true;
        }

        $presidents = User::query()
            ->where('role', UserRole::PurokPresident)
            ->whereIn('barangay_id', $barangayIds)
            ->whereNotNull('purok')
            ->get(['barangay_id', 'purok', 'is_active']);

        foreach ($presidents as $president) {
            $key = $this->purokKey($president->barangay_id, $president->purok);
            $known[$president->barangay_id][$key] = true;

            if ($president->is_active) {
                $covered[$president->barangay_id][$key] = true;
            }
        }

        $result = [];

        foreach ($barangayIds as $id) {
            $result[$id] = ['covered' => count($covered[$id] ?? []), 'known' => count($known[$id] ?? [])];
        }

        return $result;
    }

    private function purokKey(int|string|null $barangayId, int|string|null $purok): string
    {
        return $barangayId.'|'.mb_strtolower(trim((string) $purok));
    }

    /**
     * The accounts of one role in each of the given places, active ones first.
     *
     * @param  list<int|string>  $ids
     * @return array<int, list<Holder>>
     */
    private function holdersOf(UserRole $role, string $column, array $ids): array
    {
        return User::query()
            ->where('role', $role)
            ->whereIn($column, $ids)
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', $column, 'is_active'])
            ->groupBy($column)
            ->map(fn (Collection $users): array => $users->map(fn (User $user): array => $this->holder($user))->all())
            ->all();
    }

    /**
     * @return Holder
     */
    private function holder(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'isActive' => (bool) $user->is_active];
    }

    /**
     * @param  array<string, string|int>  $add  What the Add user form starts with.
     * @param  list<Holder>  $users
     * @return Place
     */
    private function place(string $key, string $place, string $level, array $add, array $users, ?string $parent = null, ?string $grandparent = null): array
    {
        return [
            'key' => $key,
            'place' => $place,
            'level' => $level,
            'parent' => $parent,
            'grandparent' => $grandparent,
            'users' => $users,
            'covered' => null,
            'known' => null,
            'count' => null,
            'add' => $add,
        ];
    }

    /**
     * @param  list<Place>  $rows
     * @return array{rows: list<Place>, total: int, from: int, to: int, lastPage: int, page: int}
     */
    private function shape(array $rows, int $total, int $page, int $offset, int $lastPage): array
    {
        return [
            'rows' => $rows,
            'total' => $total,
            'from' => $rows === [] ? 0 : $offset + 1,
            'to' => $offset + count($rows),
            'lastPage' => $lastPage,
            'page' => $page,
        ];
    }

    /**
     * Which rows of the filtered list to read.
     *
     * @param  EloquentBuilder<*>|QueryBuilder  $query
     * @param  Filters  $filters
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int}
     */
    private function window(EloquentBuilder|QueryBuilder $query, array $filters): array
    {
        $total = (clone $query)->reorder()->count();
        $perPage = $filters['per_page'] === 'all' ? self::SHOW_ALL_LIMIT : (int) $filters['per_page'];
        $lastPage = $filters['per_page'] === 'all' ? 1 : max(1, (int) ceil($total / $perPage));
        $page = min($filters['page'], $lastPage);

        return [$total, $page, $lastPage, ($page - 1) * $perPage, $perPage];
    }

    private function like(string $typed): ?string
    {
        $typed = trim(str_replace(['%', '_', '\\'], ' ', $typed));

        return $typed === '' ? null : "%{$typed}%";
    }

    /**
     * The places (ids) that have an active account of the role.
     *
     * @return EloquentBuilder<User>
     */
    private function active(UserRole $role, string $column): EloquentBuilder
    {
        return User::query()->where('role', $role)->where('is_active', true)->whereNotNull($column)->select($column);
    }

    /**
     * The places (ids) that have an account of the role whose name matches.
     *
     * @return EloquentBuilder<User>
     */
    private function named(UserRole $role, string $column, string $like): EloquentBuilder
    {
        return User::query()->where('role', $role)->where('name', 'like', $like)->whereNotNull($column)->select($column);
    }
}
