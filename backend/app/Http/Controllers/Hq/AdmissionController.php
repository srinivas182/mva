<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AdmissionEvent;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Services\Admission\Certificates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 22: HQ → Admission. 22A: certificate readiness across students and catalogue overrides. */
class AdmissionController extends Controller
{
    public function index(Certificates $certificates): Response
    {
        return Inertia::render('hq/admission/index', [
            'certificates' => $certificates->readiness(),
            'overrides' => (object) AppSetting::get('admission.certificates', []),
            'guides' => collect(config('admission.guides'))->map(fn ($g, $key) => [
                'key' => $key, 'name' => __("admission.guides.{$key}.name"),
                'steps' => collect($g['steps'])->map(fn ($s) => ['key' => $s, 'title' => __("admission.guides.{$key}.steps.{$s}.title")])->values(),
            ])->values(),
            'events' => AdmissionEvent::query()->orderByDesc('year')->orderBy('guide')->orderBy('starts_on')->limit(300)->get()
                ->map(fn (AdmissionEvent $e) => $e->only(['id', 'guide', 'step', 'year', 'note', 'source_url', 'verified']) + ['starts_on' => $e->starts_on->toDateString(), 'ends_on' => $e->ends_on?->toDateString()]),
        ]);
    }

    public function certificate(Request $request, string $item): RedirectResponse
    {
        abort_unless(array_key_exists($item, config('certificates.items')), 404);
        $d = $request->validate([
            'days' => ['nullable', 'integer', 'between:0,180'],
            'link' => ['nullable', 'url:https', 'max:255', 'regex:/\.(gov|nic)\.in(\/|$)/'],
            'off' => ['nullable', 'boolean'],
        ], ['link.regex' => 'Use an official government link (.gov.in or .nic.in).']);
        $all = (array) AppSetting::get('admission.certificates', []);
        $all[$item] = array_filter($d, fn ($v) => $v !== null && $v !== '');
        AppSetting::put('admission.certificates', $all);
        AuditLog::record('admission.certificate', null, ['item' => $item] + $d, 'user', $request->user()->id);

        return back()->with('success', 'Saved.');
    }

    /** 22B: a counselling date for a guide's step, with the official notice link. */
    public function saveEvent(Request $request, ?AdmissionEvent $event = null): RedirectResponse
    {
        $guides = config('admission.guides');
        $d = $request->validate([
            'guide' => ['required', Rule::in(array_keys($guides))],
            'step' => ['required', 'string', 'max:32'],
            'year' => ['required', 'integer', 'between:2025,2040'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'note' => ['nullable', 'string', 'max:255'],
            'source_url' => ['nullable', 'url:https', 'max:255', function ($attr, $value, $fail) {
                $host = (string) parse_url((string) $value, PHP_URL_HOST);
                if (! collect(config('admission.official_hosts'))->contains(fn ($h) => str_ends_with($host, $h))) {
                    $fail('Use the official notice (.gov.in, .nic.in or .ac.in).');
                }
            }],
            'verified' => ['boolean'],
        ]);
        abort_unless(in_array($d['step'], $guides[$d['guide']]['steps'], true), 422);
        $event = $event ? tap($event)->update($d) : AdmissionEvent::query()->create($d);
        AuditLog::record('admission.event', $event, $d, 'user', $request->user()->id);

        return back()->with('success', 'Saved the date.');
    }

    public function deleteEvent(Request $request, AdmissionEvent $event): RedirectResponse
    {
        AuditLog::record('admission.event_deleted', $event, $event->only(['guide', 'step', 'year']), 'user', $request->user()->id);
        $event->delete();

        return back()->with('success', 'Removed.');
    }
}
