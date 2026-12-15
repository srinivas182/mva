<?php

namespace Tests\Feature\Wellbeing;

use App\Models\Encouragement;
use App\Models\PlanTask;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\Tip;
use App\Services\Learning\Tips;
use App\Services\Wellbeing\Wellbeing;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 12A: private check-ins, lighter days, encouragement when a day or week goes down, and kinder tips. */
class WellbeingTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    private Student $asha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        Http::fake(['exp.host/*' => Http::response(['data' => []])]);
        $this->asha = $this->student('+919811111111', 'Asha Kumari');
        Sanctum::actingAs($this->asha, ['study']);
    }

    private function tasks(int $n, string $day): void
    {
        foreach (array_slice(['Physics', 'Chemistry', 'Biology'], 0, $n) as $i => $subject) {
            PlanTask::create(['student_id' => $this->asha->id, 'day' => $day, 'position' => $i + 1, 'kind' => 'practice', 'unit_id' => $this->units[$subject]->id,
                'subject' => $subject, 'title' => "Task {$i}", 'tracks' => ['neet'], 'minutes' => 30, 'level' => 1, 'status' => 'planned']);
        }
    }

    public function test_a_low_check_in_is_met_with_care_and_a_lighter_day_keeps_one_short_session(): void
    {
        $this->tasks(3, '2026-12-14');
        $r = $this->postJson('/api/v1/wellbeing/checkin', ['mood' => 2, 'energy' => 1, 'sleep' => 5, 'note' => 'tired of chemistry'])->assertOk();
        $r->assertJsonPath('offer_light', true)->assertJsonPath('crisis', false)->assertJsonPath('today.mood', 2)->assertJsonPath('helplines.0.number', '14416');
        $this->assertStringContainsString('lighter day', $r->json('reply'));
        $this->assertSame(1, Encouragement::query()->where('kind', 'low_checkin')->count());

        $day = $this->postJson('/api/v1/wellbeing/light')->assertOk();
        $this->assertCount(1, $day->json('tasks'));
        $this->assertSame(15, $day->json('tasks.0.minutes'));
        $this->assertSame(2, PlanTask::query()->where('student_id', $this->asha->id)->whereDate('day', '>', '2026-12-14')->whereNotNull('moved_from')->count());
        $this->getJson('/api/v1/plan/today')->assertJsonPath('light', true)->assertJsonPath('checked_in', true);

        // On a lighter day the practice ladder holds its level: two wrong answers do not step it down.
        $state = $this->postJson('/api/v1/practice/sessions', ['kind' => 'practice', 'unit_id' => $this->units['Physics']->id])->assertOk()->json();
        $answer = fn (array $st, string $a) => $this->postJson("/api/v1/practice/sessions/{$st['session']['id']}/answers",
            ['question_id' => $st['next']['question']['id'], 'answer' => $a, 'seconds' => 40])->assertOk()->json();
        $st = $answer($state, 'A');
        $st = $answer($st + ['session' => $state['session']], 'A');
        $up = $st['next']['progress']['level'];
        $this->assertGreaterThan(1, $up);
        $st = $answer($st + ['session' => $state['session']], 'B');
        $st = $answer($st + ['session' => $state['session']], 'B');
        $this->assertSame($up, $st['next']['progress']['level']);

        // The next morning opens kindly.
        $tip = app(Tips::class)->build($this->asha, 'morning', CarbonImmutable::parse('2026-12-15', 'Asia/Kolkata'));
        $this->assertStringContainsString('Start small today', implode(' ', $tip->lines));
    }

    public function test_encouragement_comes_once_when_a_day_or_week_goes_down_and_when_the_student_comes_back(): void
    {
        $w = app(Wellbeing::class);
        $study = function (string $at) {
            $ps = PracticeSession::create(['student_id' => $this->asha->id, 'unit_id' => $this->units['Physics']->id, 'size' => 10]);
            $a = PracticeAttempt::create(['practice_session_id' => $ps->id, 'student_id' => $this->asha->id, 'question_id' => Question::query()->first()->id,
                'unit_id' => $this->units['Physics']->id, 'level' => 1, 'correct' => true, 'answer' => 'A']);
            $a->forceFill(['created_at' => CarbonImmutable::parse($at, 'Asia/Kolkata')->utc()])->save();
        };
        // Studied on the 12th, not on the 13th (yesterday), not yet today: a day that went down.
        $study('2026-12-12 18:00');
        $e = $w->evaluate($this->asha);
        $this->assertSame('day_down', $e->kind);
        $this->assertStringContainsString('Asha, yesterday was a pause', $e->text);
        $this->assertNull($w->evaluate($this->asha), 'never twice');
        $this->getJson('/api/v1/plan/today')->assertJsonPath('encouragement.kind', 'day_down')->assertJsonPath('encouragement.offer_light', true);
        $this->postJson("/api/v1/wellbeing/encouragements/{$e->id}/seen")->assertOk();
        $this->getJson('/api/v1/plan/today')->assertJsonPath('encouragement', null);

        // A slower week: 5 study days last week, 1 this week.
        Encouragement::query()->delete();
        foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05'] as $d) {
            $study("{$d} 18:00");
        }
        $this->assertSame('week_down', $w->evaluate($this->asha)->kind);

        // Coming back after a quiet spell is celebrated.
        PracticeAttempt::query()->delete();
        Encouragement::query()->delete();
        $study('2026-12-05 18:00');
        $study('2026-12-14 08:00');
        $this->assertSame('came_back', $w->evaluate($this->asha)->kind);
    }

    public function test_check_ins_are_private_and_a_pattern_appears_after_a_week(): void
    {
        foreach (range(13, 0) as $back) {
            $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Kolkata')->subDays($back));
            $good = $back % 2 === 0;
            $this->postJson('/api/v1/wellbeing/checkin', ['mood' => $good ? 5 : 2, 'energy' => 2, 'sleep' => $good ? 8 : 5])->assertOk();
        }
        $this->getJson('/api/v1/wellbeing')->assertOk()->assertJsonCount(14, 'days')
            ->assertJsonPath('pattern', 'Your best days often follow a good night\'s sleep (7 hours or more).')->assertJsonPath('shared', false);

        // Lecturers, mentors and partners never see check-ins.
        $this->join($this->asha);
        $page = $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}/students/{$this->asha->id}");
        $this->assertStringNotContainsString('mood', json_encode($page->viewData('page')['props']));
        $this->assertStringNotContainsString('sleep', json_encode($page->viewData('page')['props']));
    }

    public function test_tips_carry_a_wind_down_line_some_nights(): void
    {
        $nights = collect(range(0, 2))->map(fn ($i) => implode(' ', app(Tips::class)->build($this->asha, 'night', CarbonImmutable::parse('2026-12-14', 'Asia/Kolkata')->addDays($i))->lines));
        $this->assertSame(1, $nights->filter(fn ($l) => str_contains($l, 'Wind down tonight'))->count());
        $this->assertSame(3, Tip::query()->count());
    }
}
