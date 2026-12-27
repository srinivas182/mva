<?php

use App\Http\Middleware\ApiHeaders;
use App\Http\Middleware\AuditStaffChanges;
use App\Http\Middleware\EnsureAccess;
use App\Http\Middleware\EnsurePartner;
use App\Http\Middleware\EnsureStudent;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\NotOnLabComputer;
use App\Http\Middleware\RequireFeature;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\ScanUploads;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleApiWrites;
use App\Services\Ops\Issues;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->api(append: [ApiHeaders::class, ThrottleApiWrites::class, ScanUploads::class]); // Sprint 26C: malware scan
        $middleware->alias(['student' => EnsureStudent::class, 'feature' => RequireFeature::class, 'access' => EnsureAccess::class, 'two-factor' => RequireTwoFactor::class, 'audit' => AuditStaffChanges::class, 'partner' => EnsurePartner::class, 'own-device' => NotOnLabComputer::class]);
        $middleware->web(append: [
            ScanUploads::class, // Sprint 26C: malware scan before any controller
            SecurityHeaders::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Sprint 15A: every reported server error becomes an issue on HQ → System health (and Sentry, if connected).
        $exceptions->report(function (Throwable $e) {
            app(Issues::class)->fromException($e);
        });
    })->create();
