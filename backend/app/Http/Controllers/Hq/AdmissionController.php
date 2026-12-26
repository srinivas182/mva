<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Services\Admission\Certificates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
}
