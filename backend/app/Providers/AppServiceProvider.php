<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // HQ sets up exams, syllabi, past papers and runs generation.
        Gate::define('manage-content', fn (User $user) => $user->isHqAdmin());

        // Subject experts (and HQ) review generated content.
        Gate::define('review-content', fn (User $user) => $user->isHqAdmin() || $user->isSubjectExpert());
    }
}
