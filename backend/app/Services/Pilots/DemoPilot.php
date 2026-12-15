<?php

namespace App\Services\Pilots;

use App\Models\Batch;
use App\Models\BatchStudent;
use App\Models\Exam;
use App\Models\Partner;
use App\Models\Pilot;
use App\Models\PilotBatch;
use App\Models\PilotFeedback;
use App\Models\PilotStudent;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\StudyDay;
use App\Models\TestAttempt;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 15D: a clearly marked demo pilot to rehearse the whole flow and Gate 3 before any real
 * student uses MVA (decided 15 Dec 2026). A demo college, 40 pilot and 20 comparison students
 * named "Demo student NN", nine weeks of study, both checks and feedback. The numbers are made
 * up with a fixed seed so the report reads like a real one; demo students are kept out of HQ
 * → Outcomes, and everything is removed with one command.
 */
class DemoPilot
{
    public const COLLEGE = 'MVA Demo College (sample data)';

    public const PHONE_PREFIX = '+91999900';

    public function exists(): bool
    {
        return Pilot::query()->where('demo', true)->exists();
    }

    public function create(?User $by = null, int $pilotStudents = 40, int $comparisonStudents = 20): Pilot
    {
        $this->remove();
        mt_srand(15);
        $exam = Exam::query()->where('code', 'neet-ug')->first() ?? Exam::query()->orderBy('id')->firstOrFail();
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $start = $today->subDays(62); // the 8-week check opened six days ago

        return DB::transaction(function () use ($by, $exam, $today, $start, $pilotStudents, $comparisonStudents) {
            $college = Partner::query()->create(['name' => self::COLLEGE, 'kind' => 'school', 'state' => 'Karnataka', 'commission_pct' => 0, 'commission_months' => 12, 'active' => false]);
            $batches = [];
            foreach (['pilot' => 'Demo 12 Science A', 'comparison' => 'Demo 12 Science B'] as $group => $name) {
                $batches[$group] = Batch::query()->create(['partner_id' => $college->id, 'name' => $name, 'exam_choice' => 'neet', 'exam_year' => (int) $today->format('Y') + 1,
                    'code' => 'CLASS-DEMO-'.($group === 'pilot' ? 'A1' : 'B1'), 'active' => true]);
            }
            $paper = fn (string $title) => ['title' => $title, 'count' => 45, 'minutes' => 45, 'sections' => [], 'marking' => ['right' => 4, 'wrong' => -1, 'blank' => 0]];
            $pilot = Pilot::query()->create([
                'name' => 'Demo pilot (sample data)', 'exam_id' => $exam->id, 'status' => 'running', 'demo' => true, 'starts_on' => $start->toDateString(),
                'weeks' => 8, 'window_days' => 14, 'criteria' => Pilots::DEFAULT_CRITERIA, 'papers' => ['baseline' => $paper('Starting check'), 'endline' => $paper('8-week check')],
                'locked_at' => $start->utc(), 'created_by' => $by?->id,
            ]);
            foreach ($batches as $group => $b) {
                PilotBatch::query()->create(['pilot_id' => $pilot->id, 'batch_id' => $b->id, 'group' => $group]);
            }

            $n = 0;
            foreach (['pilot' => $pilotStudents, 'comparison' => $comparisonStudents] as $group => $count) {
                for ($i = 0; $i < $count; $i++) {
                    $n++;
                    $this->student($pilot, $exam, $batches[$group], $group, $n, $start, $today);
                }
            }
            $this->feedback($pilot);

            return $pilot;
        });
    }

    private function rand(float $min, float $max): float
    {
        return $min + (mt_rand() / mt_getrandmax()) * ($max - $min);
    }

