<?php

namespace App\Services\Content;

use App\Models\PastPaper;
use App\Models\PastQuestion;
use App\Models\Topic;
use App\Models\Unit;
use App\Services\AiMediaClient;
use Illuminate\Support\Facades\DB;

/**
 * Official past papers: split into questions, match answers from the official key, and tag
 * each question to a unit, topic, pattern and difficulty. Tagging is two small AI calls
 * (unit, then topic within the unit) instead of one large call, to keep cost low.
 */
class PastPaperService
{
    public function __construct(private readonly AiMediaClient $ai) {}

    public function extract(PastPaper $paper): void
    {
        $result = $this->ai->extractPaper($paper->paper_path, $paper->key_path);
        DB::transaction(function () use ($paper, $result) {
            $paper->questions()->delete();
            foreach ($result['questions'] as $q) {
                PastQuestion::create([
                    'past_paper_id' => $paper->id, 'number' => $q['number'], 'stem' => $q['stem'],
                    'options' => $q['options'], 'answer' => $q['answer'] ?? null,
                    'needs_review' => (bool) $q['needs_review'], 'review_reason' => $q['review_reason'] ?? null,
                ]);
            }
            $paper->update([
                'status' => 'extracted', 'question_count' => count($result['questions']),
                'needs_review_count' => $result['needs_review'], 'error' => null,
            ]);
        });
    }

    public function tag(PastQuestion $question): void
    {
        $paper = $question->paper()->with('exam')->first();
        $units = Unit::query()->with(['subject', 'topics'])
            ->whereHas('subject', fn ($q) => $q->where('exam_id', $paper->exam_id))->get();
        if ($units->isEmpty()) {
            return;
        }
        $text = trim($question->stem.' '.implode(' ', $question->options ?? []));

        $unitPick = $this->ai->tag($paper->exam->name, $text, $units->map(fn (Unit $u) => [
            'id' => $u->id, 'subject' => $u->subject->name, 'unit' => $u->title, 'topic' => $u->title,
        ])->values()->all());
        $unit = $units->firstWhere('id', $unitPick['topic_id']) ?? $units->first();

        $topics = $unit->topics;
        if ($topics->isEmpty()) {
            return;
        }
        $topicPick = $this->ai->tag($paper->exam->name, $text, $topics->map(fn (Topic $t) => [
            'id' => $t->id, 'subject' => $unit->subject->name, 'unit' => $unit->title, 'topic' => $t->title,
        ])->values()->all());

        $question->update([
            'topic_id' => $topics->firstWhere('id', $topicPick['topic_id'])?->id ?? $topics->first()->id,
            'pattern_name' => $topicPick['pattern_name'], 'difficulty' => $topicPick['difficulty'],
            'concept' => $topicPick['concept'] ?? null, 'tagged_by' => 'ai',
        ]);
    }

    public function refreshCounts(PastPaper $paper): void
    {
        $paper->update([
            'tagged_count' => $paper->questions()->whereNotNull('topic_id')->count(),
            'needs_review_count' => $paper->questions()->where('needs_review', true)->count(),
        ]);
    }
}
