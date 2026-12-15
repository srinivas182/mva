<?php

namespace App\Jobs;

use App\Models\Contribution;
use App\Services\Contributions\Contributions;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sprint 13A: splits a contributor's upload into items and tags them. */
class ProcessContribution implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public Contribution $contribution) {}

    public function handle(Contributions $contributions): void
    {
        $contributions->process($this->contribution);
    }
}
