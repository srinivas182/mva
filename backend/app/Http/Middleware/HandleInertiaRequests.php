<?php

namespace App\Http\Middleware;

use App\Services\Security\BotCheck;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'turnstileSiteKey' => fn () => app(BotCheck::class)->publicConfig()['turnstile_site_key'], // Sprint 26A
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'flash' => ['success' => fn () => $request->session()->get('success'), 'error' => fn () => $request->session()->get('error')],
            'can' => [
                'manage' => fn () => (bool) $request->user()?->can('manage-content'),
                'review' => fn () => (bool) $request->user()?->can('review-content'),
                'partner' => fn () => (bool) $request->user()?->can('partner'),
                'partnerMoney' => fn () => (bool) $request->user()?->can('partner-money'),
                'faculty' => fn () => (bool) $request->user()?->can('faculty'),
                'mentor' => fn () => (bool) $request->user()?->can('mentor'),
                'counsellor' => fn () => (bool) $request->user()?->can('counsellor'), // Sprint 12C
                'contribute' => fn () => (bool) $request->user()?->can('contribute'), // Sprint 13
                'sponsor' => fn () => (bool) ($request->user()?->can('partner') && $request->user()->partner?->isSponsor()), // Sprint 11
            ],
            'auth' => [
                'user' => $request->user(),
            ],
        ]);
    }
}
