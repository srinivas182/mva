<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Topic;
use App\Models\Unit;
use App\Services\Studio\Production;
use App\Services\Studio\Studio;
use App\Services\Studio\StudyMaterial;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 28A: Content Studio pages. HQ sees every subject; a subject expert sees only their subjects. */
class StudioController extends Controller
{
    public function __construct(private readonly Studio $studio) {}

    public function index(Request $request): Response
    {
        $exam = $this->exam($request);

        return Inertia::render('studio/index', [
            'subjects' => $this->studio->overview($request->user(), $exam),
            'exams' => $this->exams(),
            'exam' => $exam,
        ]);
    }

    public function subject(Request $request, string $subject): Response
    {
        $name = $this->studio->nameFromSlug($request->user(), $subject);
        abort_if($name === null, 404);
        $exam = $this->exam($request);

        return Inertia::render('studio/subject', [
            'subject' => ['name' => $name, 'slug' => Studio::slug($name)],
            'groups' => $this->studio->subject($name, $exam),
            'exams' => $this->exams(),
            'exam' => $exam,
        ]);
    }

    public function chapter(Request $request, Unit $unit): Response
    {
        $unit->loadMissing('subject.exam');
        abort_unless($request->user()->canReviewSubject($unit->subject->name), 403);

        $data = $this->studio->chapter($unit);
        $canManage = $request->user()->can('manage-content');
        if ($canManage) {
            // Sprint 28C: estimate, runs and publish for HQ.
            $topics = Topic::query()->with('unit.subject.exam')->whereIn('id', array_column($data['topics'], 'id'))->get()
                ->sortBy(fn (Topic $t) => array_search($t->id, array_column($data['topics'], 'id'), true))->values();
            $production = app(Production::class);
            $publishable = $production->publishable($topics);
            $data['production'] = [
                'estimate' => $production->estimate($topics), 'runs' => $production->runs($unit),
                'publishable' => ['items' => count($publishable['items']), 'questions' => count($publishable['questions']), 'blocked' => $publishable['blocked']],
                'published_at' => $unit->published_at?->toDateTimeString(),
            ];
        }

        return Inertia::render('studio/chapter', $data + ['assets' => Studio::ASSETS, 'canManage' => $canManage]);
    }

    public function topic(Request $request, Topic $topic): Response
    {
        $topic->loadMissing('unit.subject.exam');
        abort_unless($request->user()->canReviewSubject($topic->unit->subject->name), 403);

        return Inertia::render('studio/topic', $this->studio->topic($topic) + [
            'assets' => Studio::ASSETS,
            'canManage' => $request->user()->can('manage-content'),
        ]);
    }

    /** Sprint 28C: start the chapter's missing text content within a budget. */
    public function run(Request $request, Unit $unit, Production $production): RedirectResponse
    {
        abort_unless($request->user()->can('manage-content'), 403);
        $data = $request->validate(['topic_ids' => ['required', 'array', 'min:1', 'max:60'], 'topic_ids.*' => ['integer', 'exists:topics,id'], 'budget' => ['required', 'numeric', 'min:1', 'max:1000000']]);
        $topics = Topic::query()->with('unit.subject.exam')->whereIn('id', $data['topic_ids'])->get();
        $run = $production->start($request->user(), $unit, $topics, (float) $data['budget']);

        return back()->with('success', 'Run started for '.count($run->topic_ids).' topic(s). It stops by itself if it reaches ₹'.number_format($run->budget, 0).'.');
    }

    /** Sprint 28C: approve everything in the chapter that passed its automatic checks. */
    public function publish(Request $request, Unit $unit, Production $production): RedirectResponse
    {
        abort_unless($request->user()->can('manage-content'), 403);
        $data = $this->studio->chapter($unit);
        $topics = Topic::query()->with('unit.subject.exam')->whereIn('id', array_column($data['topics'], 'id'))->get();
        $done = $production->publish($request->user(), $unit, $topics);

        return back()->with('success', 'Chapter published: '.count($done['items']).' topic items and '.count($done['questions']).' questions approved.'.($done['blocked'] ? " {$done['blocked']} still need a person to fix them." : ''));
    }

