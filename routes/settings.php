<?php

use App\Http\Controllers\Settings\ColorGroupController;
use App\Http\Controllers\Settings\PasswordController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // Only the password of an account can be changed from its own settings.
    Route::redirect('settings', 'settings/password');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::middleware('can:manage-settings')->group(function () {
        Route::get('settings/groups', [ColorGroupController::class, 'edit'])->name('groups.edit');
        Route::put('settings/groups', [ColorGroupController::class, 'update'])->name('groups.update');
    });
});
