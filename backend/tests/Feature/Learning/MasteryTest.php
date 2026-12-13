<?php

namespace Tests\Feature\Learning;

use App\Models\Exam;
use App\Models\PlanTask;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Unit;
use App\Services\Learning\Mastery;
use App\Services\Learning\Planner;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoPracticeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 6C: mastery states, the weekly test in the plan, and test results feeding the plan. */
class MasteryTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'Asia/Kolkata')); // a Monday
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $physics = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        $this->unit = Unit::create(['subject_id' => $physics->id, 'label' => 'Unit 9', 'title' => 'Ray optics and optical instruments', 'position' => 9]);
        (new DemoPracticeSeeder)->run();
        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi']);
        StudentProfile::create([
            'student_id' => $this->student->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now(),
        ]);
        Sanctum::actingAs($this->student, ['study']);
    }

    private function state(): string
    {
        return app(Mastery::class)->states($this->student, [$this->unit->id])[$this->unit->id]['state'];
    }

    /** A practice sitting answering every demo question (all six types), right or wrong. */
    private function sitting(bool $allRight, int $levelBest = 3): void
    {
        $s = PracticeSession::create(['student_id' => $this->student->id, 'unit_id' => $this->unit->id, 'kind' => 'practice', 'size' => 18, 'status' => 'completed', 'level_best' => $levelBest]);
        foreach (Question::all() as $i => $q) {
            PracticeAttempt::create(['practice_session_id' => $s->id, 'student_id' => $this->student->id, 'question_id' => $q->id, 'unit_id' => $this->unit->id,
                'level' => $q->level, 'correct' => $allRight || $i % 2 === 0, 'answer' => ['value' => 'A']]);
        }
    }

    public function test_mastery_moves_from_not_started_to_mastered_and_asks_for_a_refresh_when_it_fades(): void
    {
        $this->assertSame('not_started', $this->state());
        PlanTask::create(['student_id' => $this->student->id, 'day' => '2026-12-14', 'kind' => 'lesson', 'unit_id' => $this->unit->id, 'subject' => 'Physics', 'title' => 'x', 'tracks' => ['neet'], 'minutes' => 12, 'status' => 'done', 'done_at' => now()]);
        $this->assertSame('learning', $this->state());
        $this->sitting(false);
        $this->assertSame('practising', $this->state());
        $this->sitting(true);
        $this->assertSame('strong', $this->state(), 'one qualifying sitting');
        $this->travel(2)->days();
        $this->sitting(true);
        $this->assertSame('strong', $this->state(), 'two qualifying sittings, but only 2 days apart');
        $this->travel(2)->days();
        $this->sitting(true);
        $this->assertSame('mastered', $this->state());
        $this->travel(22)->days();
        $this->assertSame('needs_refresh', $this->state());

        $chapter = collect($this->getJson('/api/v1/plan/chapters')->assertOk()->json('subjects.0.chapters'))->firstWhere('unit_id', $this->unit->id);
        $this->assertSame('needs_refresh', $chapter['mastery']);
        $this->assertSame('needs_refresh', $this->getJson('/api/v1/practice')->json('chapters.0.mastery'));
    }

    public function test_level_four_in_practice_counts_as_strong(): void
    {
        PracticeSession::create(['student_id' => $this->student->id, 'unit_id' => $this->unit->id, 'kind' => 'practice', 'size' => 15, 'status' => 'completed', 'level_best' => 4]);
        $this->assertSame('strong', $this->state());
    }

    public function test_the_weekly_test_appears_on_sunday_once_the_student_has_studied(): void
    {
        $planner = app(Planner::class);
        $planner->day($this->student);
        $this->assertSame(0, PlanTask::where('kind', 'test')->count(), 'nothing studied yet');

        $this->sitting(true);
        $planner->day($this->student);
        $planner->day($this->student);
        $test = PlanTask::where('kind', 'test')->sole();
        $this->assertSame(['2026-12-20', null, 'Weekly test', 45], [$test->day->toDateString(), $test->unit_id, $test->title, $test->minutes]);
        $week = collect($this->getJson('/api/v1/plan/week')->assertOk()->json('days'))->firstWhere('date', '2026-12-20');
        $this->assertContains('test', array_column($week['tasks'], 'kind'));
    }

    public function test_a_test_puts_the_chapters_to_fix_into_the_next_days_with_the_reason(): void
    {
        $this->sitting(true);
        $done = PlanTask::create(['student_id' => $this->student->id, 'day' => '2026-12-10', 'kind' => 'practice', 'unit_id' => $this->unit->id, 'subject' => 'Physics', 'title' => $this->unit->title, 'tracks' => ['neet'], 'minutes' => 20, 'level' => 2, 'status' => 'done', 'done_at' => now()->subDays(4)]);
        $test = $this->postJson('/api/v1/tests', ['kind' => 'chapter', 'unit_id' => $this->unit->id])->assertOk()->json('test');
        $qs = collect($test['sections'])->flatMap(fn ($s) => $s['questions']);
        $r = $this->postJson("/api/v1/tests/{$test['id']}/submit", ['responses' => $qs->take(4)->map(fn ($q) => ['question_id' => $q['id'], 'answer' => 'Z'])->all()])->assertOk()->json('analysis');

        $this->assertSame([['unit_id' => $this->unit->id, 'title' => $this->unit->title, 'day' => '2026-12-15']], $r['planned']);
        $done->refresh();
        $this->assertSame(['planned', '2026-12-15', 'From your chapter test on 14 Dec'], [$done->status, $done->day->toDateString(), $done->reason]);
        $this->assertSame('From your chapter test on 14 Dec', collect($this->getJson('/api/v1/plan/week')->json('days.1.tasks'))->firstWhere('kind', 'practice')['reason']);
    }
}
