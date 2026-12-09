<?php

namespace App\Providers;

use App\Models\Activity;
use App\Models\CampaignProgram;
use App\Models\Person;
use App\Models\User;
use App\Services\AffiliationLevels;
use App\Services\GovernmentPrograms;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One copy for the whole request, so the saved groups are read from the database once.
        $this->app->singleton(AffiliationLevels::class);
        $this->app->singleton(GovernmentPrograms::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('manage-settings', fn (User $user): bool => $user->isAdministrator());
        Gate::define('manage-users', fn (User $user): bool => $user->isAdministrator());
        Gate::define('access-person', fn (User $user, Person $person): bool => Person::query()->withinAreaOf($user)->whereKey($person->id)->exists());
        Gate::define('edit-in-app', fn (User $user): bool => $user->canEditInApp());
        Gate::define('access-activity', fn (User $user, Activity $activity): bool => Activity::query()->withinAreaOf($user)->whereKey($activity->id)->exists());
        Gate::define('access-campaign-program', fn (User $user, CampaignProgram $program): bool => CampaignProgram::query()->withinAreaOf($user)->whereKey($program->id)->exists());
    }
}
