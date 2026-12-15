<?php

namespace App\Http\Controllers;

use App\Models\ContentItem;
use App\Models\Exam;
use App\Models\Question;
use App\Services\AiMediaClient;
use App\Services\Costs\VideoCosts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Portal home: what needs attention for the signed-in role. */
class DashboardController extends Controller
{
    public function __invoke(Request $request, AiMediaClient $ai, VideoCosts $videoCosts): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user->isPartner()) {
            return redirect()->route('partner.home'); // Sprint 9B: partners have their own portal
        }
        if ($user->can('faculty')) {
            return redirect()->route('faculty.index'); // Sprint 10B
        }
        if ($user->can('counsellor')) {
            return redirect()->route('counsellor.index'); // Sprint 12C
        }
        if ($user->can('mentor')) {
            return redirect()->route('mentor.index'); // Sprint 10C
        }
        $canManage = $user->can('manage-content');
        $canReview = $user->can('review-content');

        return Inertia::render('dashboard', [
            'role' => $user->role?->label(),
            'expertSubjects' => $user->expert_subjects ?? [],
            'canManage' => $canManage,
            'canReview' => $canReview,
            'stats' => $canReview ? [
                'questions_waiting' => Question::query()->awaitingReview()->count(),
                'questions_flagged' => Question::query()->awaitingReview()->where('flagged', true)->count(),
                'items_waiting' => ContentItem::query()->awaitingReview()->count(),
                'questions_approved' => Question::query()->approved()->count(),
            ] : null,
            'exams' => $canManage ? Exam::query()->orderBy('id')->get(['id', 'name']) : [],
            'ai' => $canManage ? $ai->status() : null,
            'videoCost' => $canManage ? $videoCosts->summary() : null,
        ]);
    }
}
