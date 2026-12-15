<?php

namespace Tests\Feature\Exams;

use App\Models\AppSetting;
use App\Models\ExamDay;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\Exams\ExamDays;
use App\Services\Learning\Tips;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 14C: Mayura Exam Day — monthly, at the real time, same finish for everyone, a readiness report, no rank. */
class ExamDaysTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        AppSetting::put('tests.plan', ['mock' => ['scale' => 0.1]]); // a small "full" paper for the small test bank
    }

    public function test_exam_days_are_scheduled_at_the_real_time_and_everyone_finishes_together(): void
    {
        $this->assertSame(2, app(ExamDays::class)->schedule()); // December's first Sunday has passed: January and February
        $this->assertSame(0, app(ExamDays::class)->schedule());
        $day = ExamDay::query()->orderBy('starts_at')->first();
        $this->assertSame('2027-01-03 14:00', $day->starts_at->timezone('Asia/Kolkata')->format('Y-m-d H:i')); // NEET: 2 pm IST, first Sunday

        $asha = $this->student('+919811111111', 'Asha');
        $ravi = $this->student('+919822222222', 'Ravi');
        $this->join($asha);
        $this->join($ravi);
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/exam-days')->assertOk()->assertJsonPath('exam_days.0.state', 'upcoming')->assertJsonCount(1, 'exam_days');
        $this->postJson("/api/v1/exam-days/{$day->id}/start")->assertJsonValidationErrors('exam_day');

        // The night before and the morning of, Gargi says so.
        $this->assertContains(__('exam_day.tip_eve', ['time' => '2:00 pm']), app(Tips::class)->build($asha, 'night', CarbonImmutable::parse('2027-01-02', 'Asia/Kolkata'))->lines);
        $this->assertSame(__('exam_day.tip_morning', ['time' => '2:00 pm']), app(Tips::class)->build($asha, 'morning', CarbonImmutable::parse('2027-01-03', 'Asia/Kolkata'))->lines[0]);

        $this->travelTo(CarbonImmutable::parse('2027-01-03 14:02', 'Asia/Kolkata'));
        $paper = $this->postJson("/api/v1/exam-days/{$day->id}/start")->assertOk()->assertJsonPath('mode', 'screen')->json('test');
        $first = TestAttempt::query()->findOrFail($paper['id']);
        $this->travelTo(CarbonImmutable::parse('2027-01-03 14:20', 'Asia/Kolkata'));
        Sanctum::actingAs($ravi, ['study']);
        $second = TestAttempt::query()->findOrFail($this->postJson("/api/v1/exam-days/{$day->id}/start", ['mode' => 'paper'])->assertOk()->json('paper.id'));
        $this->assertTrue($first->deadline_at->eq($day->endsAt()));
        $this->assertSame([$day->id, 'omr'], [$second->exam_day_id, $second->paper['mode']]);
        $this->travelTo(CarbonImmutable::parse('2027-01-03 14:35', 'Asia/Kolkata'));
        Sanctum::actingAs($this->student('+919833333333', 'Late'), ['study']);
        $this->postJson("/api/v1/exam-days/{$day->id}/start")->assertJsonValidationErrors('exam_day');

        // Asha answers and submits: the readiness report, the Exam Day cheer, no rank.
        Sanctum::actingAs($asha, ['study']);
        $qs = collect($paper['sections'])->flatMap(fn ($s) => $s['questions']);
        $responses = $qs->values()->map(fn ($q, $i) => ['question_id' => $q['id'], 'answer' => $i % 4 === 0 ? 'B' : 'A', 'visited' => true, 'seconds' => 60, 'marked' => $i === 1])->all();
        $this->postJson("/api/v1/tests/{$paper['id']}/submit", ['responses' => $responses])->assertOk();
        $a = $first->fresh();
        $this->assertTrue($a->analysis['exam_day']);
        $this->assertArrayHasKey('fixes', $a->analysis['readiness']);
        $this->assertNotNull($a->analysis['readiness']['well']);
        $this->assertStringNotContainsString('rank', strtolower(json_encode($a->analysis)));
        $this->getJson('/api/v1/exam-days')->assertJsonPath('exam_days.0.attempt.status', 'submitted');
        $this->assertSame(__('exam_day.tip_after'), collect(app(Tips::class)->build($asha, 'night', CarbonImmutable::parse('2027-01-03', 'Asia/Kolkata'))->lines)
            ->first(fn ($l) => str_contains($l, 'Exam Day')));

        // The college sees totals for its batch, never names.
        $r = $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}")->assertOk();
        $r->assertInertia(fn ($p) => $p->where('examDay.taken', 1)->where('examDay.students', 2)->etc());
        $this->assertStringNotContainsString('Asha', json_encode($r->viewData('page')['props']['examDay']));
    }

    public function test_hq_adds_and_cancels_exam_days(): void
    {
        $hq = User::factory()->hqAdmin()->create();
        $exam = $this->units['Physics']->subject->exam;
        $this->actingAs($hq)->post('/hq/exam-days', ['exam_id' => $exam->id, 'starts_at' => '2027-04-25T14:00', 'join_minutes' => 20])->assertSessionHasNoErrors();
        $day = ExamDay::query()->sole();
        $this->assertSame('2027-04-25 08:30', $day->starts_at->utc()->format('Y-m-d H:i'));
        $this->get('/hq/exam-days')->assertOk()->assertInertia(fn ($p) => $p->component('hq/exam-days')->has('days', 1));
        $this->post("/hq/exam-days/{$day->id}/cancel")->assertRedirect();
        $this->assertSame('cancelled', $day->fresh()->state());
        $this->actingAs($this->lecturer)->get('/hq/exam-days')->assertForbidden();
    }
}
