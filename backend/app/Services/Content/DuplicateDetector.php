<?php

namespace App\Services\Content;

use App\Enums\ReviewStatus;
use App\Models\PastQuestion;
use App\Models\Question;
use App\Support\TextFingerprint;

/**
 * Finds near-duplicates of a question among all other questions (so students never see the same
 * question twice, in any topic or exam) and among official past questions (so MVA never copies them).
 *
 * Sprint 16B: candidates come from the question's own topic plus MinHash buckets across every topic
 * and exam, so the check stays fast with hundreds of thousands of questions. "Same question with new
 * numbers" (same skeleton) is a family, not a duplicate: practice keeps a family to one question at a time.
 */
class DuplicateDetector
{
    public const QUESTION_THRESHOLD = 0.8;

    public const PAST_PAPER_THRESHOLD = 0.7;

    public function __construct(private readonly QuestionIndex $index) {}

    /** @return array{passed: bool, similar_to: ?array{type: string, id: int, score: float, topic_id?: int}} */
    public function check(Question $question): array
    {
        $text = $question->comparableText();
        $best = null;
        $near = $this->index->candidates($text);

        $siblings = Question::query()
            ->where(fn ($w) => $w->where('topic_id', $question->topic_id)->orWhereIn('id', $near['q']))
            ->whereKeyNot($question->getKey())
            ->where('status', '!=', ReviewStatus::Rejected)
            ->get(['id', 'topic_id', 'stem', 'options', 'fingerprint']);
        foreach ($siblings as $other) {
            $score = $other->fingerprint === $question->fingerprint ? 1.0 : TextFingerprint::similarity($text, $other->comparableText());
            if ($score >= self::QUESTION_THRESHOLD && (! $best || $score > $best['score'])) {
                $best = ['type' => 'question', 'id' => $other->id, 'score' => round($score, 3), 'topic_id' => $other->topic_id];
            }
        }

        $past = PastQuestion::query()
            ->where(fn ($w) => $w->where('topic_id', $question->topic_id)->orWhereIn('id', $near['p']))
            ->get(['id', 'stem', 'options']);
        foreach ($past as $p) {
            $score = TextFingerprint::similarity($text, QuestionIndex::pastText($p));
            if ($score >= self::PAST_PAPER_THRESHOLD && (! $best || $score > $best['score'])) {
                $best = ['type' => 'past_question', 'id' => $p->id, 'score' => round($score, 3)];
            }
        }

        return ['passed' => $best === null, 'similar_to' => $best];
    }

    /**
     * Looks for copies already in the bank (after an import or the 16B backfill). The newer of two
     * near-identical questions is held for HQ unless an expert already approved it; a copy of an
     * official past question is always held. Template variants of one template are left alone.
     *
     * @return array{checked: int, held: int, reported: int}
     */
    public function scan(): array
    {
        $out = ['checked' => 0, 'held' => 0, 'reported' => 0];
        Question::query()->where('status', '!=', ReviewStatus::Rejected)->orderBy('id')->chunkById(300, function ($chunk) use (&$out) {
            foreach ($chunk as $q) {
                $out['checked']++;
                $r = $this->check($q);
                if ($r['passed']) {
                    continue;
                }
                $other = $r['similar_to'];
                if ($other['type'] === 'question') {
                    $o = Question::query()->find($other['id'], ['id', 'template_id']);
                    if ($o->id > $q->id || ($q->template_id && $o->template_id === $q->template_id)) {
                        continue; // the newer one of the pair is the one held; variants of one template are a family
                    }
                }
                if ($q->status === ReviewStatus::Approved && $q->decisions()->exists() && $other['type'] === 'question') {
                    $out['reported']++;

                    continue;
                }
                $q->forceFill(['status' => ReviewStatus::InReview, 'flagged' => true, 'checks' => array_merge($q->checks ?? [], ['duplicate' => $r + ['found_by' => 'scan']])])->saveQuietly();
                $out['held']++;
            }
        });

        return $out;
    }
}
