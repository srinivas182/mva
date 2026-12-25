<?php

namespace App\Http\Controllers\Review;

use App\Http\Controllers\Controller;
use App\Models\Doubt;
use App\Services\Learning\Doubts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Subject experts: doubts the AI was unsure of, or that a student said did not help.
 * Students are never named here, and private (wellbeing) messages never appear.
 */
class DoubtQueueController extends Controller
{
    public function index(Request $request): Response
    {
        $subject = $request->string('subject')->toString();
        // Sprint 20D: a doubt with the student's own lecturer reaches experts only after 24 hours.
        $q = Doubt::query()->where('status', 'flagged')->where('kind', 'study')->expertQueue()->with('lesson:id,body')->oldest('id');
        if ($subject !== '') {
            $q->where('subject', $subject);
        }

        return Inertia::render('review/doubts', [
            'subject' => $subject,
            'subjects' => Doubt::query()->where('status', 'flagged')->where('kind', 'study')->expertQueue()->distinct()->orderBy('subject')->pluck('subject'),
            'doubts' => $q->limit(100)->get()->map(fn (Doubt $d) => [
                'id' => $d->id, 'subject' => $d->subject, 'teacher' => $d->teacher, 'question' => $d->question, 'answer' => $d->answer,
                'confidence' => $d->confidence, 'reason' => $d->flag_reason, 'lesson' => $d->lesson?->body['title'] ?? null,
                'scene' => $d->scene_index !== null ? $d->scene_index + 1 : null, 'asked' => $d->created_at?->diffForHumans(),
                'source' => $d->source, 'photo_text' => $d->photo_text, 'photo' => $d->photo_path ? route('review.doubts.photo', $d) : null,
            ]),
            'answered' => Doubt::query()->where('status', 'expert_answered')->count(),
        ]);
    }

    /** The photo of a question, for the expert checking it (never a private message). */
    public function photo(Doubt $doubt): StreamedResponse
    {
        abort_unless($doubt->photo_path && $doubt->kind === 'study' && in_array($doubt->status, ['flagged', 'expert_answered'], true), 404);

        return Storage::disk('local')->response($doubt->photo_path);
    }

    public function answer(Request $request, Doubt $doubt, Doubts $doubts): RedirectResponse
    {
        $data = $request->validate(['answer' => ['required', 'string', 'min:5', 'max:4000']]);
        $doubts->answerAsExpert($doubt, $request->user(), trim($data['answer']));

        return back()->with('success', 'Answer sent. The student sees it with their question.');
    }
}
