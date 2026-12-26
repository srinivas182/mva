<?php

namespace App\Services\Admission;

use App\Models\ClosingRank;
use App\Models\Exam;
use App\Models\ScoreRank;
use App\Models\Student;
use App\Models\TestAttempt;
use Illuminate\Support\Collection;

/**
 * Sprint 22C: after results and the college predictor. Free for every student. Built on last
 * year's closing ranks that HQ imports from the official files; colleges come in three bands
 * (safe, likely, reach), always with the closing rank and year, never as a promise. Before
 * results, an estimate from the student's latest full mock, clearly marked "estimate".
 */
class Predictor
{
    /** rank ÷ closing rank: up to 0.8 safe, up to 1.0 likely, up to 1.2 reach. */
    public const BANDS = ['safe' => 0.8, 'likely' => 1.0, 'reach' => 1.2];

    public const CATEGORIES = [
        'central' => ['OPEN', 'EWS', 'OBC-NCL', 'SC', 'ST'],
        'kea' => ['GM', 'GMR', 'GMK', '1G', '1R', '1K', '2AG', '2AR', '2AK', '2BG', '2BR', '2BK', '3AG', '3AR', '3AK', '3BG', '3BR', '3BK', 'SCG', 'SCR', 'SCK', 'STG', 'STR', 'STK'],
    ];

    public const EXAMS = ['neet' => 720, 'jee-main' => 300, 'jee-advanced' => 360];

    /** The exams' codes in the exams table. */
    public const EXAM_CODES = ['neet' => 'neet-ug', 'jee-main' => 'jee-main', 'jee-advanced' => 'jee-advanced'];

    public function __construct(private readonly Certificates $certificates, private readonly Guides $guides) {}

    public static function categories(string $counselling): array
    {
        return $counselling === 'kea' ? self::CATEGORIES['kea'] : self::CATEGORIES['central'];
    }

    /** The category a student most likely competes in, from their certificate answers. */
    public function defaultCategory(Student $student, string $counselling): string
    {
        $a = $this->certificates->answers($student);
        $cat = $a['category'] ?? 'gm';
        if ($counselling === 'kea') {
            $base = match ($cat) {
                'sc' => 'SC', 'st' => 'ST', 'cat1' => '1', '2a' => '2A', '2b' => '2B', '3a' => '3A', '3b' => '3B', default => 'GM'
            };
            $suffix = ($a['rural'] ?? null) === 'yes' ? 'R' : ((($a['kannada'] ?? null) === 'yes') ? 'K' : ($base === 'GM' ? '' : 'G'));

            return $base.$suffix;
        }

        return match ($cat) {
            'sc' => 'SC', 'st' => 'ST', 'cat1', '2a', '2b', '3a', '3b' => 'OBC-NCL',
            default => in_array($a['income'] ?? '', ['below_2_5', '2_5_to_8'], true) ? 'EWS' : 'OPEN',
        };
    }

    /** Categories whose seats this student can take: their own and the open (general merit) ones. */
    private function eligible(string $counselling, string $category): array
    {
        if ($counselling !== 'kea') {
            return array_values(array_unique([$category, 'OPEN']));
        }
        $suffix = in_array(substr($category, -1), ['R', 'K'], true) ? substr($category, -1) : '';
        $base = $suffix ? substr($category, 0, -1) : $category;
        $list = [$category, 'GM', $suffix ? 'GM'.$suffix : 'GM'];
        if ($suffix && $base !== 'GM') {
            $list[] = $base.'G';
        }

        return array_values(array_unique($list));
    }

