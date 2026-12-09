<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * An administrator with an easy password, for development on this computer.
 */
class AdminUserSeeder extends Seeder
{
    /**
     * Create the default administrator once. An existing one is left alone, so
     * a changed password is never reset.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The default administrator is only for development.');
        }

        if (User::query()->where('username', 'admin')->exists()) {
            return;
        }

        (new User)->forceFill([
            'name' => 'Administrator',
            'username' => 'admin',
            'email' => 'admin@vms.test',
            'email_verified_at' => now(),
            'password' => 'password',
            'role' => UserRole::Administrator,
        ])->save();
    }
}
