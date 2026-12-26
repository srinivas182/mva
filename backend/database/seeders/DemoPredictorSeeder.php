<?php

namespace Database\Seeders;

use App\Models\ClosingRank;
use App\Models\ScoreRank;
use Illuminate\Database\Seeder;

/**
 * Sprint 22C: clearly marked demo data for the predictor in the walkthrough sandbox and local
 * builds. Made-up "Demo …" colleges with made-up closing ranks, and a demo marks-to-rank curve.
 * Real numbers come only from HQ's import of the official files.
 */
class DemoPredictorSeeder extends Seeder
{
    public function run(): void
    {
        ClosingRank::query()->where('is_demo', true)->delete();
        ScoreRank::query()->where('is_demo', true)->delete();
        $rows = [];
        $add = function (string $c, string $inst, string $course, string $quota, array $ranks) use (&$rows) {
            foreach ($ranks as $cat => $r) {
                foreach ([1 => (int) round($r * 0.85), 2 => $r] as $round => $closing) {
                    $rows[] = ['counselling' => $c, 'year' => 2026, 'round' => $round, 'institute' => $inst, 'course' => $course, 'quota' => $quota, 'category' => $cat,
                        'gender' => 'neutral', 'opening_rank' => null, 'closing_rank' => $closing, 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()];
                }
            }
        };
        foreach ([[1, 900], [2, 2400], [3, 5200], [4, 9000], [5, 15500], [6, 23000]] as [$n, $open]) {
            $add('mcc', "Demo Government Medical College {$n}", 'MBBS', 'AIQ', ['OPEN' => $open, 'EWS' => (int) ($open * 1.4), 'OBC-NCL' => (int) ($open * 1.6), 'SC' => $open * 6, 'ST' => $open * 9]);
        }
        $add('mcc', 'Demo Government Dental College 1', 'BDS', 'AIQ', ['OPEN' => 26000, 'OBC-NCL' => 34000, 'SC' => 120000]);
        foreach ([[1, 1800], [2, 4200], [3, 7600], [4, 12000], [5, 21000]] as [$n, $gm]) {
            $add('kea', "Demo Medical College {$n}, Karnataka", 'MBBS', 'Government', ['GM' => $gm, 'GMR' => (int) ($gm * 1.2), 'GMK' => (int) ($gm * 1.25), '2AG' => (int) ($gm * 1.5), '2AR' => (int) ($gm * 1.8), '1G' => $gm * 2, 'SCG' => $gm * 5, 'STG' => $gm * 6]);
        }
        foreach ([[1, 'Computer Science and Engineering', 4500], [1, 'Electrical Engineering', 9000], [2, 'Computer Science and Engineering', 11000], [2, 'Civil Engineering', 32000], [3, 'Mechanical Engineering', 45000]] as [$n, $branch, $open]) {
            $add('josaa', "Demo NIT {$n}", $branch, 'OS', ['OPEN' => $open, 'EWS' => (int) ($open * 0.25), 'OBC-NCL' => (int) ($open * 0.4), 'SC' => (int) ($open * 0.25), 'ST' => (int) ($open * 0.12)]);
        }
        ClosingRank::query()->insert($rows);
        $curve = [[700, 20], [680, 300], [650, 2500], [620, 9000], [600, 16000], [570, 32000], [540, 52000], [500, 90000], [450, 160000], [400, 250000], [300, 480000], [150, 1100000]];
        ScoreRank::query()->insert(array_map(fn ($p) => ['exam' => 'neet', 'year' => 2026, 'marks' => $p[0], 'rank' => $p[1], 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()], $curve));
    }
}
