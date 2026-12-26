<?php

namespace App\Services\Contributions;

use App\Models\PracticeAttempt;
use App\Models\Question;
use App\Services\Content\Publishing;
use Illuminate\Support\Collection;

/**
 * Answer signals (Sprint 13D): what students' answers say about a live question, sent back to
 * whoever can fix it (the contributor's page and HQ → Student reports). They are hints to look
 * at, never a mark, and need at least `signals_min_answers` answers. Full item calibration and
 * predicted scores come in Sprint 17.
 *
 * - common_wrong: most wrong answers pick the same option, so that option's "why not" note matters
 *   (or the key may be wrong);
 * - too_easy: a level 4–5 question almost everyone gets right without a hint;
 * - too_hard: a level 1–2 question few get right.
 */
class AnswerSignals
{
    public function refresh(): int
    {
        $min = Contributing::settings()['signals_min_answers'];
        $ids = PracticeAttempt::query()->where('skipped', false)->select('question_id')->groupBy('question_id')
            ->havingRaw('count(*) >= ?', [$min])->pluck('question_id');
        $flagged = 0;
        foreach ($ids->chunk(200) as $chunk) {
            $questions = Question::query()->whereIn('id', $chunk)->tap(fn ($q) => Publishing::questions($q))->get(['id', 'level', 'answer_type', 'options', 'signals']);
            $attempts = PracticeAttempt::query()->whereIn('question_id', $questions->pluck('id'))->where('skipped', false)
                ->get(['question_id', 'correct', 'hints_used', 'answer'])->groupBy('question_id');
            foreach ($questions as $q) {
                $items = $this->signals($q, $attempts[$q->id] ?? collect());
                $q->forceFill(['signals' => ['items' => $items, 'answers' => count($attempts[$q->id] ?? [])], 'signals_at' => now()])->saveQuietly();
                $flagged += $items ? 1 : 0;
            }
        }
        // Questions that no longer meet the bar (or are no longer live) lose old signals.
        Question::query()->whereNotNull('signals')->whereNotIn('id', $ids)->update(['signals' => null, 'signals_at' => now()]);

        return $flagged;
    }

    /** @return list<array{kind:string, text:string}> */
    public function signals(Question $q, Collection $attempts): array
    {
        $n = $attempts->count();
        if ($n === 0) {
            return [];
        }
        $right = $attempts->where('correct', true)->count() / $n;
        $out = [];
        $wrong = $attempts->where('correct', false);
        if ($wrong->count() >= 10 && in_array($q->answer_type, ['single', 'multiple', 'match'], true)) {
            $picks = $wrong->map(fn ($a) => is_array($a->answer['value'] ?? null) ? implode(',', $a->answer['value']) : (string) ($a->answer['value'] ?? ''))
                ->filter()->countBy()->sortDesc();
            $top = $picks->keys()->first();
            if ($top !== null && $picks->first() / $wrong->count() >= 0.6 && $right < 0.5) {
                $out[] = ['kind' => 'common_wrong', 'text' => sprintf('%d%% of wrong answers pick %s: check its "why not" note and the key', round(100 * $picks->first() / $wrong->count()), $top)];
            }
        }
        $clean = $attempts->filter(fn ($a) => $a->correct && (int) $a->hints_used === 0)->count() / $n;
        if ($q->level >= 4 && $clean >= 0.9) {
            $out[] = ['kind' => 'too_easy', 'text' => sprintf('%d%% right without a hint at L%d: maybe a lower level', round(100 * $clean), $q->level)];
        }
        if ($q->level <= 2 && $right <= 0.25) {
            $out[] = ['kind' => 'too_hard', 'text' => sprintf('Only %d%% right at L%d: maybe a higher level, or unclear wording', round(100 * $right), $q->level)];
        }

        return $out;
    }

    /** Live questions with signals, for HQ → Student reports. */
    public function listed(int $limit = 30): Collection
    {
        return Question::query()->with('topic.unit')->whereNotNull('signals')->tap(fn ($q) => Publishing::questions($q))
            ->latest('signals_at')->limit(200)->get()
            ->filter(fn (Question $q) => ! empty($q->signals['items']))->take($limit)
            ->map(fn (Question $q) => [
                'id' => $q->id, 'stem' => (string) $q->stem, 'level' => $q->level, 'chapter' => $q->topic?->unit?->title,
                'contributed' => $q->contributor_id !== null, 'answers' => (int) ($q->signals['answers'] ?? 0), 'signals' => $q->signals['items'],
                'edit_url' => route('review.questions.show', $q),
            ])->values();
    }
}
