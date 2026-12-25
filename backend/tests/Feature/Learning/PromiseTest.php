<?php

namespace Tests\Feature\Learning;

use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\PromiseClaim;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\StudyDay;
use App\Models\User;
use App\Services\Billing\Access;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 18D: 5 days a week for 6 weeks and no readiness rise → a free month and a mentor review. */
class PromiseTest extends TestCase
{
    use BuildsCollege, RefreshDatabase;

    private Student $ravi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00', 'Asia/Kolkata'));
        $this->setUpCollege();
        $this->ravi = $this->student('+919800000011', 'Ravi');
        StudentProfile::query()->updateOrCreate(['student_id' => $this->ravi->id], ['exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027,
            'daily_minutes' => 60, 'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'onboarded_at' => now()]);
        Sanctum::actingAs($this->ravi, ['study']);
    }

    /** Keeps the goal on the given number of days in each of the last $weeks weeks. */
    private function followPlan(int $weeks, int $daysPerWeek): void
    {
        $yesterday = CarbonImmutable::now('Asia/Kolkata')->startOfDay()->subDay();
        for ($w = 0; $w < $weeks; $w++) {
            for ($d = 0; $d < $daysPerWeek; $d++) {
                StudyDay::create(['student_id' => $this->ravi->id, 'day' => $yesterday->subDays(7 * $w + $d)->toDateString(), 'answers' => 40, 'lesson_seconds' => 0, 'practice_seconds' => 900, 'test_seconds' => 0]);
            }
        }
    }

    public function test_progress_counts_weeks_on_plan_and_is_not_due_early(): void
    {
        $this->followPlan(3, 5);
        $this->getJson('/api/v1/promise')->assertOk()->assertJson(['weeks_on_plan' => 3, 'weeks_needed' => 6, 'eligible' => false]);
        $this->postJson('/api/v1/promise/claim')->assertStatus(422);

        StudyDay::query()->delete();
        $this->followPlan(6, 4); // four days a week is not on plan
        $this->getJson('/api/v1/promise')->assertJson(['weeks_on_plan' => 0]);
    }

    public function test_flat_readiness_after_six_weeks_gives_a_free_month_once_and_a_mentor_review(): void
    {
        $this->followPlan(6, 5);
        $before = app(Access::class)->until($this->ravi);
        $this->getJson('/api/v1/promise')->assertJson(['weeks_on_plan' => 6, 'eligible' => true]);
        $this->postJson('/api/v1/promise/claim')->assertOk()->assertJsonPath('claim.review_status', 'pending');
        $after = app(Access::class)->until($this->ravi);
        $this->assertTrue($after->gt($before ?? now()->addDays(27)));
        $this->getJson('/api/v1/promise')->assertJson(['eligible' => false]); // once per 90 days
        $this->postJson('/api/v1/promise/claim')->assertStatus(422);

        $hq = User::factory()->hqAdmin()->create();
        $claim = PromiseClaim::sole();
        $this->actingAs($hq)->get('/hq/promise')->assertOk()->assertInertia(fn ($page) => $page->component('hq/promise/index')->has('claims', 1));
        $this->actingAs($hq)->post("/hq/promise/{$claim->id}/review", ['note' => 'Move biology revision to mornings; add two mocks a week.'])->assertRedirect();
        $this->assertSame('done', $claim->fresh()->review_status);
    }

    public function test_rising_readiness_means_the_plan_is_working_so_no_claim(): void
    {
        $this->followPlan(6, 5);
        $unit = $this->units['Physics']->id;
        $s = PracticeSession::create(['student_id' => $this->ravi->id, 'unit_id' => $unit, 'kind' => 'practice', 'size' => 50, 'level' => 2, 'status' => 'active']);
        foreach (Question::query()->whereHas('topic', fn ($t) => $t->where('unit_id', $unit))->get() as $q) {
            PracticeAttempt::create(['practice_session_id' => $s->id, 'student_id' => $this->ravi->id, 'unit_id' => $unit, 'question_id' => $q->id, 'level' => $q->level, 'answer' => ['A'], 'correct' => true, 'seconds' => 30]);
        }
        $this->getJson('/api/v1/promise')->assertJson(['weeks_on_plan' => 6, 'eligible' => false]);
    }
}
