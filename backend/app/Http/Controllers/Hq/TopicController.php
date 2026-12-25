<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\Topic;
use App\Services\Content\ContentGenerator;
use App\Services\Content\TopicLinker;
use App\Services\Learning\ChapterPack;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HQ: one topic — patterns and coverage, topic pack, questions, past questions, links, generation runs. */
class TopicController extends Controller
{
    public function show(Topic $topic, TopicLinker $linker): Response
    {
        $topic->load(['unit.subject.exam', 'patterns', 'group.topics.unit.subject.exam', 'group.contentItems', 'pastQuestions.paper', 'generationRuns']);
        $coverage = ContentGenerator::coverage($topic);
        $exam = $topic->unit->subject->exam;

        $candidates = Topic::query()->with('unit.subject.exam')
            ->whereHas('unit.subject', fn ($q) => $q->where('exam_id', '!=', $exam->id)->whereRaw('lower(name) = ?', [mb_strtolower($topic->unit->subject->name)]))
            ->get();
        $suggestions = $candidates->map(function (Topic $c) use ($linker, $topic) {
            [, $score] = $linker->bestMatch($topic, collect([$c]));

            return ['id' => $c->id, 'exam' => $c->unit->subject->exam->name, 'unit' => $c->unit->title, 'title' => $c->title, 'score' => $score];
        })->sortByDesc('score')->take(8)->values();

        return Inertia::render('hq/topics/show', [
            'topic' => [
                'id' => $topic->id, 'title' => $topic->title, 'exam' => ['id' => $exam->id, 'name' => $exam->name],
                'subject' => $topic->unit->subject->name, 'unit' => ['id' => $topic->unit->id, 'title' => $topic->unit->title],
                'unit_text' => $topic->unit->syllabus_text,
            ],
            'linked' => $topic->group?->topics->where('id', '!=', $topic->id)->map(fn ($t) => [
                'id' => $t->id, 'exam' => $t->unit->subject->exam->name, 'unit' => $t->unit->title, 'title' => $t->title,
            ])->values() ?? [],
            'suggestions' => $suggestions,
            'patterns' => $topic->patterns->map(fn ($p) => [
                'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'description' => $p->description,
                'example_stem' => $p->example_stem, 'seen' => $p->seen_in_past_papers, 'frequency' => $p->past_frequency,
                'coverage' => $coverage[$p->id] ?? (object) [],
            ]),
            'pack' => $topic->group?->contentItems->sortBy('id')->map(fn ($i) => [
                'id' => $i->id, 'type' => $i->type->value, 'label' => $i->type->label(), 'status' => $i->status->value,
                'version' => $i->version, 'checks' => $i->checks,
            ])->values() ?? [],
            'questions' => $topic->questions()->with('pattern:id,name')->latest('id')->limit(200)->get()->map(fn ($q) => [
                'id' => $q->id, 'level' => $q->level, 'pattern' => $q->pattern?->name, 'stem' => $q->stem,
                'status' => $q->status->value, 'flagged' => $q->flagged,
            ]),
            'pastQuestions' => $topic->pastQuestions->map(fn ($q) => [
                'id' => $q->id, 'year' => $q->paper?->year, 'session' => $q->paper?->session, 'number' => $q->number,
                'stem' => $q->stem, 'pattern' => $q->pattern_name, 'difficulty' => $q->difficulty,
            ]),
            'runs' => $topic->generationRuns->take(5)->map(fn ($r) => [
                'id' => $r->id, 'status' => $r->status, 'provider' => $r->provider, 'jobs_total' => $r->jobs_total,
                'jobs_done' => $r->jobs_done, 'questions_created' => $r->questions_created, 'items_created' => $r->items_created,
                'error' => $r->error, 'created_at' => $r->created_at?->toDateTimeString(),
            ]),
        ]);
    }

    public function link(Request $request, Topic $topic, TopicLinker $linker): RedirectResponse
    {
        $target = Topic::with('unit.subject')->findOrFail($request->validate(['target_id' => ['required', 'integer']])['target_id']);
        abort_if($target->unit->subject->exam_id === $topic->unit->subject->exam_id, 422, 'Link topics from different exams.');
        $linker->link($topic, $target);

        return back()->with('success', 'Topics linked. They now share one set of lessons.');
    }

    public function unlink(Topic $topic, TopicLinker $linker): RedirectResponse
    {
        $topic->load('unit.subject');
        $linker->unlink($topic);

        return back()->with('success', 'Topic unlinked. It will get its own lessons.');
    }

    /** Sprint 19B: drafts the chapter's concept map (links between its topics); only valid links are kept. */
    public function conceptMap(Topic $topic, ChapterPack $chapters): RedirectResponse
    {
        $map = $chapters->makeMap($topic->unit);

        return back()->with('success', 'Concept map made for '.$topic->unit->title.' with '.count($map->links).' links. Students see it in the chapter pack.');
    }
}