    /** Sprint 28D: build (or rebuild) the topic's mind map from its pack. */
    public function makeMindMap(Request $request, Topic $topic, StudyMaterial $study): RedirectResponse
    {
        $this->allowTopic($request, $topic);
        $study->makeMindMap($request->user(), $topic);

        return redirect("/studio/topics/{$topic->id}?asset=mind_map")->with('success', 'Mind map made from the topic pack. Check it, then approve.');
    }

    /** Sprint 28D: draft the Kannada copy of the topic's study material, or confirm it after checking. */
    public function kannada(Request $request, Topic $topic, StudyMaterial $study): RedirectResponse
    {
        $this->allowTopic($request, $topic);
        if ($request->boolean('checked')) {
            $n = $study->checkKannada($request->user(), $topic);

            return back()->with('success', "Kannada copy marked as checked for {$n} item(s).");
        }
        $n = $study->makeKannada($request->user(), $topic);

        return back()->with('success', "Kannada copy drafted for {$n} item(s). An expert checks it before it loses the \"not checked\" note.");
    }

    /** Sprint 28D: HQ and experts preview the print views students get. */
    public function printTopic(Request $request, Topic $topic, StudyMaterial $study): View
    {
        $this->allowTopic($request, $topic);
        $lang = $request->query('lang') === 'kn' ? 'kn' : 'en';
        $data = $study->topicNotes($topic, $lang);
        abort_if($data === null, 404, 'This topic has no notes yet.');

        return view('study.print', ['mode' => 'topic', 'topic' => $data, 'lang' => $lang, 'watermark' => 'Staff preview',
            'crumb' => $topic->unit->subject->name.', '.$topic->unit->title, 'urls' => ['en' => "/studio/topics/{$topic->id}/print", 'kn' => "/studio/topics/{$topic->id}/print?lang=kn"]]);
    }

    public function printChapter(Request $request, Unit $unit, string $kind, StudyMaterial $study): View
    {
        $unit->loadMissing('subject');
        abort_unless($request->user()->canReviewSubject($unit->subject->name), 403);
        $lang = $request->query('lang') === 'kn' ? 'kn' : 'en';
        $base = "/studio/chapters/{$unit->id}/{$kind}";

        return view('study.print', ['mode' => $kind === 'cheat-sheet' ? 'cheat' : 'booklet', 'lang' => $lang, 'watermark' => 'Staff preview',
            'cheat' => $kind === 'cheat-sheet' ? $study->cheatSheet($unit, $lang) : null, 'booklet' => $kind === 'booklet' ? $study->booklet($unit, $lang) : null,
            'crumb' => $unit->subject->name.', '.$unit->title, 'urls' => ['en' => $base, 'kn' => "{$base}?lang=kn"]]);
    }

    private function allowTopic(Request $request, Topic $topic): void
    {
        $topic->loadMissing('unit.subject.exam');
        abort_unless($request->user()->canReviewSubject($topic->unit->subject->name), 403);
    }

    /** HQ sets the class when the NCERT tags cannot tell it (or tell it wrongly). */
    public function setClass(Request $request, Unit $unit): RedirectResponse
    {
        abort_unless($request->user()->can('manage-content'), 403);
        $data = $request->validate(['class_level' => ['nullable', 'integer', 'in:11,12']]);
        $unit->update(['class_level' => $data['class_level'] ?? null]);

        return back()->with('status', 'Class saved.');
    }

    private function exam(Request $request): ?string
    {
        $code = $request->query('exam');

        return is_string($code) && Exam::query()->where('code', $code)->exists() ? $code : null;
    }

    private function exams(): array
    {
        return Exam::query()->orderBy('id')->get(['code', 'name'])->map(fn (Exam $e) => ['code' => $e->code, 'name' => $e->name])->all();
    }
}
