<?php

namespace Tests\Feature\College;

use App\Models\Batch;
use App\Models\BatchStudent;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Services\College\Effort;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 23C: effort shout-outs (opt-in, top only), batch challenges and badges; lecturers see effort privately. */
class EffortTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
    }

    /** $n practice answers this week ($right of them right, each taking $seconds). */
    private function work(Student $s, int $n, int $right, int $seconds = 40, int $level = 2): void
    {
        $session = PracticeSession::create(['student_id' => $s->id, 'unit_id' => $this->units['Physics']->id, 'size' => $n, 'level_start' => 1, 'level' => 1, 'level_best' => 1]);
        $q = Question::query()->where('stem', 'Physics Q1')->sole();
        for ($i = 0; $i < $n; $i++) {
            PracticeAttempt::create(['practice_session_id' => $session->id, 'student_id' => $s->id, 'question_id' => $q->id, 'unit_id' => $this->units['Physics']->id,
                'level' => $level, 'answer' => ['value' => 'A'], 'correct' => $i < $right, 'skipped' => false, 'seconds' => $seconds]);
        }
    }

    private function member(string $phone, string $name, bool $optIn = true): Student
    {
        $s = $this->student($phone, $name);
        $this->join($s);
        $s->profile->update(['shoutout_ok' => $optIn]);

        return $s;
    }

    public function test_shoutouts_name_only_the_top_who_opted_in_and_never_the_bottom(): void
    {
        $a = $this->member('+919800000001', 'Asha Kumari');
        $b = $this->member('+919800000002', 'Ravi Shankar');
        $c = $this->member('+919800000003', 'Kiran Rao');
        $d = $this->member('+919800000004', 'Deepa M', false); // works hardest but did not opt in
        $e = $this->member('+919800000005', 'Imran K');
        $this->work($a, 60, 50, 30);
        $this->work($b, 45, 30, 20);
        $this->work($c, 30, 20, 50);
        $this->work($d, 90, 80);
        $this->work($e, 10, 5); // below the minimum: never shown

        Sanctum::actingAs($a, ['study']);
        $r = $this->getJson('/api/v1/community/batch')->assertOk();
        $this->assertSame(['Asha K.', 'Ravi S.', 'Kiran R.'], collect($r->json('shoutouts.effort'))->pluck('name')->all());
        $this->assertSame('Ravi S.', $r->json('shoutouts.fastest.name'));
        $this->assertStringNotContainsString('Deepa', $r->getContent());
        $this->assertStringNotContainsString('Imran', $r->getContent());
        $this->assertSame(60, $r->json('mine.solved'));
        $this->assertArrayNotHasKey('right', $r->json('shoutouts.effort.0')); // effort only, never marks

        // Fewer than three who opted in and worked: no shout-outs at all.
        $b->profile->update(['shoutout_ok' => false]);
        $this->assertSame([], $this->getJson('/api/v1/community/batch')->json('shoutouts.effort'));
        $this->putJson('/api/v1/community/shoutouts', ['on' => false])->assertOk()->assertJsonPath('shoutout_ok', false);

        // The lecturer sees everyone's effort privately.
        $effort = $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}")->viewData('page')['props']['effort'];
        $this->assertCount(5, $effort);
        $this->assertSame(89, collect($effort)->firstWhere('name', 'Deepa M')['accuracy']);
    }

    public function test_the_batch_challenge_shows_every_batch_of_the_college_against_one_goal(): void
    {
        $a = $this->member('+919800000001', 'Asha');
        $this->work($a, 120, 90);
        $other = Batch::create(['partner_id' => $this->partner->id, 'name' => '12 Science B', 'exam_choice' => 'neet', 'exam_year' => 2027, 'code' => 'CLASS-BBBB-22', 'active' => true]);
        $r = $this->student('+919800000009', 'Ravi');
        BatchStudent::create(['batch_id' => $other->id, 'student_id' => $r->id, 'status' => 'active', 'joined_via' => 'code', 'agreed_at' => now()]);
        $this->work($r, 40, 30);

        $c = app(Effort::class)->challenge($this->batch);
        $this->assertSame(100, $c['goal']);
        $rows = collect($c['batches'])->keyBy('name');
        $this->assertSame(100, $rows['12 Science A']['percent']); // goal reached (capped)
        $this->assertSame(40, $rows['12 Science B']['percent']);
        $this->assertSame('12 Science A', $c['ahead']);
    }

    public function test_badges_for_effort_and_mastery_are_awarded_once(): void
    {
        $a = $this->member('+919800000001', 'Asha');
        $this->work($a, 101, 60, 40, 5);
        $badges = collect(app(Effort::class)->badges($a))->keyBy('key');
        $this->assertNotNull($badges['questions_100']['earned_at']);
        $this->assertNotNull($badges['first_l5']['earned_at']);
        $this->assertNull($badges['questions_500']['earned_at']);
        $this->assertNull($badges['first_mock']['earned_at']);
        app(Effort::class)->badges($a);
        $this->assertSame(2, StudentBadge::query()->where('student_id', $a->id)->count());
    }
}
