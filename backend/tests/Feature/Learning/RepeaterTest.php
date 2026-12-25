<?php

namespace Tests\Feature\Learning;

use App\Models\Diagnostic;
use App\Models\PlanTask;
use App\Models\PracticeSession;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Services\Learning\Planner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 19E: the repeater track — lessons only where the check found gaps, a Wednesday mini mock, a part test every three weeks. */
class RepeaterTest extends TestCase
{
    use BuildsCollege, RefreshDatabase;

    private Student $asha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'Asia/Kolkata')); // a Monday
        $this->setUpCollege();
        $this->asha = $this->student('+919800000012', 'Asha');
        StudentProfile::query()->where('student_id', $this->asha->id)->update(['class_level' => 'repeater']);
        $exam = $this->units['Physics']->subject->exam;
        $subjects = collect($this->units)->map(fn ($u, $name) => ['subject' => $name, 'units' => [['unit_id' => $u->id, 'title' => $u->title, 'state' => $name === 'Physics' ? 'building' : 'not_checked']]])->values()->all();
        Diagnostic::create(['student_id' => $this->asha->id, 'track' => 'neet', 'exam_id' => $exam->id, 'status' => 'completed', 'plan' => [], 'result' => ['subjects' => $subjects], 'completed_at' => now()]);
    }

    public function test_repeater_plan_skips_lessons_where_no_gap_was_found_and_adds_papers(): void
    {
        foreach ([25, 3] as $ago) {
            PracticeSession::create(['student_id' => $this->asha->id, 'unit_id' => $this->units['Physics']->id, 'kind' => 'practice', 'size' => 15, 'level' => 2, 'status' => 'completed'])
                ->forceFill(['created_at' => now()->subDays($ago)])->save();
        }
        app(Planner::class)->day($this->asha->fresh());

        $lessons = PlanTask::query()->where('student_id', $this->asha->id)->where('kind', 'lesson')->pluck('unit_id')->all();
        $this->assertSame([$this->units['Physics']->id], $lessons); // Chemistry and Biology: practice only
        $mock = PlanTask::query()->where('student_id', $this->asha->id)->where('kind', 'mock')->sole();
        $this->assertSame('2026-12-16', $mock->day->toDateString()); // Wednesday
        $part = PlanTask::query()->where('student_id', $this->asha->id)->where('kind', 'part_test')->sole();
        $this->assertSame([$this->units['Physics']->id, 'Part test · Physics · All chapters'], [$part->unit_id, $part->title]);

        app(Planner::class)->day($this->asha->fresh()); // planning again adds nothing twice
        $this->assertSame(1, PlanTask::query()->where('student_id', $this->asha->id)->where('kind', 'part_test')->count());
        $this->assertSame(1, PlanTask::query()->where('student_id', $this->asha->id)->where('kind', 'mock')->count());
    }

    public function test_last_years_score_is_for_repeaters_only_and_shown_to_them(): void
    {
        Sanctum::actingAs($this->asha, ['study']);
        $this->postJson('/api/v1/skills/last-score', ['score' => 412, 'year' => 2026])->assertOk();
        $this->getJson('/api/v1/skills')->assertOk()->assertJson(['repeater' => true, 'last' => ['score' => 412, 'year' => 2026]]);
        $this->postJson('/api/v1/skills/last-score', ['score' => 900])->assertStatus(422);

        $ravi = $this->student('+919800000011', 'Ravi');
        Sanctum::actingAs($ravi, ['study']);
        $this->postJson('/api/v1/skills/last-score', ['score' => 300])->assertStatus(422);
        $this->getJson('/api/v1/skills')->assertJson(['repeater' => false, 'last' => null]);
    }
}
