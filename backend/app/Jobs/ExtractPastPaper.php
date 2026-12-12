<?php

namespace App\Jobs;

use App\Models\PastPaper;
use App\Services\Content\PastPaperService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Splits a paper into questions, then queues tagging for each question. */
class ExtractPastPaper implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public PastPaper $paper) {}

    public function handle(PastPaperService $service): void
    {
        $service->extract($this->paper);
        $this->paper->update(['status' => 'tagging']);
        foreach ($this->paper->questions()->where('needs_review', false)->pluck('id') as $id) {
            TagPastQuestion::dispatch($id);
        }
        if (! $this->paper->questions()->where('needs_review', false)->exists()) {
            $this->paper->update(['status' => 'tagged']);
        }
    }

    public function failed(Throwable $e): void
    {
        $this->paper->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
    }
}
