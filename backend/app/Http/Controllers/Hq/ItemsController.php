<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\ContentCheck;
use App\Models\ItemStat;
use App\Models\LessonQuality;
use App\Models\Question;
use App\Models\Student;
use App\Services\Content\ItemAnalytics;
use App\Services\Identity\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 17A: HQ → Question quality (item analytics, lesson quality, expert learners). */
class ItemsController extends Controller
{
    public function index(ItemAnalytics $analytics): Response
    {
        $stat = fn (ItemStat $s) => [
            'id' => $s->question_id, 'stem' => mb_substr((string) $s->question?->stem, 0, 140), 'level' => $s->question?->level,
            'level_before' => $s->question?->level_before, 'suggested' => $s->suggested_level, 'answers' => $s->answers,
            'p_right' => $s->p_right, 'discrimination' => $s->discrimination, 'seconds' => $s->median_seconds,
            'options' => $s->options, 'flags' => $s->flags ?? [], 'held' => (bool) $s->question?->flagged,
        ];
        $stats = ItemStat::query()->with('question:id,stem,level,level_before,flagged')->get();
        $checks = ContentCheck::query()->selectRaw('checkable_type, count(*) as n')->groupBy('checkable_type')->pluck('n', 'checkable_type');

        return Inertia::render('hq/items/index', [
            'rules' => $analytics->rules(),
            'summary' => [
                'measured' => $stats->count(),
                'held' => $stats->filter(fn ($s) => array_intersect($s->flags ?? [], ['confusing', 'key_doubt']))->count(),
                'review' => $stats->filter(fn ($s) => in_array('relevel_review', $s->flags ?? [], true))->count(),
                'relevelled' => Question::query()->whereNotNull('level_before')->count(),
                'checked' => (int) $checks->sum(),
            ],
            'attention' => $stats->filter(fn ($s) => $s->flags)->sortBy('discrimination')->take(100)->map($stat)->values(),
            'relevelled' => $stats->filter(fn ($s) => $s->question?->level_before !== null)->take(100)->map($stat)->values(),
            'lessons' => LessonQuality::query()->with('item:id,topic_id,topic_group_id', 'item.group:id,title,subject')->orderByRaw('score is null, score asc')->take(100)->get()
                ->map(fn (LessonQuality $l) => [
                    'id' => $l->content_item_id, 'title' => $l->item?->group?->title, 'subject' => $l->item?->group?->subject, 'learners' => $l->learners,
                    'completion' => $l->completion, 'checkpoint_right' => $l->checkpoint_right, 'reports' => $l->reports, 'score' => $l->score, 'notes' => $l->notes ?? [],
                ]),
            'experts' => Student::query()->where('expert_reviewer', true)->get(['id', 'name', 'phone'])
                ->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->name, 'phone' => Phone::mask($s->phone), 'checked' => ContentCheck::query()->where('student_id', $s->id)->count()]),
        ]);
    }

    public function rules(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'min_answers' => ['required', 'integer', 'between:10,500'],
            'auto_relevel' => ['required', 'boolean'],
            'window_days' => ['required', 'integer', 'between:30,730'],
        ]);
        $d['auto_relevel'] = (int) $d['auto_relevel'];
        AppSetting::put('items.rules', $d);
        AuditLog::record('items.rules', null, $d);

        return back()->with('success', 'Saved. Tonight\'s analysis uses these rules.');
    }

    public function run(ItemAnalytics $analytics): RedirectResponse
    {
        $r = $analytics->run();
        $l = $analytics->lessons();

        return back()->with('success', "Analysed {$r['questions']} questions ({$r['relevelled']} re-levelled, {$r['held']} held) and {$l} lessons.");
    }

    /** Undo a re-levelling. */
    public function restore(Question $question): RedirectResponse
    {
        abort_if($question->level_before === null, 404);
        $question->forceFill(['level' => $question->level_before, 'level_before' => null])->saveQuietly();
        AuditLog::record('item.level_restored', $question, []);

        return back()->with('success', 'Level put back.');
    }

    /** Expert learners: experts who check content by using the student app (Sprint 17A). */
    public function addExpert(Request $request): RedirectResponse
    {
        $d = $request->validate(['phone' => ['required', 'string', 'max:20'], 'name' => ['nullable', 'string', 'max:80']]);
        $phone = Phone::normalise($d['phone']);
        abort_unless($phone, 422, 'Enter a valid mobile number.');
        $student = Student::query()->firstOrCreate(['phone' => $phone], ['name' => $d['name'] ?? null]);
        $student->forceFill(['expert_reviewer' => true])->save();
        AuditLog::record('expert_learner.added', $student, []);

        return back()->with('success', 'Added. They sign in to the student app with this number and see every chapter.');
    }

    public function removeExpert(Student $student): RedirectResponse
    {
        $student->forceFill(['expert_reviewer' => false])->save();
        AuditLog::record('expert_learner.removed', $student, []);

        return back()->with('success', 'Removed from expert learners.');
    }
}
