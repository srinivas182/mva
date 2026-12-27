<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\OtpChallenge;
use App\Models\SecurityEvent;
use App\Services\Security\Protections;
use App\Services\Security\SecurityEvents;
use App\Services\Security\SignInGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 26: HQ → Security. What protects MVA, what needs setting up, recent events and the limits. */
class SecurityController extends Controller
{
    public function index(Request $request, Protections $protections): Response
    {
        $type = (string) $request->query('type', '');
        $events = SecurityEvent::query()->when($type !== '', fn ($q) => $q->where('type', $type))
            ->where('created_at', '>=', now()->subDays(30))->latest('id')->limit(200)->get()
            ->map(fn (SecurityEvent $e) => [
                'id' => $e->id, 'type' => $e->type, 'title' => SecurityEvents::TITLES[$e->type] ?? $e->type, 'severity' => $e->severity,
                'ip' => $e->ip, 'subject' => $e->subject, 'detail' => $e->detail, 'at' => $e->created_at?->toIso8601String(),
            ]);

        return Inertia::render('hq/security/index', [
            'protections' => $protections->all(),
            'settings' => SignInGuard::settings() + ['integrity_enforced' => (bool) AppSetting::get('security.integrity_enforced', false)] + $protections->settings(),
            'counts' => [
                'codes_24h' => (int) OtpChallenge::query()->where('created_at', '>=', now()->subDay())->sum('sends'),
                'alerts_24h' => SecurityEvent::query()->where('severity', 'alert')->where('created_at', '>=', now()->subDay())->count(),
                'blocked_24h' => SecurityEvent::query()->whereIn('type', SecurityEvents::BLOCKS)->where('created_at', '>=', now()->subDay())->count(),
            ],
            'events' => $events,
            'types' => SecurityEvents::TITLES,
            'type' => $type,
        ]);
    }

    public function save(Request $request, Protections $protections): RedirectResponse
    {
        $d = $request->validate([
            'ip_hour' => ['required', 'integer', 'min:5', 'max:10000'],
            'ip_day' => ['required', 'integer', 'min:10', 'max:100000'],
            'national_day' => ['required', 'integer', 'min:100', 'max:10000000'],
            'ios_unattested' => ['required', 'boolean'],
            'integrity_enforced' => ['required', 'boolean'],
        ] + $protections->rules());
        AppSetting::put('security.sign_in', ['ip_hour' => (int) $d['ip_hour'], 'ip_day' => (int) $d['ip_day'], 'national_day' => (int) $d['national_day'], 'ios_unattested' => (bool) $d['ios_unattested']]);
        AppSetting::put('security.integrity_enforced', (bool) $d['integrity_enforced']);
        $protections->save($d);
        AuditLog::record('security.settings_saved', $request->user(), collect($d)->all(), 'user', $request->user()->id);

        return back()->with('success', 'Security settings saved.');
    }
}
