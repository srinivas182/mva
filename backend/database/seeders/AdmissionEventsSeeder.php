<?php

namespace Database\Seeders;

use App\Models\AdmissionEvent;
use Illuminate\Database\Seeder;

/**
 * Sprint 22B: last season's counselling dates (2026) as a reference until HQ enters this year's.
 * Taken from news reports of the official schedules on 26 Dec 2026, so they are not marked
 * verified: students see them as "Last year (2026), from news reports; check the official notice".
 */
class AdmissionEventsSeeder extends Seeder
{
    public const ROWS = [
        ['kea', 'verify', '2026-08-04', '2026-08-08', 'Slot booking for verification opened on 2 August.'],
        ['mcc', 'register', '2026-08-05', '2026-08-12', null],
        ['mcc', 'round1', '2026-08-17', null, null],
        ['mcc', 'round2', '2026-08-25', '2026-08-29', null],
        ['mcc', 'round3', '2026-09-11', '2026-09-15', null],
        ['mcc', 'stray', '2026-10-06', '2026-10-10', 'Reporting window.'],
        ['josaa', 'lock', '2026-06-11', '2026-06-11', null],
        ['josaa', 'online_report', '2026-06-22', '2026-06-26', 'Seat acceptance fee ₹35,000 (₹15,000 for SC, ST and PwD) in 2026.'],
        ['josaa', 'rounds', '2026-07-16', '2026-07-20', 'Round 5, the last IIT round, and its online reporting.'],
        ['csab', 'register', '2026-07-28', null, null],
    ];

    public function run(): void
    {
        foreach (self::ROWS as [$guide, $step, $starts, $ends, $note]) {
            AdmissionEvent::query()->firstOrCreate(['guide' => $guide, 'step' => $step, 'year' => 2026], [
                'starts_on' => $starts, 'ends_on' => $ends, 'note' => $note, 'source_url' => config("admission.guides.{$guide}.link"), 'verified' => false,
            ]);
        }
    }
}
