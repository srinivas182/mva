<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Exam;
use App\Services\Learning\Mastery;
use App\Services\Learning\Tests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Tests and mastery: exam blueprints, test settings, mastery rules and question coverage. */
class TestSettingsController extends Controller
{
    public function index(Tests $tests, Mastery $mastery): Response
    {
        // Sprint 21B: an exam with two papers shows one form per paper ("jee-advanced:1", "jee-advanced:2").
        $blueprints = Exam::query()->orderBy('id')->get()->flatMap(function (Exam $e) use ($tests) {
            $bp = $tests->blueprint($e);
            if (! $bp) {
                return [];
            }

            return isset($bp['papers'])
                ? collect($bp['papers'])->mapWithKeys(fn ($p) => ["{$e->code}:{$p}" => ['name' => "{$bp['name']} · Paper {$p}"] + $tests->blueprint($e, $p)])->all()
                : [$e->code => $bp];
        })->all();

        return Inertia::render('hq/tests/index', [
            'plan' => $tests->plan(),
            'blueprints' => $blueprints,
            'mastery' => $mastery->rules(),
            'coverage' => $tests->coverageReport(),
        ]);
    }

    public function plan(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'chapter.questions' => ['required', 'integer', 'between:5,60'],
            'chapter.minutes' => ['required', 'integer', 'between:5,120'],
            'weekly.questions' => ['required', 'integer', 'between:10,90'],
            'weekly.minutes' => ['required', 'integer', 'between:10,180'],
            'weekly.day' => ['required', 'integer', 'between:0,6'],
            'mini_mock.scale' => ['required', 'numeric', 'between:0.1,0.9'],
            'late_grace_minutes' => ['required', 'integer', 'between:0,1440'],
            'level_mix' => ['required', 'array', 'size:5'],
            'level_mix.*' => ['required', 'integer', 'between:0,100'],
        ]);
        if (array_sum($d['level_mix']) !== 100) {
            return back()->withErrors(['level_mix' => 'The level mix must add up to 100%.']);
        }
        AppSetting::put('tests.plan', [
            'chapter' => array_map('intval', $d['chapter']), 'weekly' => array_map('intval', $d['weekly']),
            'mini_mock' => ['scale' => (float) $d['mini_mock']['scale']], 'late_grace_minutes' => (int) $d['late_grace_minutes'],
            'level_mix' => array_combine([1, 2, 3, 4, 5], array_map('intval', array_values($d['level_mix']))),
        ]);

        return back()->with('success', 'Test settings saved. New tests use them straight away.');
    }

    /**
     * Minutes, marking and the number of questions in each part (the structure stays the exam's).
     * Sprint 21B: a paper of a two-paper exam ("jee-advanced:2"), and each part's own marking
     * (right, wrong, IIT partial marking), because IIT changes the pattern every year.
     */
    public function blueprint(Request $request, Tests $tests, string $code): RedirectResponse
    {
        [$examCode, $paper] = array_pad(explode(':', $code, 2), 2, null);
        $exam = Exam::query()->where('code', $examCode)->firstOrFail();
        $raw = $tests->rawBlueprint($exam) ?? abort(404);
        $paper = $paper !== null ? (int) $paper : null;
        abort_if(isset($raw['papers']) && ! isset($raw['papers'][$paper]), 404);
        $sections = isset($raw['papers']) ? $raw['papers'][$paper]['sections'] : $raw['sections'];
        $d = $request->validate([
            'minutes' => ['required', 'integer', 'between:30,300'],
            'marking.right' => ['required', 'integer', 'between:1,10'],
            'marking.wrong' => ['required', 'integer', 'between:-5,0'],
            'counts' => ['required', 'array'],
            'counts.*' => ['required', 'array'],
            'counts.*.*' => ['required', 'integer', 'between:0,200'],
            'part_marking' => ['nullable', 'array'],
            'part_marking.*.*.right' => ['required_with:part_marking', 'integer', 'between:1,10'],
            'part_marking.*.*.wrong' => ['required_with:part_marking', 'integer', 'between:-5,0'],
            'part_marking.*.*.partial' => ['nullable', 'boolean'],
        ]);
        foreach ($sections as $si => $section) {
            foreach ($section['parts'] as $pi => $part) {
                $sections[$si]['parts'][$pi]['count'] = (int) ($d['counts'][$si][$pi] ?? $part['count']);
                if (isset($d['part_marking'][$si][$pi])) {
                    $m = $d['part_marking'][$si][$pi];
                    $sections[$si]['parts'][$pi]['marking'] = ['right' => (int) $m['right'], 'wrong' => (int) $m['wrong'], 'blank' => 0]
                        + (! empty($m['partial']) && in_array('multiple', $part['types'], true) ? ['partial' => 'jee-advanced'] : []);
                }
            }
        }
        if (isset($raw['papers'])) {
            $raw['papers'][$paper]['sections'] = $sections;
        } else {
            $raw['sections'] = $sections;
        }
        $raw['minutes'] = (int) $d['minutes'];
        $raw['marking'] = ['right' => (int) $d['marking']['right'], 'wrong' => (int) $d['marking']['wrong'], 'blank' => 0];
        $all = (array) AppSetting::get('tests.blueprints', []);
        $all[$examCode] = $raw;
        AppSetting::put('tests.blueprints', $all);
        $name = $raw['name'].($paper ? " · Paper {$paper}" : '');

        return back()->with('success', "{$name} pattern saved. New mocks use it; tests already started keep their paper.");
    }

    public function mastery(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'overall' => ['required', 'numeric', 'between:0.5,1'],
            'tough' => ['required', 'numeric', 'between:0.3,1'],
            'min_days' => ['required', 'integer', 'between:0,30'],
            'min_answers' => ['required', 'integer', 'between:3,50'],
            'refresh_days' => ['required', 'integer', 'between:7,120'],
        ]);
        AppSetting::put('mastery.rules', ['overall' => (float) $d['overall'], 'tough' => (float) $d['tough']] + array_map('intval', collect($d)->except(['overall', 'tough'])->all()));

        return back()->with('success', 'Mastery rules saved.');
    }
}
