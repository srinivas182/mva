<?php

namespace Tests\Feature\Exams;

use App\Models\Exam;
use App\Models\Rehearsal;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\Exams\Rehearsals;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 20B: five exam-day rehearsals, the debrief after each and the first-10-minutes plan. */
class RehearsalTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    private User $hq;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        $this->hq = User::factory()->hqAdmin()->create();
    }

    private function approveNeet(string $date): void
    {
        $page = $this->actingAs($this->hq)->get('/hq/exam-checklist')->assertOk();
        $draft = collect($page->viewData('page')['props']['exams'])->firstWhere('code', 'neet-ug')['draft'];
        $draft['date'] = $date;
        $this->put('/hq/exam-checklist/neet-ug', $draft)->assertSessionHasNoErrors();
        $this->post('/hq/exam-checklist/neet-ug/approve')->assertSessionHasNoErrors();
    }

    private function finish(Rehearsal $r, int $score): void
    {
        $exam = Exam::query()->where('code', 'neet-ug')->firstOrFail();
        $a = TestAttempt::query()->create([
            'student_id' => $r->student_id, 'exam_id' => $exam->id, 'kind' => 'mock', 'title' => 'Rehearsal', 'minutes' => 180,
            'paper' => ['sections' => [['subject' => 'Physics', 'question_ids' => []]], 'marking' => ['right' => 4, 'wrong' => -1], 'mode' => 'omr'],
            'started_at' => now(), 'deadline_at' => now()->addHours(3), 'submitted_at' => now(), 'status' => 'submitted', 'score' => $score, 'max_score' => 720,
        ]);
        $r->update(['test_attempt_id' => $a->id]);
    }

    public function test_rehearsals_follow_the_approved_exam_date_and_end_in_a_debrief(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/rehearsals')->assertOk()->assertJsonPath('exam', null)->assertJsonPath('rehearsals', []);

        // 7 Feb 2027 is 55 days away: the week-8 slot has passed, so four rehearsals remain, all on Sundays.
        $this->approveNeet('2027-02-07');
        Sanctum::actingAs($asha, ['study']);
        $r = $this->getJson('/api/v1/rehearsals')->assertOk()->assertJsonPath('exam.code', 'neet-ug')->assertJsonPath('mode', 'paper');
        $this->assertSame(['2026-12-27', '2027-01-10', '2027-01-24', '2027-01-31'], array_column($r->json('rehearsals'), 'date'));
        $this->assertSame('Rehearsal 1 of 4', $r->json('rehearsals.0.title'));
        $this->assertSame('upcoming', $r->json('rehearsals.0.state'));
        $this->assertSame('2:00 pm', $r->json('day_plan.5.time'));
        $this->assertSame('5:00 pm', $r->json('day_plan.6.time'));
        $this->assertStringContainsString('1:30 pm', $r->json('day_plan.4.text')); // gates close at the reporting time
        $this->get($r->json('checklist_pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');

        // The student's own first-10-minutes plan.
        $plan = $this->putJson('/api/v1/rehearsals/plan', ['order' => ['Physics', 'Chemistry', 'Biology'], 'skip_minutes' => 3, 'easy_scan' => false])->assertOk();
        $this->assertSame(3, $plan->json('plan.skip_minutes'));
        $this->assertSame('Physics', $plan->json('plan.order.0'));
        $this->putJson('/api/v1/rehearsals/plan', ['skip_minutes' => 9])->assertStatus(422);

        // The eve and the morning get Gargi's lines.
        $tips = app(Rehearsals::class);
        $this->assertStringContainsString('Pack your kit', $tips->tipLine($asha, CarbonImmutable::parse('2026-12-26'), 'night'));
        $this->assertStringContainsString('breathing', $tips->tipLine($asha, CarbonImmutable::parse('2026-12-27'), 'morning'));

        // Debrief only after the paper; the first one names a focus, a better second one says what improved.
        $first = Rehearsal::query()->where('number', 1)->firstOrFail();
        $this->postJson("/api/v1/rehearsals/{$first->id}/debrief", ['followed_plan' => 'yes'])->assertStatus(422);
        $this->finish($first, 410);
        $d = $this->postJson("/api/v1/rehearsals/{$first->id}/debrief", ['followed_plan' => 'no'])->assertOk();
        $this->assertStringContainsString('first rehearsal', $d->json('debrief.cheer'));
        $this->assertStringContainsString('first-10-minutes plan', $d->json('debrief.focus'));
        $second = Rehearsal::query()->where('number', 2)->firstOrFail();
        $this->finish($second, 452);
        $d = $this->postJson("/api/v1/rehearsals/{$second->id}/debrief", ['followed_plan' => 'yes'])->assertOk()->assertJsonPath('debrief.change', 42);
        $this->assertStringContainsString('42 more marks', $d->json('debrief.cheer'));
        $this->getJson('/api/v1/rehearsals')->assertJsonPath('rehearsals.0.state', 'done')->assertJsonPath('rehearsals.2.state', 'upcoming');

        // Someone else's rehearsal is not found; a moved date re-plans the rehearsals not yet taken.
        Sanctum::actingAs($this->student('+919822222222', 'Ravi'), ['study']);
        $this->postJson("/api/v1/rehearsals/{$first->id}/start")->assertNotFound();
        $this->approveNeet('2027-05-02');
        Sanctum::actingAs($asha, ['study']);
        $r = $this->getJson('/api/v1/rehearsals')->assertOk();
        $this->assertSame(['2027-03-07', '2027-03-21', '2027-04-04', '2027-04-18', '2027-04-25'], array_column($r->json('rehearsals'), 'date'));
    }
}
