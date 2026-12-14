<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Services\College\Batches;
use App\Services\College\Groups;
use App\Services\College\Mentors;
use App\Services\College\Screen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 10F: the four agreed college and group rules, as HQ settings. Wellbeing is never an option to share. */
class CollegeSettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('hq/college-settings', [
            'items' => Batches::SEES,
            'hidden' => array_values((array) AppSetting::get('college.hidden_items', [])),
            'never' => Batches::NEVER,
            'pressure' => implode("\n", Screen::pressureWords()),
            'caseload' => Mentors::caseload(),
            'mva_mentors' => Mentors::mvaOn(),
            'groups' => ['open_on' => (bool) Groups::setting('open_on'), 'open_max' => (int) Groups::setting('open_max'), 'friends_max' => (int) Groups::setting('friends_max'),
                'report_threshold' => (int) Groups::setting('report_threshold'), 'chat_on' => (bool) Groups::setting('chat_on')],
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'hidden' => ['array'], 'hidden.*' => ['string', 'in:'.implode(',', array_keys(Batches::SEES))],
            'pressure' => ['required', 'string', 'max:4000'],
            'caseload' => ['required', 'integer', 'between:5,100'],
            'mva_mentors' => ['required', 'boolean'],
            'groups.open_on' => ['required', 'boolean'], 'groups.open_max' => ['required', 'integer', 'between:10,100'],
            'groups.friends_max' => ['required', 'integer', 'between:2,20'], 'groups.report_threshold' => ['required', 'integer', 'between:2,10'],
            'groups.chat_on' => ['required', 'boolean'],
        ]);
        AppSetting::put('college.hidden_items', array_values(array_unique($d['hidden'] ?? [])));
        $words = collect(preg_split('/[\r\n,]+/', $d['pressure']))->map(fn ($w) => mb_strtolower(trim($w)))->filter(fn ($w) => mb_strlen($w) >= 2)->unique()->take(200)->values()->all();
        AppSetting::put('college.pressure_words', $words ?: Screen::DEFAULT_PRESSURE);
        AppSetting::put('college.mentor_caseload', $d['caseload']);
        AppSetting::put('mentors.mva_on', $d['mva_mentors']);
        foreach ($d['groups'] as $k => $v) {
            AppSetting::put("groups.{$k}", $v);
        }
        Cache::forever('college.settings.v', now()->getTimestampMs()); // lecturer dashboards are cached for five minutes
        AuditLog::record('hq.college_settings', null, ['hidden' => $d['hidden'] ?? [], 'chat_on' => $d['groups']['chat_on']], 'user', $request->user()->id);

        return back()->with('success', 'Settings saved.');
    }
}
