<?php

namespace App\Jobs;

use App\Models\PastQuestion;
use App\Services\Content\PastPaperService;
use App\Services\Content\PatternStats;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class TagPastQuestion implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(public int $pastQuestionId) {}

    public function handle(PastPaperService $service): void
    {
        $question = PastQuestion::find($this->pastQuestionId);
        if (! $question) {
            return;
        }
        $service->tag($question);
        $paper = $question->paper;
        $service->refreshCounts($paper);
        if ($question->topic) {
            PatternStats::refreshForTopic($question->topic);
        }
        $remaining = $paper->questions()->whereNull('topic_id')->where('needs_review', false)->exists();
        if (! $remaining && $paper->status === 'tagging') {
            $paper->update(['status' => 'tagged']);
        }
    }
}
