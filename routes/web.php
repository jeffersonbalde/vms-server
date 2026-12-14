<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\CampaignProgramController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DuplicateController;
use App\Http\Controllers\HouseholdController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VoterController;
use App\Http\Controllers\VoterLinkController;
use App\Http\Controllers\VoterRegistrationController;
use App\Http\Controllers\VoterVisitController;
use Illuminate\Support\Facades\Route;

// There is no public front page. Guests are sent on to the login page.
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard');

    Route::middleware('can:manage-users')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
    });

    Route::get('activities', [ActivityController::class, 'index'])->name('activities.index');
    Route::get('activities/create', [ActivityController::class, 'create'])->name('activities.create');
    Route::post('activities', [ActivityController::class, 'store'])->name('activities.store');
    Route::get('activities/{activity:uuid}/edit', [ActivityController::class, 'edit'])->can('access-activity', 'activity')->name('activities.edit');
    Route::put('activities/{activity:uuid}', [ActivityController::class, 'update'])->can('access-activity', 'activity')->name('activities.update');

    Route::get('campaign', [CampaignProgramController::class, 'index'])->name('campaign.index');
    Route::get('campaign/create', [CampaignProgramController::class, 'create'])->name('campaign.create');
    Route::post('campaign', [CampaignProgramController::class, 'store'])->name('campaign.store');
    // One program and the people who joined it.
    Route::middleware('can:access-campaign-program,program')->group(function () {
        Route::get('campaign/{program:uuid}', [CampaignProgramController::class, 'show'])->name('campaign.show');
        Route::get('campaign/{program:uuid}/edit', [CampaignProgramController::class, 'edit'])->name('campaign.edit');
        Route::put('campaign/{program:uuid}', [CampaignProgramController::class, 'update'])->name('campaign.update');
        Route::delete('campaign/{program:uuid}', [CampaignProgramController::class, 'destroy'])->name('campaign.destroy');
        Route::post('campaign/{program:uuid}/people/{person:uuid}', [CampaignProgramController::class, 'join'])
            ->withoutScopedBindings()
            ->name('campaign.join');
        Route::delete('campaign/{program:uuid}/people/{person:uuid}', [CampaignProgramController::class, 'leave'])
            ->withoutScopedBindings()
            ->name('campaign.leave');
    });

    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::post('reports/copy', [ReportController::class, 'copy'])->middleware('throttle:10,1')->name('reports.copy');

    Route::get('map', [MapController::class, 'show'])->name('map');

    Route::get('duplicates', [DuplicateController::class, 'index'])->name('duplicates.index');
    Route::post('duplicates/dismiss', [DuplicateController::class, 'dismiss'])->name('duplicates.dismiss');
    Route::delete('duplicates/{person:uuid}', [DuplicateController::class, 'destroy'])->can('access-person', 'person')->name('duplicates.destroy');

    Route::get('households', [HouseholdController::class, 'index'])->name('households.index');
    Route::post('households/copy', [HouseholdController::class, 'copy'])->middleware('throttle:10,1')->name('households.copy');
    Route::get('households/{person:uuid}', [HouseholdController::class, 'show'])->can('access-person', 'person')->name('households.show');

    Route::get('programs', [ProgramController::class, 'index'])->name('programs.index');
    Route::post('programs/copy', [ProgramController::class, 'copy'])->middleware('throttle:10,1')->name('programs.copy');
    Route::middleware('can:manage-settings')->group(function () {
        Route::post('programs', [ProgramController::class, 'store'])->name('programs.store');
        Route::put('programs/{program}', [ProgramController::class, 'update'])->whereNumber('program')->name('programs.update');
        Route::delete('programs/{program}', [ProgramController::class, 'destroy'])->whereNumber('program')->name('programs.destroy');
    });
    Route::get('programs/{person:uuid}', [ProgramController::class, 'show'])->can('access-person', 'person')->name('programs.show');

    Route::get('voters', [VoterController::class, 'index'])->name('voters.index');
    Route::post('voters/copy', [VoterController::class, 'copy'])->middleware('throttle:10,1')->name('voters.copy');
    Route::post('voters', [VoterRegistrationController::class, 'store'])->name('voters.store');
    Route::get('voters/create', [VoterRegistrationController::class, 'create'])->name('voters.create');
    Route::get('voters/duplicates', [VoterRegistrationController::class, 'duplicates'])->name('voters.duplicates');
    Route::get('voters/residents', [VoterRegistrationController::class, 'residents'])->name('voters.residents');
    // One person's record and everything done from it.
    Route::middleware('can:access-person,person')->group(function () {
        Route::get('voters/{person:uuid}', [VoterController::class, 'show'])->name('voters.show');
        Route::get('voters/{person:uuid}/household', [VoterRegistrationController::class, 'household'])->name('voters.household');
        Route::put('voters/{person:uuid}', [VoterController::class, 'update'])->name('voters.update');
        Route::post('voters/{person:uuid}/visit', [VoterController::class, 'updateVisit'])->name('voters.visit');
        Route::post('voters/{person:uuid}/visits', [VoterVisitController::class, 'store'])->name('voters.visits.store');
        Route::post('voters/{person:uuid}/concerns/{concern}/resolve', [VoterVisitController::class, 'resolve'])->name('voters.concerns.resolve');
        Route::get('voters/{person:uuid}/relatives', [VoterLinkController::class, 'index'])->name('voters.relatives');
        Route::post('voters/{person:uuid}/links', [VoterLinkController::class, 'store'])->name('voters.links.store');
        Route::delete('voters/{person:uuid}/links/{relative:uuid}', [VoterLinkController::class, 'destroy'])
            ->withoutScopedBindings()
            ->name('voters.links.destroy');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
