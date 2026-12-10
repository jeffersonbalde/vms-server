<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\SaveUserRequest;
use App\Http\Requests\UserListRequest;
use App\Models\ActivityLog;
use App\Models\Municipality;
use App\Models\User;
use App\Services\Accounts;
use App\Services\UserDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The accounts that may sign in, and the history of what was done.
 */
class UserController extends Controller
{
    private const HISTORY_SHOWN = 30;

    private const USER_HISTORY_SHOWN = 100;

    public function index(UserListRequest $request, UserDirectory $directory): Response
    {
        $filters = $request->filters();
        $page = $directory->page($filters);
        $filters['page'] = $page['page'];

        return Inertia::render('users/index', [
            'filters' => $filters,
            'counts' => $directory->counts(),
            'unplaced' => $directory->unplaced(),
            'options' => $directory->options($filters),
            'places' => Arr::except($page, 'page'),
            'history' => $filters['level'] === 'log' ? $this->history($filters['user']) : [],
            'subject' => $filters['level'] === 'log' && $filters['user'] !== null ? $this->subject($filters['user']) : null,
            'saved' => $request->session()->get('saved'),
        ]);
    }

    /**
     * The account whose activity is shown, if it still exists.
     *
     * @return array{id: int, name: string, role: string, area: string}|null
     */
    private function subject(int $id): ?array
    {
        $user = User::query()->with(['municipality:id,name', 'barangay:id,name'])->find($id);

        return $user === null ? null : [
            'id' => $user->id,
            'name' => $user->name,
            'role' => $user->role?->label() ?? 'No role',
            'area' => $user->areaName(),
        ];
    }

    /**
     * The latest changes and copies, newest first; only one account's own
     * when a user is given.
     *
     * @return list<array{id: int, at: string|null, by: string|null, description: string, person: array{uuid: string, name: string}|null}>
     */
    private function history(?int $userId): array
    {
        return ActivityLog::query()
            ->with(['user:id,name', 'person'])
            ->when($userId, fn ($query, int $id) => $query->where('user_id', $id))
            ->latest('id')
            ->limit($userId === null ? self::HISTORY_SHOWN : self::USER_HISTORY_SHOWN)
            ->get()
            ->map(fn (ActivityLog $entry): array => [
                'id' => $entry->id,
                'at' => $entry->created_at?->toIso8601String(),
                'by' => $entry->user?->name,
                'description' => $entry->description,
                'person' => $entry->person && ! $entry->person->is_placeholder
                    ? ['uuid' => $entry->person->uuid, 'name' => $entry->person->full_name]
                    : null,
            ])
            ->all();
    }

    public function create(Request $request): Response
    {
        return $this->form(null, $this->preset($request));
    }

    /**
     * What the Add user form starts with when it is opened from a place that
     * still needs an account.
     *
     * @return array{role: string, district: int|null, municipality_id: int|null, barangay_id: int|null, purok: string|null}|null
     */
    private function preset(Request $request): ?array
    {
        $role = UserRole::tryFrom((string) $request->query('role'));

        if ($role === null || $role === UserRole::Administrator) {
            return null;
        }

        $number = fn (string $key): ?int => is_numeric($request->query($key)) ? (int) $request->query($key) : null;
        $purok = $request->query('purok');

        return [
            'role' => $role->value,
            'district' => in_array($number('district'), UserDirectory::DISTRICTS, true) ? $number('district') : null,
            'municipality_id' => $number('municipality_id'),
            'barangay_id' => $number('barangay_id'),
            'purok' => is_string($purok) && $purok !== '' ? mb_substr($purok, 0, 30) : null,
        ];
    }

    public function store(SaveUserRequest $request, Accounts $accounts): RedirectResponse
    {
        $accounts->save(new User, $request->validated(), $request->user());

        return to_route('users.index')->with('saved', "The account {$request->validated('username')} was added.");
    }

    public function edit(User $user): Response
    {
        return $this->form($user);
    }

    public function update(SaveUserRequest $request, User $user, Accounts $accounts): RedirectResponse
    {
        $accounts->save($user, $request->validated(), $request->user());

        return to_route('users.index')->with('saved', "The account {$user->username} was saved.");
    }

    /**
     * The roles the form offers. There is only one administrator, so that role
     * is listed only on the administrator's own account.
     *
     * @return list<array{value: string, label: string}>
     */
    private function roleOptions(?User $user): array
    {
        $roles = array_filter(
            UserRole::cases(),
            fn (UserRole $role): bool => $role !== UserRole::Administrator || (bool) $user?->isAdministrator(),
        );

        return array_values(array_map(fn (UserRole $role): array => ['value' => $role->value, 'label' => $role->label()], $roles));
    }

    /**
     * @param  array{role: string, district: int|null, municipality_id: int|null, barangay_id: int|null, purok: string|null}|null  $preset
     */
    private function form(?User $user, ?array $preset = null): Response
    {
        return Inertia::render('users/form', [
            'preset' => $preset,
            'account' => $user === null ? null : [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role?->value,
                'district' => $user->district,
                'municipality_id' => $user->municipality_id,
                'barangay_id' => $user->barangay_id,
                'purok' => $user->purok,
                'is_active' => $user->is_active,
                'isSelf' => $user->is(request()->user()),
            ],
            'roles' => $this->roleOptions($user),
            'municipalities' => Municipality::query()
                ->with(['barangays' => fn ($query) => $query->select('id', 'municipality_id', 'name')->orderBy('name')])
                ->orderBy('name')
                ->get(['id', 'name'])
                ->toArray(),
        ]);
    }
}
