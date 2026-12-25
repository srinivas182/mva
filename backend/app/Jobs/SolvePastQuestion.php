<?php

namespace App\Jobs;

use App\Models\PastQuestion;
use App\Services\Content\PastSolutions;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sprint 20C: writes MVA's worked solution for one past-paper question. */
class SolvePastQuestion implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(public int $pastQuestionId) {}

    public function handle(PastSolutions $solutions): void
    {
        if ($q = PastQuestion::find($this->pastQuestionId)) {
            $solutions->draft($q);
        }
    }
}
