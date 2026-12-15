<?php

namespace Tests\Feature\Outcomes;

use App\Models\StudyAlert;
use App\Models\StudyDay;
use App\Models\User;
use App\Services\Outcomes\EarlyWarning;
use App\Services\Outcomes\Outcomes;
use App\Services\Outcomes\StudyTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 15B: time on task, the HQ outcome dashboard and the early warning for mentors and lecturers. */
class OutcomesTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
    }

    private function studied(int $studentId, int $daysAgo, int $minutes): void
    {
        StudyDay::query()->create(['student_id' => $studentId, 'day' => CarbonImmutable::now('Asia/Kolkata')->subDays($daysAgo)->toDateString(), 'practice_seconds' => $minutes * 60]);
    }

    public function test_time_on_task_is_capped_and_hq_sees_groups_never_a_ranking(): void
    {
        [$asha, $ravi, $meena] = [$this->student('+919811111111', 'Asha'), $this->student('+919822222222', 'Ravi'), $this->student('+919833333333', 'Meena')];
        foreach ([$asha, $ravi, $meena] as $s) {
            $this->join($s);
        }
        $time = app(StudyTime::class);
        $time->add($asha->id, 'lesson', 600);
        $time->add($asha->id, 'practice', 5000, null, 1); // a phone left open counts 10 minutes at most
        $today = StudyDay::query()->where('student_id', $asha->id)->sole();
        $this->assertSame([600, 600, 1], [$today->lesson_seconds, $today->practice_seconds, $today->answers]);
        foreach ([1, 2, 3, 4] as $d) {
            $this->studied($asha->id, $d, 60);
        }
        $this->studied($ravi->id, 2, 30);
        $this->studied($ravi->id, 5, 30);

        $r = app(Outcomes::class)->report(['partner' => $this->partner->id]);
        $this->assertSame(3, $r['students']);
        $this->assertSame(['active' => 2, 'four_plus_pct' => 33, 'median_minutes' => 60], array_intersect_key($r['latest'], array_flip(['active', 'four_plus_pct', 'median_minutes'])));
        $this->assertSame(8, count($r['weeks']));
        $this->assertSame(0, app(Outcomes::class)->report(['exam' => 'jee'])['students']);

        $hq = User::factory()->hqAdmin()->create();
        $page = $this->actingAs($hq)->get('/hq/outcomes?weeks=4&partner='.$this->partner->id)->assertOk();
        $page->assertInertia(fn ($p) => $p->component('hq/outcomes')->where('report.students', 3)->has('report.weeks', 4)->has('options.colleges', 1));
        $this->assertStringNotContainsString('Asha', json_encode($page->viewData('page')['props']['report']));
        $this->actingAs($this->lecturer)->get('/hq/outcomes')->assertForbidden();
    }

    public function test_drifting_students_reach_their_lecturer_who_checks_in(): void
    {
        config(['mail.default' => 'array']);
        [$asha, $ravi, $meena] = [$this->student('+919811111111', 'Asha'), $this->student('+919822222222', 'Ravi'), $this->student('+919833333333', 'Meena')];
        foreach ([$asha, $ravi, $meena] as $s) {
            $this->join($s);
        }
        $this->studied($ravi->id, 6, 40);
        $this->studied($ravi->id, 8, 40); // active before, quiet for the last 4 days
        foreach ([8, 9, 10, 11] as $d) {
            $this->studied($asha->id, $d, 50); // 200 minutes the week before
        }
        $this->studied($asha->id, 1, 40); // 40 this week: halved
        // Meena never started: no alert (that is onboarding's job, not a drift).

        $warnings = app(EarlyWarning::class);
        $this->assertSame(2, $warnings->run());
        $this->assertSame(0, $warnings->run()); // once per spell
        $this->assertEqualsCanonicalizing(['quiet', 'halved'], StudyAlert::query()->pluck('reason')->all());

        $this->assertSame(1, $warnings->notify()); // the batch's lecturer, one email
        $mail = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertSame('2 students to check in with today', $mail->getSubject());
        $this->assertStringNotContainsString('Asha', $mail->getTextBody());
        $this->assertSame(0, $warnings->notify());

        $page = $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}")->assertOk();
        $page->assertInertia(fn ($p) => $p->has('alerts', 2));
        $quiet = StudyAlert::query()->where('reason', 'quiet')->sole();
        $this->post("/faculty/batches/{$this->batch->id}/alerts/{$quiet->id}/done")->assertSessionHas('success');
        $this->assertSame('checked_in', $quiet->fresh()->resolution);

        // Asha studies properly again: her alert closes by itself.
        $this->travel(3)->days();
        $this->studied($asha->id, 0, 45);
        $warnings->run();
        $this->assertSame('came_back', StudyAlert::query()->where('reason', 'halved')->sole()->resolution);

        // Someone who does not teach the student cannot close it.
        $other = User::factory()->hqAdmin()->create();
        $this->expectException(HttpException::class);
        $warnings->checkedIn($quiet->fresh(), $other);
    }
}
