<?php

namespace App\Jobs;

use App\Models\Issue;
use App\Services\Ops\Sentry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Sprint 15A: sends one issue to Sentry outside the request. */
class ForwardIssue implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $issueId) {}

    public function handle(Sentry $sentry): void
    {
        $issue = Issue::query()->find($this->issueId);
        if (! $issue) {
            return;
        }
        try {
            if ($id = $sentry->send($issue)) {
                $issue->update(['sentry_event_id' => $id]);
            }
        } catch (Throwable) {
            // Sentry unreachable: the issue is still on HQ → System health.
        }
    }
}
