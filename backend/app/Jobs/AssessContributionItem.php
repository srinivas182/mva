<?php

namespace App\Jobs;

use App\Models\ContributionItem;
use App\Services\Contributions\QualityReport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sprint 13B: the AI quality report for one contributed item. */
class AssessContributionItem implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public ContributionItem $item) {}

    public function handle(QualityReport $report): void
    {
        $report->run($this->item);
    }
}
