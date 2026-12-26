<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Topic;
use App\Models\TopicVisual;
use App\Services\Media\VisualScores;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 21D: HQ → Visual scores: each topic's score out of 10, what is missing, and model needs. */
class VisualsController extends Controller
{
    public function index(Request $request, VisualScores $scores): Response
    {
        $subject = $request->string('subject')->toString() ?: null;
        $rows = $scores->report($subject);

        return Inertia::render('hq/visuals/index', [
            'rows' => $rows->take(300)->all(),
            'subject' => $subject,
            'summary' => [
                'topics' => $rows->count(),
                'at_standard' => $rows->where('score', '>=', 9)->count(),
                'average' => $rows->count() ? round($rows->avg('score'), 1) : 0,
                'needs' => $rows->whereNotNull('need_kind')->where('need_kind', '!=', 'none')->count(),
            ],
            'needKinds' => TopicVisual::NEED_KINDS,
        ]);
    }

    public function update(Request $request, Topic $topic): RedirectResponse
    {
        $d = $request->validate([
            'review_score' => ['nullable', 'integer', 'between:0,10'],
            'leader_sample' => ['nullable', 'string', 'max:255'],
            'need_kind' => ['nullable', Rule::in(TopicVisual::NEED_KINDS)],
            'needs' => ['nullable', 'string', 'max:2000'],
        ]);
        $v = TopicVisual::query()->updateOrCreate(['topic_id' => $topic->id], $d + ['reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        AuditLog::record('visuals.reviewed', $v, $d, 'user', $request->user()->id);

        return back()->with('success', "Saved the visual review for {$topic->title}.");
    }
}
