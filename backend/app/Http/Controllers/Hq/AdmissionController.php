<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AdmissionEvent;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\ClosingRank;
use App\Models\Exam;
use App\Models\Package;
use App\Models\Scholarship;
use App\Models\ScoreRank;
use App\Models\TalentEntry;
use App\Models\TalentSearch;
use App\Services\Admission\Certificates;
use App\Services\Admission\Predictor;
use App\Services\Admission\TalentSearches;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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
            'closing' => ClosingRank::query()->selectRaw('counselling, year, count(*) as n, max(is_demo) as demo')->groupBy('counselling', 'year')->orderByDesc('year')->get(),
            'scholarships' => Scholarship::query()->orderBy('name')->get(),
            'talent' => TalentSearch::query()->with('exam:id,name')->withCount('entries')->latest('opens_at')->limit(20)->get()->map(fn (TalentSearch $t) => [
                'id' => $t->id, 'title' => $t->title, 'exam' => $t->exam?->name, 'status' => $t->status, 'seats' => $t->seats, 'award_days' => $t->award_days, 'sponsor' => $t->sponsor,
                'opens_at' => $t->opens_at->toDateTimeString(), 'closes_at' => $t->closes_at->toDateTimeString(), 'entries' => $t->entries_count,
                'list' => in_array($t->status, ['closed', 'awarded'], true) ? $t->entries()->with('student:id,name')->orderByDesc('score')->limit(200)->get()
                    ->map(fn (TalentEntry $e) => ['id' => $e->id, 'student' => $e->student?->name, 'score' => $e->score, 'max' => $e->max_score, 'away' => $e->away_count, 'flags' => $e->flags ?? [], 'cleared' => $e->cleared, 'award' => $e->award]) : [],
            ]),
            'exams' => Exam::query()->get(['id', 'name']),
            'packages' => Package::query()->get(['id', 'name']),
            'curves' => ScoreRank::query()->selectRaw('exam, year, count(*) as n, max(is_demo) as demo')->groupBy('exam', 'year')->orderByDesc('year')->get(),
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

    /** 22C: import closing ranks from an official counselling file (CSV), replacing that counselling's year. */
    public function importClosing(Request $request, Predictor $predictor): RedirectResponse
    {
        $d = $request->validate([
            'counselling' => ['required', Rule::in(['kea', 'mcc', 'josaa'])],
            'year' => ['required', 'integer', 'between:2015,2040'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:20480'],
        ]);
        $csv = (string) file_get_contents($d['file']->getRealPath());
        $n = DB::transaction(function () use ($d, $csv, $predictor) {
            ClosingRank::query()->where('counselling', $d['counselling'])->where('year', $d['year'])->delete();

            return $predictor->importClosing($d['counselling'], (int) $d['year'], $csv);
        });
        AuditLog::record('admission.closing_import', null, ['counselling' => $d['counselling'], 'year' => $d['year'], 'rows' => $n], 'user', $request->user()->id);

        return back()->with('success', "Imported {$n} closing ranks.".($predictor->skipped ? " Skipped {$predictor->skipped} lines without an institute or rank." : ''));
    }

    /** Sprint 25D: the import templates (example rows, to be replaced with official figures). */
    public function template(string $name): BinaryFileResponse
    {
        abort_unless(in_array($name, ['closing-ranks', 'marks-to-rank'], true), 404);

        return response()->download(resource_path("import-templates/{$name}.csv"), "mva-{$name}-template.csv", ['Content-Type' => 'text/csv']);
    }

    /** 22C: import a marks-vs-rank curve (CSV: marks,rank), replacing that exam's year. */
    public function importCurve(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'exam' => ['required', Rule::in(array_keys(Predictor::EXAMS))],
            'year' => ['required', 'integer', 'between:2015,2040'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);
        $rows = collect(preg_split('/\r?\n/', (string) file_get_contents($d['file']->getRealPath())))
            ->map(fn ($l) => str_getcsv(trim($l)))->filter(fn ($v) => count($v) >= 2 && is_numeric($v[0]) && is_numeric($v[1]))
            ->map(fn ($v) => ['exam' => $d['exam'], 'year' => $d['year'], 'marks' => (int) $v[0], 'rank' => max(1, (int) $v[1]), 'is_demo' => false, 'created_at' => now(), 'updated_at' => now()])->values();
        abort_if($rows->count() < 2, 422, 'The file needs at least two lines of marks,rank.');
        ScoreRank::query()->where('exam', $d['exam'])->where('year', $d['year'])->delete();
        ScoreRank::query()->insert($rows->all());
        AuditLog::record('admission.curve_import', null, ['exam' => $d['exam'], 'year' => $d['year'], 'rows' => $rows->count()], 'user', $request->user()->id);

        return back()->with('success', "Imported {$rows->count()} marks-to-rank points.");
    }

    /** 22D: add or edit a scholarship (official portal links only). */
    public function saveScholarship(Request $request, ?Scholarship $scholarship = null): RedirectResponse
    {
        $q = config('certificates.questions');
        $d = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'provider' => ['required', 'string', 'max:120'],
            'link' => ['required', 'url:https', 'max:255', function ($attr, $value, $fail) {
                $host = (string) parse_url((string) $value, PHP_URL_HOST);
                if (! collect(config('admission.official_hosts'))->contains(fn ($h) => str_ends_with($host, $h))) {
                    $fail('Use the official portal (.gov.in, .nic.in or .ac.in).');
                }
            }],
            'who' => ['required', 'string', 'max:2000'],
            'amount' => ['nullable', 'string', 'max:255'],
            'documents' => ['nullable', 'string', 'max:2000'],
            'rules.states' => ['nullable', 'array'], 'rules.states.*' => [Rule::in($q['state'])],
            'rules.categories' => ['nullable', 'array'], 'rules.categories.*' => [Rule::in($q['category'])],
            'rules.income' => ['nullable', 'array'], 'rules.income.*' => [Rule::in($q['income'])],
            'rules.tracks' => ['nullable', 'array'], 'rules.tracks.*' => [Rule::in(['neet', 'jee'])],
            'rules.check' => ['nullable', 'string', 'max:500'],
            'deadline' => ['nullable', 'date'],
            'verified' => ['boolean'],
            'active' => ['boolean'],
        ]);
        $d['rules'] = array_filter((array) ($d['rules'] ?? []), fn ($v) => $v !== null && $v !== '' && $v !== []);
        $scholarship = $scholarship ? tap($scholarship)->update($d) : Scholarship::query()->create($d);
        AuditLog::record('admission.scholarship', $scholarship, ['name' => $d['name']], 'user', $request->user()->id);

        return back()->with('success', 'Saved the scholarship.');
    }

    /** 22E: create a talent search (opens on its date; seats awarded by HQ after it closes). */
    public function saveTalent(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'exam_id' => ['required', 'exists:exams,id'],
            'opens_at' => ['required', 'date'],
            'closes_at' => ['required', 'date', 'after:opens_at'],
            'seats' => ['required', 'integer', 'between:0,5000'],
            'award_days' => ['required', 'integer', 'between:30,730'],
            'package_id' => ['nullable', 'exists:packages,id'],
            'sponsor' => ['nullable', 'string', 'max:160'],
        ]);
        $t = TalentSearch::query()->create($d + ['status' => 'draft']);
        AuditLog::record('talent.created', $t, ['title' => $d['title']], 'user', $request->user()->id);

        return back()->with('success', 'Talent search created. It opens on its date.');
    }

    public function talentAction(Request $request, TalentSearch $search, string $action, TalentSearches $talent): RedirectResponse
    {
        $msg = match ($action) {
            'open' => tap('Opened: the paper is ready.', fn () => $talent->open($search)),
            'close' => tap('Closed: scores and flags are ready.', fn () => $talent->close($search)),
            'award' => 'Seats awarded: '.$talent->award($search).'.',
            default => abort(404),
        };
        AuditLog::record("talent.{$action}", $search, [], 'user', $request->user()->id);

        return back()->with('success', $msg);
    }

    public function clearTalentFlag(Request $request, TalentEntry $entry): RedirectResponse
    {
        $entry->update(['cleared' => ! $entry->cleared]);
        AuditLog::record('talent.cleared', $entry, ['cleared' => $entry->cleared], 'user', $request->user()->id);

        return back()->with('success', $entry->cleared ? 'Cleared after review.' : 'Flag restored.');
    }
}
