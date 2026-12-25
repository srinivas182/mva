<?php

namespace Tests\Feature\Learning;

use App\Models\BatchStudent;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\StudyDay;
use App\Services\Learning\Habit;
use App\Services\Learning\Planner;
use App\Services\Learning\Practice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

class HabitTest extends TestCase
{
    use BuildsCollege, RefreshDatabase;

    private Student $ravi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        $this->ravi = $this->student('+919800000031', 'Ravi');
        StudentProfile::query()->updateOrCreate(['student_id' => $this->ravi->id], ['exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027,
            'daily_minutes' => 60, 'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'onboarded_at' => now()]);
    }

    private function day(int $ago, int $answers): void
    {
        StudyDay::query()->updateOrCreate(['student_id' => $this->ravi->id, 'day' => Planner::today()->subDays($ago)->toDateString()], ['answers' => $answers]);
    }

    public function test_a_forgiving_streak_with_the_students_own_goal(): void
    {
        $habit = app(Habit::class);
        $this->assertSame(20, $habit->goal($this->ravi)); // 60 minutes a day → 20 questions
        foreach ([1, 2, 4, 5, 6] as $ago) { // day 3 missed: forgiven
            $this->day($ago, 25);
        }
        $s = $habit->summary($this->ravi->fresh());
        $this->assertSame([5, 1, false, false], [$s['streak'], $s['forgiven'], $s['done_today'], $s['spare_day']]);

        $this->day(0, 21);
        $this->assertSame(6, $habit->summary($this->ravi->fresh())['streak']); // today counts once the goal is met

        // A second miss in the same week ends the streak kindly (it restarts).
        StudyDay::query()->where('student_id', $this->ravi->id)->whereDate('day', Planner::today()->subDays(5)->toDateString())->delete();
        $this->assertSame(4, $habit->summary($this->ravi->fresh())['streak']); // today, 1, 2 and 4: day 3 forgiven, day 5 not

        Sanctum::actingAs($this->ravi, ['study']);
        $this->postJson('/api/v1/habit/goal', ['goal' => 13])->assertStatus(422);
        $this->postJson('/api/v1/habit/goal', ['goal' => 30])->assertOk()->assertJsonPath('goal', 30)->assertJsonPath('done_today', false);
        $this->getJson('/api/v1/habit')->assertOk()->assertJsonCount(7, 'week');
    }

    public function test_weekly_recap_brings_this_weeks_slips_back_fresh_and_hardest_first(): void
    {
        Sanctum::actingAs($this->ravi, ['study']);
        $this->postJson('/api/v1/practice/sessions', ['kind' => 'recap_week'])->assertStatus(409)->assertJsonPath('code', 'nothing_to_recap');

        $unit = $this->units['Physics']->id;
        $qs = Question::query()->whereHas('topic', fn ($t) => $t->where('unit_id', $unit))->orderBy('id')->get();
        $s = PracticeSession::create(['student_id' => $this->ravi->id, 'unit_id' => $unit, 'kind' => 'practice', 'size' => 15, 'level' => 2, 'status' => 'active']);
        $slipL1 = $qs->firstWhere('level', 1);
        $slipL4 = $qs->firstWhere('level', 4);
        PracticeAttempt::create(['practice_session_id' => $s->id, 'student_id' => $this->ravi->id, 'unit_id' => $unit, 'question_id' => $slipL1->id, 'level' => 1, 'correct' => false]);
        PracticeAttempt::create(['practice_session_id' => $s->id, 'student_id' => $this->ravi->id, 'unit_id' => $unit, 'question_id' => $slipL4->id, 'level' => 4, 'correct' => true, 'confidence' => 'guess']);
        PracticeAttempt::create(['practice_session_id' => $s->id, 'student_id' => $this->ravi->id, 'unit_id' => $unit, 'question_id' => $qs->firstWhere('level', 3)->id, 'level' => 3, 'correct' => true]);

        $queue = app(Practice::class)->recapQueue($this->ravi);
        $this->assertCount(2, $queue);
        $picked = Question::query()->whereIn('id', $queue)->get()->keyBy('id');
        $this->assertSame([4, 1], [$picked[$queue[0]]->level, $picked[$queue[1]]->level]); // hardest first, ends on a win
        $this->assertNotContains($slipL1->id, $queue); // the same idea in a question not seen before
        $this->assertNotContains($slipL4->id, $queue);

        $r = $this->postJson('/api/v1/practice/sessions', ['kind' => 'recap_week'])->assertOk()->json();
        $this->assertSame('recap_week', $r['session']['kind']);
    }

    public function test_college_id_is_one_id_one_account_per_college(): void
    {
        $this->partner->update(['require_college_id' => true]);
        $asha = $this->student('+919800000032', 'Asha');
        Sanctum::actingAs($asha, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => $this->batch->code])->assertStatus(422)->assertJsonValidationErrors('college_id');
        $this->postJson('/api/v1/billing/redeem', ['code' => $this->batch->code, 'college_id' => 'svp 2026 041'])->assertOk();
        $this->assertSame('SVP2026041', BatchStudent::query()->where('student_id', $asha->id)->value('college_id'));

        $kiran = $this->student('+919800000033', 'Kiran');
        Sanctum::actingAs($kiran, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => $this->batch->code, 'college_id' => 'SVP2026041'])->assertStatus(422)
            ->assertJsonValidationErrors('college_id');
        $this->postJson('/api/v1/billing/redeem', ['code' => $this->batch->code, 'college_id' => 'SVP2026042'])->assertOk();
    }
}
