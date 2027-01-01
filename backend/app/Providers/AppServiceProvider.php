<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Contributions\Contributing;
use App\Services\Studio\Ripple;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Sprint 8D: a query inside a loop (N+1) fails loudly outside production, so it is fixed before it slows phones down.
        Model::preventLazyLoading(! app()->isProduction());
        // Sprint 28B: a change to a lesson script, scene, notes, formulas or traps marks what is built from it "needs update".
        Ripple::register();
        // Sprint 8C: staff passwords: 10+ characters with letters and numbers, never a leaked one (checked in production).
        Password::defaults(fn () => app()->isProduction()
            ? Password::min(10)->letters()->numbers()->uncompromised()
            : Password::min(8));
        // Each student action has its own limit (a plain throttle:N,1 shares one counter across routes,
        // so answering the starting check used up the allowance for asking the teacher).
        $who = fn (Request $r) => (string) ($r->user()?->getAuthIdentifier() ?? $r->ip());
        foreach (['auth' => 20, 'parent-consent' => 6, 'check-answer' => 60, 'task-done' => 60, 'lesson-progress' => 120, 'ask-teacher' => 10, 'practice-answer' => 90, 'practice-hint' => 60, 'explain-back' => 10, 'practice-pack' => 30, 'report' => 20, 'test-start' => 20, 'test-save' => 60, 'redeem' => 6, 'client-report' => 20] as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $r) => Limit::perMinute($perMinute)->by("{$name}:".$who($r)));
        }

        // HQ sets up exams, syllabi, past papers and runs generation.
        Gate::define('manage-content', fn (User $user) => $user->isHqAdmin());

        // Subject experts (and HQ) review generated content.
        Gate::define('partner', fn (User $user) => $user->isPartner() && $user->partner?->active);
        Gate::define('partner-money', fn (User $user) => $user->isPartnerOwner() && $user->partner?->active);
        Gate::define('faculty', fn (User $user) => $user->isFaculty() && $user->partner?->active);
        Gate::define('counsellor', fn (User $user) => $user->isCounsellor()); // Sprint 12C
        Gate::define('mentor', fn (User $user) => $user->isMentor() && ($user->partner_id === null || $user->partner?->active));
        // Sprint 13: subject experts, HQ and (unless HQ switched them off) partner college lecturers send content.
        Gate::define('contribute', fn (User $user) => $user->isHqAdmin() || $user->isSubjectExpert() || ($user->isFaculty() && $user->partner?->active && Contributing::settings()['lecturers']));
        Gate::define('review-content', fn (User $user) => $user->isHqAdmin() || $user->isSubjectExpert());
    }
}
