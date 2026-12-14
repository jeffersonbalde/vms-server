<?php

use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\ListController;
use App\Http\Controllers\Api\V1\PurokController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\SnapshotController;
use App\Http\Controllers\Api\V1\VisitController;
use App\Http\Controllers\Api\V1\VoterController;
use App\Http\Controllers\Api\V1\VoterRegistrationController;
use App\Http\Middleware\EnsureAppAccount;
use Illuminate\Support\Facades\Route;

// What the mobile app talks to.
Route::prefix('v1')->name('api.')->group(function () {
    Route::post('login', [SessionController::class, 'store'])->middleware('throttle:20,1')->name('login');

    Route::middleware(['auth:sanctum', EnsureAppAccount::class])->group(function () {
        Route::post('logout', [SessionController::class, 'destroy'])->name('logout');

        // Purok presidents: their own purok, and every change to a record.
        Route::middleware('can:edit-in-app')->group(function () {
            Route::get('purok', [PurokController::class, 'show'])->name('purok');
            Route::get('snapshot', SnapshotController::class)->name('snapshot');
            Route::post('voters', [VoterRegistrationController::class, 'store'])->name('voters.store');
            Route::get('voters/choices', [VoterRegistrationController::class, 'create'])->name('voters.create');
            Route::get('voters/duplicates', [VoterRegistrationController::class, 'duplicates'])->name('voters.duplicates');

            Route::middleware('can:access-person,person')->group(function () {
                Route::get('voters/{person:uuid}/edit', [VoterController::class, 'edit'])->name('voters.edit');
                Route::put('voters/{person:uuid}', [VoterController::class, 'update'])->name('voters.update');
                Route::post('voters/{person:uuid}/visit', [VoterController::class, 'updateVisit'])->name('voters.visit');
                Route::post('voters/{person:uuid}/visits', [VisitController::class, 'store'])->name('voters.visits.store');
                Route::post('voters/{person:uuid}/concerns/{concern}/resolve', [VisitController::class, 'resolve'])->name('voters.concerns.resolve');
            });
        });

        // Reading only, for every account that can use the app. This comes
        // after the routes above, so "voters/choices" is not read as a person.
        Route::middleware('throttle:120,1')->group(function () {
            Route::get('dashboard', DashboardController::class)->name('dashboard');
            Route::get('people', [ListController::class, 'people'])->name('people');
            Route::get('households', [ListController::class, 'households'])->name('households');
            Route::get('programs', [ListController::class, 'programs'])->name('programs');
        });

        Route::get('voters/{person:uuid}', [VoterController::class, 'show'])->middleware('can:access-person,person')->name('voters.show');
    });
});