    public function predict(string $counselling, int $rank, string $category, string $gender = 'neutral'): array
    {
        $year = ClosingRank::query()->where('counselling', $counselling)->max('year');
        if (! $year) {
            return ['counselling' => $counselling, 'year' => null, 'rows' => [], 'counts' => ['safe' => 0, 'likely' => 0, 'reach' => 0], 'demo' => false];
        }
        $rows = ClosingRank::query()->where('counselling', $counselling)->where('year', $year)
            ->whereIn('category', $this->eligible($counselling, $category))
            ->whereIn('gender', $gender === 'female' ? ['neutral', 'female'] : ['neutral'])
            ->where('closing_rank', '>=', (int) floor($rank / self::BANDS['reach']))
            ->get();
        // The final round for each seat type is what counts.
        $last = $rows->groupBy(fn ($r) => "{$r->institute}|{$r->course}|{$r->quota}|{$r->category}|{$r->gender}")->map(fn ($g) => $g->sortByDesc('round')->first());
        // One line per course at an institute: the seat type that is easiest for this student.
        $best = $last->groupBy(fn ($r) => "{$r->institute}|{$r->course}|{$r->quota}")->map(fn ($g) => $g->sortByDesc('closing_rank')->first());
        $out = $best->map(function (ClosingRank $r) use ($rank) {
            $ratio = $rank / max(1, $r->closing_rank);
            $band = collect(self::BANDS)->search(fn ($limit) => $ratio <= $limit);

            return $band ? [
                'institute' => $r->institute, 'course' => $r->course, 'quota' => $r->quota, 'category' => $r->category, 'gender' => $r->gender,
                'closing_rank' => $r->closing_rank, 'round' => $r->round, 'band' => $band, 'demo' => $r->is_demo,
            ] : null;
        })->filter()->sortBy([fn ($a, $b) => array_search($a['band'], array_keys(self::BANDS)) <=> array_search($b['band'], array_keys(self::BANDS)), fn ($a, $b) => $a['closing_rank'] <=> $b['closing_rank']])->values();

        return [
            'counselling' => $counselling, 'year' => (int) $year, 'rank' => $rank, 'category' => $category, 'gender' => $gender,
            'counts' => collect(array_keys(self::BANDS))->mapWithKeys(fn ($b) => [$b => $out->where('band', $b)->count()])->all(),
            'rows' => $out->take(80)->all(),
            'demo' => $out->contains('demo', true),
            'note' => __('predictor.note', ['year' => $year]),
        ];
    }

    /** The marks-to-rank curve of the latest year: rank for these marks, by straight-line steps. */
    public function rankFor(string $exam, int $marks): ?array
    {
        $year = ScoreRank::query()->where('exam', $exam)->max('year');
        if (! $year) {
            return null;
        }
        /** @var Collection<int, ScoreRank> $pts */
        $pts = ScoreRank::query()->where('exam', $exam)->where('year', $year)->orderByDesc('marks')->get();
        $below = $pts->first(fn ($p) => $p->marks <= $marks); // the highest point not above these marks
        $above = $pts->filter(fn ($p) => $p->marks >= $marks)->last(); // the lowest point not below them
        $rank = match (true) {
            ! $below => (int) $pts->last()->rank,
            ! $above || $above->marks === $below->marks => (int) ($above ?? $below)->rank,
            default => (int) round($below->rank + ($above->rank - $below->rank) * ($marks - $below->marks) / ($above->marks - $below->marks)),
        };

        return ['rank' => max(1, $rank), 'year' => (int) $year, 'demo' => $pts->contains('is_demo', true)];
    }

    /** Before results: marks and rank estimated from the latest full mock for an exam. */
    public function estimate(Student $student, string $exam): ?array
    {
        $examModel = Exam::query()->where('code', self::EXAM_CODES[$exam] ?? $exam)->first();
        if (! $examModel) {
            return null;
        }
        $mock = TestAttempt::query()->where('student_id', $student->id)->where('exam_id', $examModel->id)->where('kind', 'mock')
            ->where('status', 'submitted')->where('max_score', '>', 0)->latest('submitted_at')->first();
        if (! $mock) {
            return null;
        }
        $marks = (int) round(max(0, $mock->score) / $mock->max_score * self::EXAMS[$exam]);
        $r = $this->rankFor($exam, $marks);

        return $r ? ['marks' => $marks, 'rank' => $r['rank'], 'year' => $r['year'], 'from' => $mock->title, 'estimate' => true] : ['marks' => $marks, 'rank' => null, 'from' => $mock->title, 'estimate' => true];
    }

    public function saveResult(Student $student, string $exam, ?int $marks, ?int $rank): void
    {
        $p = $student->profile()->firstOrCreate([], ['exam_choice' => 'neet']);
        $a = (array) $p->admission_profile;
        if (! $rank && $marks !== null) {
            $rank = $this->rankFor($exam, $marks)['rank'] ?? null;
        }
        $a['results'][$exam] = ['marks' => $marks, 'rank' => $rank, 'saved_at' => now()->toDateString()];
        $p->update(['admission_profile' => $a]);
    }