    private function student(Pilot $pilot, Exam $exam, Batch $batch, string $group, int $n, CarbonImmutable $start, CarbonImmutable $today): void
    {
        $s = Student::query()->create(['phone' => self::PHONE_PREFIX.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'name' => sprintf('Demo student %02d', $n), 'consent_state' => 'granted',
            'birth_year' => 2008, 'birth_month' => 6, 'status' => 'active']);
        StudentProfile::query()->create(['student_id' => $s->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => $batch->exam_year, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => $start->subDays(3)->utc()]);
        BatchStudent::query()->create(['batch_id' => $batch->id, 'student_id' => $s->id, 'status' => 'active', 'joined_via' => 'code', 'agreed_at' => $start->subDays(3)->utc()]);

        // How engaged this student is (0.15–1), and whether and when they stop.
        $engaged = $group === 'pilot' ? $this->rand(0.15, 1.0) : 0.0;
        $stopWeek = $group === 'pilot' && mt_rand(1, 100) <= 12 ? mt_rand(2, 6) : null;
        $lastDay = min((int) $start->diffInDays($today), 69);
        for ($d = 0; $d <= $lastDay; $d++) {
            if ($stopWeek !== null && $d >= $stopWeek * 7) {
                break;
            }
            $studies = $group === 'pilot' ? $this->rand(0, 1) < 0.25 + 0.65 * $engaged : ($d % 17 === 0 && $n % 5 === 0); // a few comparison students use MVA anyway
            if ($studies) {
                $minutes = (int) round($this->rand(20, 50 + 60 * $engaged));
                StudyDay::query()->create(['student_id' => $s->id, 'day' => $start->addDays($d)->toDateString(),
                    'lesson_seconds' => (int) ($minutes * 0.35 * 60), 'practice_seconds' => (int) ($minutes * 0.5 * 60), 'test_seconds' => (int) ($minutes * 0.15 * 60), 'answers' => (int) ($minutes / 2)]);
            }
        }

        $base = $this->rand(18, 45);
        $gain = $group === 'pilot' ? ($stopWeek ? $this->rand(-2, 6) : 2 + 22 * $engaged + $this->rand(-5, 5)) : $this->rand(-2, 8);
        $row = PilotStudent::query()->create(['pilot_id' => $pilot->id, 'student_id' => $s->id, 'group' => $group, 'joined_at' => $start->utc()]);
        $row->update(['baseline_attempt_id' => $this->attempt($s, $exam, $pilot, 'baseline', $start->addDays(mt_rand(0, 5)), $base)->id]);
        if (mt_rand(1, 100) <= ($stopWeek ? 40 : 92)) { // most students sit the 8-week check
            $row->update(['endline_attempt_id' => $this->attempt($s, $exam, $pilot, 'endline', $pilot->endlineOn()->addDays(mt_rand(0, 5)), min(95, $base + $gain))->id]);
        }
    }

    private function attempt(Student $s, Exam $exam, Pilot $pilot, string $kind, CarbonImmutable $on, float $pct): TestAttempt
    {
        $at = $on->setTime(17, 0)->utc();
        $paper = $pilot->papers[$kind];

        return TestAttempt::query()->create([
            'student_id' => $s->id, 'exam_id' => $exam->id, 'kind' => 'mini_mock', 'title' => $paper['title'].' (demo)',
            'paper' => ['sections' => [], 'marking' => $paper['marking'], 'pilot_check' => $kind, 'pilot_id' => $pilot->id, 'demo' => true],
            'minutes' => 45, 'started_at' => $at->subMinutes(44), 'deadline_at' => $at->addMinute(), 'submitted_at' => $at, 'status' => 'submitted',
            'score' => (int) round($pct / 100 * 180), 'max_score' => 180,
        ]);
    }

    private function feedback(Pilot $pilot): void
    {
        $comments = ['The 3D lessons make Biology easy to picture', 'I want more numericals in Physics', 'Gargi\'s night tips help me plan the next day',
            'My son studies every evening now', 'Please add Kannada explanations', 'Tests on the college computers felt like the real exam'];
        $ids = PilotStudent::query()->where('pilot_id', $pilot->id)->where('group', 'pilot')->pluck('student_id');
        foreach ($ids->take(30) as $i => $id) {
            PilotFeedback::query()->create(['pilot_id' => $pilot->id, 'role' => 'student', 'respondent' => "student:{$id}",
                'scores' => ['understand' => mt_rand(3, 5), 'next' => mt_rand(3, 5), 'recommend' => mt_rand(3, 5)], 'comment' => $i % 7 === 0 ? $comments[($i / 7) % 3] : null]);
        }
        foreach ($ids->take(18) as $i => $id) {
            PilotFeedback::query()->create(['pilot_id' => $pilot->id, 'role' => 'parent', 'respondent' => "parent:{$id}",
                'scores' => ['regular' => mt_rand(3, 5), 'informed' => mt_rand(3, 5), 'recommend' => mt_rand(4, 5)], 'comment' => $i % 9 === 0 ? $comments[3 + ($i / 9) % 2] : null]);
        }
        foreach ([1, 2] as $k) {
            PilotFeedback::query()->create(['pilot_id' => $pilot->id, 'role' => 'lecturer', 'respondent' => "demo-lecturer:{$k}",
                'scores' => ['class' => 4, 'time' => mt_rand(4, 5), 'recommend' => 4], 'comment' => $k === 1 ? $comments[5] : null]);
        }
    }

    /** Removes every trace of the demo pilot. */
    public function remove(): int
    {
        $college = Partner::query()->where('name', self::COLLEGE)->first();
        $students = Student::query()->where('phone', 'like', self::PHONE_PREFIX.'%')->pluck('id');
        DB::transaction(function () use ($college, $students) {
            Pilot::query()->where('demo', true)->delete();
            TestAttempt::query()->whereIn('student_id', $students)->delete();
            Student::query()->whereIn('id', $students)->delete();
            if ($college) {
                Batch::query()->where('partner_id', $college->id)->delete();
                $college->delete();
            }
        });

        return $students->count();
    }
}
