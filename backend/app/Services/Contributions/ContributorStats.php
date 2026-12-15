<?php

namespace App\Services\Contributions;

use App\Models\ContentReport;
use App\Models\ContributionItem;
use App\Models\PracticeAttempt;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The contributor's own page (Sprint 13C): what was approved, how students did on it, what
 * students reported and what was fixed, answer signals worth a look, and the honorarium.
 * Only totals about students: never a student's name or marks.
 */
class ContributorStats
{
    public function summary(User $user): array
    {
        $items = ContributionItem::query()->where('user_id', $user->id)->get(['id', 'kind', 'status', 'question_id', 'honorarium', 'honorarium_paid_at']);
        $questionIds = $items->pluck('question_id')->filter()->values();
        $attempts = $questionIds->isEmpty() ? null : PracticeAttempt::query()->whereIn('question_id', $questionIds)->where('skipped', false)
            ->selectRaw('count(*) as answers, count(distinct student_id) as students, sum(case when correct then 1 else 0 end) as right_answers')->first();
        $reports = $questionIds->isEmpty() ? collect() : ContentReport::query()->where('reportable_type', (new Question)->getMorphClass())
            ->whereIn('reportable_id', $questionIds)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'sent' => $items->count(),
            'approved' => $items->where('status', 'approved')->count(),
            'live' => $items->whereIn('status', ['approved', 'live'])->count(),
            'waiting' => $items->whereIn('status', ContributionItem::OPEN)->count(),
            'sent_back' => $items->where('status', 'changes_requested')->count(),
            'rejected' => $items->where('status', 'rejected')->count(),
            'students' => (int) ($attempts?->students ?? 0),
            'answers' => (int) ($attempts?->answers ?? 0),
            'right_percent' => ($attempts?->answers ?? 0) > 0 ? (int) round(100 * $attempts->right_answers / $attempts->answers) : null,
            'reports_open' => (int) ($reports['open'] ?? 0),
            'reports_fixed' => (int) ($reports['fixed'] ?? 0),
            'honorarium_owed' => (float) $items->where('status', 'approved')->whereNull('honorarium_paid_at')->sum('honorarium'),
            'honorarium_paid' => (float) $items->whereNotNull('honorarium_paid_at')->sum('honorarium'),
            'trusted' => Contributing::trusted($user),
            'trust_after' => Contributing::settings()['trust_after'],
        ];
    }

    /** Approved and live questions with how students did, signals and reports, newest first. */
    public function questions(User $user, int $limit = 50): Collection
    {
        $items = ContributionItem::query()->with('question:id,stem,level,signals,paused,status')->where('user_id', $user->id)
            ->where('kind', 'question')->whereIn('status', ['approved', 'live'])->latest('id')->limit($limit)->get();
        $ids = $items->pluck('question_id')->filter();
        $stats = PracticeAttempt::query()->whereIn('question_id', $ids)->where('skipped', false)
            ->selectRaw('question_id, count(*) as answers, sum(case when correct then 1 else 0 end) as right_answers')->groupBy('question_id')->get()->keyBy('question_id');
        $reports = ContentReport::query()->where('reportable_type', (new Question)->getMorphClass())->whereIn('reportable_id', $ids)
            ->selectRaw('reportable_id, status, count(*) as n')->groupBy('reportable_id', 'status')->get()->groupBy('reportable_id');

        return $items->map(fn (ContributionItem $i) => [
            'id' => $i->id, 'question_id' => $i->question_id, 'stem' => (string) $i->question?->stem, 'level' => $i->question?->level,
            'status' => $i->status, 'hidden' => (bool) $i->question?->paused,
            'answers' => (int) ($stats[$i->question_id]->answers ?? 0),
            'right_percent' => ($stats[$i->question_id]->answers ?? 0) > 0 ? (int) round(100 * $stats[$i->question_id]->right_answers / $stats[$i->question_id]->answers) : null,
            'reports' => ($reports[$i->question_id] ?? collect())->mapWithKeys(fn ($r) => [$r->status => (int) $r->n])->all(),
            'signals' => $i->question?->signals['items'] ?? [],
        ]);
    }
}
