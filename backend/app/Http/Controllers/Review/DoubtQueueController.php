<?php

namespace App\Http\Controllers\Review;

use App\Http\Controllers\Controller;
use App\Models\Doubt;
use App\Services\Learning\Doubts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Subject experts: doubts the AI was unsure of, or that a student said did not help.
 * Students are never named here, and private (wellbeing) messages never appear.
 */
class DoubtQueueController extends Controller
{
    public function index(Request $request): Response
    {
        $subject = $request->string('subject')->toString();
        $q = Doubt::query()->where('status', 'flagged')->where('kind', 'study')->with('lesson:id,body')->oldest('id');
        if ($subject !== '') {
            $q->where('subject', $subject);
        }

        return Inertia::render('review/doubts', [
            'subject' => $subject,
            'subjects' => Doubt::query()->where('status', 'flagged')->where('kind', 'study')->distinct()->orderBy('subject')->pluck('subject'),
            'doubts' => $q->limit(100)->get()->map(fn (Doubt $d) => [
                'id' => $d->id, 'subject' => $d->subject, 'teacher' => $d->teacher, 'question' => $d->question, 'answer' => $d->answer,
                'confidence' => $d->confidence, 'reason' => $d->flag_reason, 'lesson' => $d->lesson?->body['title'] ?? null,
                'scene' => $d->scene_index !== null ? $d->scene_index + 1 : null, 'asked' => $d->created_at?->diffForHumans(),
            ]),
            'answered' => Doubt::query()->where('status', 'expert_answered')->count(),
        ]);
    }

    public function answer(Request $request, Doubt $doubt, Doubts $doubts): RedirectResponse
    {
        $data = $request->validate(['answer' => ['required', 'string', 'min:5', 'max:4000']]);
        $doubts->answerAsExpert($doubt, $request->user(), trim($data['answer']));

        return back()->with('success', 'Answer sent. The student sees it with their question.');
    }
}
