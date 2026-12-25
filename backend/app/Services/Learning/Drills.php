<?php

namespace App\Services\Learning;

use App\Models\PracticeAttempt;
use App\Models\Question;
use App\Models\Student;
use App\Services\Content\Publishing;
use Illuminate\Support\Collection;

/**
 * Sprint 18D: quick thinking drills that train how toppers read a paper.
 * - Spot the trap: "A student chose B. What trap did they fall into?" The choices are the
 *   tempting reasons behind each wrong option, so the student learns every trap of the question.
 * - Be the examiner: "Which question type is this?" Knowing the type in ten seconds is half the solve.
 * Low stakes and instant feedback, so the answer comes with the card; nothing is scored or ranked.
 */
class Drills
{
    public const SIZE = 8;

    public function deck(Student $student, ?int $unitId = null): array
    {
        $units = $unitId ? collect([$unitId]) : PracticeAttempt::query()->where('student_id', $student->id)
            ->where('created_at', '>=', now()->subDays(30))->distinct()->pluck('unit_id');
        $query = Publishing::questions(Question::query())->with(['pattern:id,name,description', 'topic:id,unit_id,title'])
            ->whereIn('answer_type', ['single', 'multiple']);
        if ($units->isNotEmpty()) {
            $query->whereHas('topic', fn ($t) => $t->whereIn('unit_id', $units));
        }
        $pool = $query->inRandomOrder()->limit(80)->get();
        $patterns = $pool->pluck('pattern')->filter()->unique('id')->values();

        $traps = $pool->map(fn (Question $q) => $this->trapCard($q))->filter()->values();
        $types = $patterns->count() >= 2 ? $pool->shuffle()->map(fn (Question $q) => $this->typeCard($q, $patterns))->filter()->values() : collect();
        // Alternate trap and examiner cards, one card per question, topping up from whichever kind is left.
        $cards = [];
        $used = [];
        $lists = [$traps->all(), $types->all()];
        for ($i = 0; count($cards) < self::SIZE && ($lists[0] || $lists[1]); $i++) {
            $list = &$lists[$i % 2];
            if (! $list) {
                continue;
            }
            // Take this kind's next card whose question is not in the deck yet.
            while ($list && isset($used[$list[0]['question_id']])) {
                array_shift($list);
            }
            if ($list) {
                $c = array_shift($list);
                $cards[] = $c;
                $used[$c['question_id']] = true;
            }
            unset($list);
        }

        return ['cards' => collect($cards)->shuffle()->values()->all()];
    }

    private function trapCard(Question $q): ?array
    {
        $wrong = collect($q->options ?? [])->filter(fn ($o) => ! $o['is_correct'] && trim((string) ($o['why_tempting'] ?? '')) !== '')->values();
        if ($wrong->count() < 2) {
            return null;
        }
        $picked = $wrong->random();
        $right = collect($q->options)->firstWhere('is_correct', true);
        $choices = $wrong->map(fn ($o) => ['text' => (string) $o['why_tempting'], 'correct' => $o['label'] === $picked['label']])->shuffle()->values();

        return [
            'kind' => 'trap', 'question_id' => $q->id, 'stem' => $q->stem, 'topic' => $q->topic?->title,
            'prompt' => __('practice.drills.trap_prompt', ['label' => $picked['label'], 'text' => $picked['text']]),
            'choices' => $choices->all(),
            'explain' => __('practice.drills.trap_explain', ['label' => $right['label'] ?? '', 'text' => $right['text'] ?? '']),
            'concept' => $q->concept,
        ];
    }

    private function typeCard(Question $q, Collection $patterns): ?array
    {
        if (! $q->pattern) {
            return null;
        }
        $others = $patterns->reject(fn ($p) => $p->id === $q->pattern->id)->shuffle()->take(3);
        $choices = $others->push($q->pattern)->shuffle()->map(fn ($p) => ['text' => $p->name, 'correct' => $p->id === $q->pattern->id])->values();

        return [
            'kind' => 'examiner', 'question_id' => $q->id, 'stem' => $q->stem, 'topic' => $q->topic?->title,
            'prompt' => __('practice.drills.type_prompt'), 'choices' => $choices->all(),
            'explain' => trim($q->pattern->name.'. '.(string) $q->pattern->description), 'concept' => $q->concept,
        ];
    }
}