    /** The after-results screen: for each exam, the rank (real or estimated), where it can lead, what to do this week. */
    public function whatNow(Student $student): array
    {
        $tracks = $student->profile?->tracks() ?? ['neet'];
        $saved = (array) ($this->certificates->answers($student)['results'] ?? []);
        $exams = collect($tracks)->flatMap(fn ($t) => $t === 'jee' ? ['jee-main', 'jee-advanced'] : ['neet'])->values();
        $counsellings = $this->guides->mine($student);
        $calendar = collect($this->guides->calendar($student))->take(3)->values();

        return [
            'exams' => $exams->map(function ($exam) use ($student, $saved, $counsellings) {
                $real = $saved[$exam] ?? null;
                // The student's own result wins, even without a rank (then the app asks for the rank).
                $result = $real ? $real + ['estimate' => false] : ($exam === 'jee-advanced' ? null : $this->estimate($student, $exam));
                $for = match ($exam) {
                    'neet' => array_values(array_intersect(['kea', 'mcc'], $counsellings)), 'jee-main' => ['josaa', 'csab'], default => ['josaa']
                };
                $predict = [];
                if ($result && ($result['rank'] ?? null)) {
                    foreach (array_intersect($for, ['kea', 'mcc', 'josaa']) as $c) {
                        $p = $this->predict($c, (int) $result['rank'], $this->defaultCategory($student, $c));
                        $predict[] = ['counselling' => $c, 'counts' => $p['counts'], 'year' => $p['year'], 'category' => $p['category'] ?? null];
                    }
                }

                return [
                    'exam' => $exam, 'name' => __("predictor.exams.{$exam}"), 'max' => self::EXAMS[$exam],
                    'result' => $result, 'counsellings' => $for, 'predict' => $predict,
                ];
            })->all(),
            'this_week' => $calendar,
            'paths' => collect($tracks)->mapWithKeys(fn ($t) => [$t => (array) __("predictor.paths.{$t}")])->all(),
            'calm' => __('predictor.calm'),
            'categories' => ['kea' => self::CATEGORIES['kea'], 'central' => self::CATEGORIES['central']],
            'default_category' => collect(['kea', 'mcc', 'josaa'])->mapWithKeys(fn ($c) => [$c => $this->defaultCategory($student, $c)])->all(),
        ];
    }

    /** HQ: import closing ranks from an official file (CSV with a header row). Returns rows added. */
    /** Sprint 25D: lines skipped by the last import (no institute or rank), for HQ's message. */
    public int $skipped = 0;

    public function importClosing(string $counselling, int $year, string $csv, bool $demo = false): int
    {
        $this->skipped = 0;
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $csv))));
        if (count($lines) < 2) {
            return 0;
        }
        $head = array_map(fn ($h) => strtolower(trim($h)), str_getcsv(array_shift($lines)));
        $need = ['institute', 'course', 'category', 'closing_rank'];
        abort_unless(! array_diff($need, $head), 422, 'The file needs these columns: '.implode(', ', $need).' (and optionally round, quota, gender, opening_rank).');
        $n = 0;
        foreach (array_chunk($lines, 500) as $chunk) {
            $rows = [];
            foreach ($chunk as $line) {
                $v = array_combine($head, array_pad(str_getcsv($line), count($head), null));
                $closing = (int) preg_replace('/\D/', '', (string) $v['closing_rank']);
                if (! $closing || ! trim((string) $v['institute'])) {
                    $this->skipped++;

                    continue;
                }
                $rows[] = [
                    'counselling' => $counselling, 'year' => $year, 'round' => max(1, (int) ($v['round'] ?? 1)),
                    'institute' => mb_substr(trim((string) $v['institute']), 0, 160), 'course' => mb_substr(trim((string) $v['course']), 0, 120),
                    'quota' => mb_substr(trim((string) ($v['quota'] ?? '')) ?: 'AI', 0, 24), 'category' => strtoupper(mb_substr(trim((string) $v['category']), 0, 16)),
                    'gender' => str_contains(strtolower((string) ($v['gender'] ?? '')), 'female') ? 'female' : 'neutral',
                    'opening_rank' => ($o = (int) preg_replace('/\D/', '', (string) ($v['opening_rank'] ?? ''))) ?: null,
                    'closing_rank' => $closing, 'is_demo' => $demo, 'created_at' => now(), 'updated_at' => now(),
                ];
            }
            ClosingRank::query()->insert($rows);
            $n += count($rows);
        }

        return $n;
    }
}
