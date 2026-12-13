<?php

namespace App\Http\Controllers\Hq;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Question;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ: the examiner's view of an exam — every topic's question patterns, how often each appeared
 * in past papers, which were never asked, and question coverage per pattern at L1–L5.
 */
class PatternCatalogueController extends Controller
{
    public function __invoke(Exam $exam): Response
    {
        $exam->load(['subjects.units.topics.patterns']);
        $topicIds = $exam->subjects->flatMap->units->flatMap->topics->pluck('id');
        $counts = Question::query()->whereIn('topic_id', $topicIds)->where('status', '!=', ReviewStatus::Rejected)
            ->selectRaw('pattern_id, level, status, count(*) as n')->groupBy('pattern_id', 'level', 'status')->get()
            ->groupBy('pattern_id')->map(function ($rows) {
                $levels = [];
                foreach ($rows as $r) {
                    $key = ($r->status instanceof ReviewStatus ? $r->status : ReviewStatus::from($r->status)) === ReviewStatus::Approved ? 'approved' : 'waiting';
                    $levels[$r->level][$key] = ($levels[$r->level][$key] ?? 0) + (int) $r->n;
                }

                return collect($levels);
            });

        return Inertia::render('hq/exams/patterns', [
            'exam' => ['id' => $exam->id, 'name' => $exam->name],
            'subjects' => $exam->subjects->map(fn ($s) => [
                'name' => $s->name,
                'units' => $s->units->filter(fn ($u) => $u->topics->contains(fn ($t) => $t->patterns->isNotEmpty()))->values()->map(fn ($u) => [
                    'id' => $u->id, 'title' => $u->title,
                    'topics' => $u->topics->filter(fn ($t) => $t->patterns->isNotEmpty())->values()->map(fn ($t) => [
                        'id' => $t->id, 'title' => $t->title,
                        'patterns' => $t->patterns->sortByDesc('past_frequency')->values()->map(fn ($p) => [
                            'id' => $p->id, 'name' => $p->name, 'seen' => $p->seen_in_past_papers, 'frequency' => $p->past_frequency,
                            'levels' => $counts->get($p->id, collect())->all(),
                        ]),
                    ]),
                ]),
            ]),
        ]);
    }
}
