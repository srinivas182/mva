<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Jobs\ExtractPastPaper;
use App\Jobs\SolvePastQuestion;
use App\Jobs\TagPastQuestion;
use App\Models\Exam;
use App\Models\PastPaper;
use App\Models\PastQuestion;
use App\Models\Topic;
use App\Services\Content\PastSolutions;
use App\Services\Content\PatternStats;
use App\Support\Levels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ: official past papers and answer keys; extracted questions and their tags. */
class PastPaperController extends Controller
{
    public function index(Exam $exam): Response
    {
        return Inertia::render('hq/papers/index', [
            'exam' => ['id' => $exam->id, 'name' => $exam->name, 'has_curriculum' => $exam->hasCurriculum()],
            'papers' => $exam->pastPapers()->orderByDesc('year')->orderBy('session')->get()->map(fn (PastPaper $p) => [
                'id' => $p->id, 'year' => $p->year, 'session' => $p->session, 'source' => $p->source, 'status' => $p->status,
                'has_key' => (bool) $p->key_path, 'questions' => $p->question_count, 'needs_review' => $p->needs_review_count,
                'tagged' => $p->tagged_count, 'error' => $p->error,
            ]),
        ]);
    }

    public function store(Request $request, Exam $exam): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'session' => ['required', 'string', 'max:60', Rule::unique('past_papers')->where(fn ($q) => $q->where('exam_id', $exam->id)->where('year', $request->integer('year')))],
            'source' => ['nullable', 'string', 'max:120'],
            'paper' => ['required', 'file', 'mimetypes:application/pdf', 'max:30720'],
            'answer_key' => ['nullable', 'file', 'mimetypes:application/pdf', 'max:30720'],
        ]);
        $dir = "past-papers/{$exam->code}/{$data['year']}";
        $paper = $exam->pastPapers()->create([
            'year' => $data['year'], 'session' => $data['session'], 'source' => $data['source'] ?? null,
            'paper_path' => $request->file('paper')->store($dir, 'local'),
            'key_path' => $request->file('answer_key')?->store($dir, 'local'),
            'status' => 'uploaded', 'uploaded_by' => $request->user()->id,
        ]);
        ExtractPastPaper::dispatch($paper);

        return back()->with('success', "{$data['year']} {$data['session']} uploaded. Reading questions now.");
    }

    public function show(PastPaper $pastPaper): Response
    {
        $pastPaper->load(['exam', 'questions.topic.unit']);
        $topics = Topic::query()->with('unit.subject')
            ->whereHas('unit.subject', fn ($q) => $q->where('exam_id', $pastPaper->exam_id))->get()
            ->map(fn ($t) => ['id' => $t->id, 'label' => "{$t->unit->subject->name} › {$t->unit->title} › ".mb_strimwidth($t->title, 0, 80, '…')]);

        return Inertia::render('hq/papers/show', [
            'paper' => ['id' => $pastPaper->id, 'exam' => $pastPaper->exam->name, 'exam_id' => $pastPaper->exam_id,
                'year' => $pastPaper->year, 'session' => $pastPaper->session, 'status' => $pastPaper->status, 'error' => $pastPaper->error],
            'questions' => $pastPaper->questions->map(fn (PastQuestion $q) => [
                'id' => $q->id, 'number' => $q->number, 'stem' => $q->stem, 'options' => $q->options, 'answer' => $q->answer,
                'topic_id' => $q->topic_id, 'topic' => $q->topic ? "{$q->topic->unit->title} › {$q->topic->title}" : null,
                'pattern' => $q->pattern_name, 'difficulty' => $q->difficulty, 'needs_review' => $q->needs_review,
                'review_reason' => $q->review_reason, 'tagged_by' => $q->tagged_by,
                'solution_steps' => $q->solution_steps, 'solution_trap' => $q->solution_trap, 'solution_status' => $q->solution_status,
            ]),
            'topics' => $topics,
        ]);
    }

    /** HQ corrects a question's text, answer or tags. */
    public function updateQuestion(Request $request, PastQuestion $pastQuestion): RedirectResponse
    {
        $exam = $pastQuestion->paper->exam_id;
        $data = $request->validate([
            'stem' => ['required', 'string', 'max:5000'],
            'options' => ['nullable', 'array', 'max:6'],
            'options.*' => ['nullable', 'string', 'max:1000'],
            'answer' => ['nullable', 'string', 'max:40'],
            'topic_id' => ['nullable', 'integer', Rule::exists('topics', 'id')],
            'pattern_name' => ['nullable', 'string', 'max:255'],
            'difficulty' => ['nullable', 'integer', 'between:1,'.Levels::MAX],
        ]);
        if ($data['topic_id'] ?? null) {
            abort_unless(Topic::find($data['topic_id'])->unit->subject->exam_id === $exam, 422, 'Topic belongs to another exam.');
        }
        $old = $pastQuestion->topic;
        $pastQuestion->update($data + ['options' => array_values(array_filter($data['options'] ?? [])), 'needs_review' => false,
            'review_reason' => null, 'tagged_by' => 'hq']);
        foreach (array_filter([$old, $pastQuestion->fresh()->topic]) as $topic) {
            PatternStats::refreshForTopic($topic);
        }
        $pastQuestion->paper->update([
            'tagged_count' => $pastQuestion->paper->questions()->whereNotNull('topic_id')->count(),
            'needs_review_count' => $pastQuestion->paper->questions()->where('needs_review', true)->count(),
        ]);

        return back()->with('success', "Question {$pastQuestion->number} saved.");
    }

    /** Sprint 20C: MVA writes its own worked solution for every tagged question with a key. */
    public function solve(PastPaper $pastPaper, PastSolutions $solutions): RedirectResponse
    {
        $ids = $solutions->pending($pastPaper);
        foreach ($ids as $id) {
            SolvePastQuestion::dispatch($id);
        }

        return back()->with('success', $ids->isEmpty() ? 'Every question with a key already has a solution.' : "Writing solutions for {$ids->count()} questions. Any that disagree with the key wait for you here.");
    }

    /** Sprint 20C: HQ corrects and approves a solution (one that disagreed with the key, or any other). */
    public function approveSolution(Request $request, PastQuestion $pastQuestion, PastSolutions $solutions): RedirectResponse
    {
        $d = $request->validate(['steps' => ['required', 'array', 'min:2', 'max:8'], 'steps.*' => ['required', 'string', 'max:160'], 'trap' => ['nullable', 'string', 'max:300']]);
        $solutions->approve($pastQuestion, $d['steps'], $d['trap'] ?? null, (int) $request->user()->id);

        return back()->with('success', "Solution for question {$pastQuestion->number} approved.");
    }

    public function retag(PastPaper $pastPaper): RedirectResponse
    {
        $pastPaper->update(['status' => 'tagging']);
        foreach ($pastPaper->questions()->where('needs_review', false)->where(fn ($q) => $q->whereNull('tagged_by')->orWhere('tagged_by', 'ai'))->pluck('id') as $id) {
            TagPastQuestion::dispatch($id);
        }

        return back()->with('success', 'Tagging again with the current topic list.');
    }
}
