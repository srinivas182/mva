<?php

namespace Tests\Feature\Learning;

use App\Enums\ReviewStatus;
use App\Models\Mistake;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Services\Learning\LevelLadder;
use App\Services\Learning\Practice;
use App\Support\Levels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 19F: seven levels, a score out of 10 that rises as levels clear, and stretch questions that never lower the level. */
class DepthLadderTest extends TestCase
{
    use BuildsCollege, RefreshDatabase;

    private Student $ravi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        $this->ravi = $this->student('+919800000011', 'Ravi');
        Sanctum::actingAs($this->ravi, ['study']);
        $topic = $this->units['Physics']->topics()->first();
        foreach ([6, 7] as $level) {
            foreach (range(1, 3) as $i) {
                Question::create(['topic_id' => $topic->id, 'level' => $level, 'answer_type' => 'single', 'stem' => "Deep L{$level} Q{$i}", 'options' => [['label' => 'A', 'text' => 'x', 'is_correct' => true], ['label' => 'B', 'text' => 'y', 'is_correct' => false]],
                    'hints' => ['h'], 'solution_steps' => ['s'], 'concept' => 'c', 'estimated_seconds' => 120, 'status' => ReviewStatus::Approved]);
            }
        }
    }

    private function answered(int $level, int $right, int $wrong): void
    {
        $unit = $this->units['Physics'];
        $s = PracticeSession::query()->firstOrCreate(['student_id' => $this->ravi->id, 'unit_id' => $unit->id, 'kind' => 'practice', 'status' => 'completed'], ['size' => 15, 'level' => 1]);
        $qs = Question::query()->whereHas('topic', fn ($t) => $t->where('unit_id', $unit->id))->where('level', $level)->get();
        foreach (array_merge(array_fill(0, $right, true), array_fill(0, $wrong, false)) as $i => $ok) {
            PracticeAttempt::create(['practice_session_id' => $s->id, 'student_id' => $this->ravi->id, 'unit_id' => $unit->id, 'question_id' => $qs[$i % $qs->count()]->id, 'level' => $level, 'correct' => $ok]);
        }
    }

    public function test_score_out_of_ten_rises_level_by_level_and_names_the_next_step(): void
    {
        $topic = $this->units['Physics']->topics()->first();
        $ladder = fn () => app(LevelLadder::class)->forTopic($topic, $this->ravi->fresh());
        $this->assertSame([0.0, 0, 1], [$ladder()['score'], $ladder()['cleared'], $ladder()['next']]);
        $this->answered(1, 3, 0);
        $this->answered(2, 3, 1);
        $this->answered(3, 3, 0);
        $l = $ladder();
        $this->assertSame([3, 4, 6.0, 5], [$l['cleared'], $l['next'], $l['score'], $l['top']]); // NEET-only: 3 of 5 levels
        $this->assertStringContainsString('strong up to Level 3', $l['message']);
        $this->assertSame(['cleared', 'cleared', 'cleared', 'next', 'ahead', 'ahead', 'ahead'], array_column($l['levels'], 'state'));
        $this->assertSame([false, false, false, false, false, true, true], array_column($l['levels'], 'beyond'));
        $this->answered(4, 1, 0);
        $this->assertSame(6.6, $ladder()['score']); // progress on the next level shows straight away

        StudentProfile::query()->where('student_id', $this->ravi->id)->update(['exam_choice' => 'both']);
        $this->assertSame(Levels::JEE_TOP, $ladder()['top']);
        $this->assertSame([false, false, false, false, false, false, false], array_column($ladder()['levels'], 'beyond'));
    }

    public function test_every_sixth_question_is_a_stretch_that_never_moves_the_level_or_the_notebook(): void
    {
        $state = $this->postJson('/api/v1/practice/sessions', ['kind' => 'practice', 'unit_id' => $this->units['Physics']->id])->assertOk()->json();
        $sid = $state['session']['id'];
        $next = $state['next'];
        for ($i = 1; $i <= 5; $i++) {
            $q = Question::find($next['question']['id']);
            $r = $this->postJson("/api/v1/practice/sessions/{$sid}/answers", ['question_id' => $q->id, 'answer' => $q->correctKey()])->assertOk()->json();
            $next = $r['next'];
        }
        $this->assertSame('stretch', $next['question']['step']);
        $s = PracticeSession::find($sid);
        $stretch = Question::find($next['question']['id']);
        $this->assertSame(min(Levels::MAX, $s->level + 2), $stretch->level);
        $r = $this->postJson("/api/v1/practice/sessions/{$sid}/answers", ['question_id' => $stretch->id, 'answer' => 'B'])->assertOk()->json();
        $this->assertSame($s->level, $s->fresh()->level);
        $this->assertStringContainsString("Level {$stretch->level}", $r['result']['cheer']);
        $this->assertSame(0, Mistake::query()->where('question_id', $stretch->id)->count());
        $this->assertSame(6, $r['next']['progress']['asked'] + 1); // a side step: the count does not grow
        $this->assertSame(Levels::MAX, app(Practice::class)->rules()['max_level']);
    }
}
