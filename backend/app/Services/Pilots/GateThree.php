<?php

namespace App\Services\Pilots;

use App\Models\AppSetting;
use App\Models\Backup;
use App\Models\Pilot;
use App\Services\Ops\Health;

/**
 * Sprint 15D: Gate 3 asks whether MVA is ready to grow beyond the pilot. Decided 15 Dec 2026:
 * rehearsed now on a demo pilot; passed on the first real pilot after deployment. Each item
 * says what it checks, whether it holds, and why.
 */
class GateThree
{
    public function __construct(private readonly PilotReport $report, private readonly Health $health) {}

    public function check(Pilot $pilot, ?array $report = null): array
    {
        $r = $report ?? $this->report->build($pilot);
        $criteria = collect($r['criteria']);
        $met = $criteria->where('met', true)->count();
        $roles = collect($r['feedback']['by_role'])->filter(fn ($x) => $x['answers'] > 0)->keys();
        $checks = collect($this->health->checks())->keyBy('key');
        $down = $checks->where('state', 'down')->pluck('title');
        $drill = Backup::query()->whereNotNull('verified_at')->latest('verified_at')->first();
        $gate1 = AppSetting::get('gate1.decision');
        $item = fn (string $title, ?bool $ok, string $why) => compact('title', 'ok', 'why');

        $items = [
            $item('Gate 1 passed (two finished pilot chapters judged)', ($gate1['verdict'] ?? null) === 'go', $gate1 ? "Gate 1 decision: {$gate1['verdict']} by {$gate1['by']}." : 'Gate 1 has not been decided yet.'),
            $item('Success criteria were locked before the pilot started', $pilot->locked_at !== null && $pilot->locked_at->lte($pilot->start()->endOfDay()), $pilot->locked_at ? 'Locked '.$pilot->locked_at->toDateString().'.' : 'Not locked.'),
            $item('Most students took both checks (80% or more)', $r['learning']['pilot']['students'] ? $r['learning']['pilot']['both'] / $r['learning']['pilot']['students'] >= 0.8 : null,
                "{$r['learning']['pilot']['both']} of {$r['learning']['pilot']['students']} pilot students took both checks."),
            $item('All locked success criteria met', $criteria->isNotEmpty() ? $met === $criteria->count() : null, "{$met} of {$criteria->count()} met."),
            $item('Gains follow time on task', $this->doseHolds($r['dose']), $r['dose']['note'] ?? 'Median gain of the third with most time compared with the third with least.'),
            $item('Students, parents and lecturers all gave feedback', $roles->count() === 3, 'Answers from: '.($roles->implode(', ') ?: 'nobody yet').'.'),
            $item('No system check needs action', $down->isEmpty(), $down->isEmpty() ? 'All checks OK or to check.' : 'Needs action: '.$down->implode(', ').'.'),
            $item('Restore drill passed in the last 8 days', $drill?->verify_ok && $drill->verified_at->gte(now()->subDays(8)),
                $drill ? 'Last drill '.$drill->verified_at->toDateString().($drill->verify_ok ? ', passed.' : ', failed.') : 'No restore drill yet.'),
        ];

        return ['items' => $items, 'passed' => collect($items)->every(fn ($i) => $i['ok'] === true), 'rehearsal' => $pilot->demo];
    }

    private function doseHolds(array $dose): ?bool
    {
        $t = $dose['thirds'];
        if (count($t) !== 3 || $t[0]['median_gain'] === null || $t[2]['median_gain'] === null) {
            return null;
        }

        return $t[2]['median_gain'] > $t[0]['median_gain'];
    }
}
