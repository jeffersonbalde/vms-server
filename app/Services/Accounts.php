<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Adds and changes the accounts that may sign in. Accounts are deactivated
 * rather than deleted, so the history keeps saying who did what.
 */
class Accounts
{
    /**
     * @param  array<string, mixed>  $input  Validated by SaveUserRequest.
     */
    public function save(User $account, array $input, User $by): void
    {
        $isNew = ! $account->exists;

        $account->forceFill([
            'name' => $input['name'],
            'username' => $input['username'],
            'email' => $input['email'] ?? null,
            'role' => $input['role'],
            'district' => $input['district'] ?? null,
            'municipality_id' => $input['municipality_id'] ?? null,
            'barangay_id' => $input['barangay_id'] ?? null,
            'purok' => $input['purok'] ?? null,
            'is_active' => (bool) $input['is_active'],
        ]);

        $newPassword = filled($input['password'] ?? null);

        if ($newPassword) {
            // A new token also ends any "remember me" sign-in.
            $account->forceFill(['password' => $input['password'], 'remember_token' => Str::random(60)]);
        }

        if (! $account->isDirty()) {
            return;
        }

        $events = $isNew
            ? ["Added the account {$account->username} ({$account->role->label()})"]
            : $this->changes($account, $newPassword);

        $signOutPhones = ! $isNew && ($newPassword || $account->isDirty(['role', 'is_active']));

        DB::transaction(function () use ($account, $events, $by, $signOutPhones): void {
            $account->save();

            if ($signOutPhones) {
                $account->tokens()->delete();
            }

            foreach ($events as $description) {
                ActivityLog::query()->create(['user_id' => $by->id, 'description' => $description]);
            }
        });
    }

    /**
     * @return list<string>
     */
    private function changes(User $account, bool $newPassword): array
    {
        $changed = array_keys($account->getDirty());
        $events = [];

        if (array_diff($changed, ['password', 'remember_token', 'is_active']) !== []) {
            $events[] = "Changed the account {$account->username} ({$account->role->label()})";
        }

        if (in_array('is_active', $changed, true)) {
            $events[] = ($account->is_active ? 'Activated' : 'Deactivated')." the account {$account->username}";
        }

        if ($newPassword) {
            $events[] = "Set a new password for {$account->username}";
        }

        return $events;
    }
}
