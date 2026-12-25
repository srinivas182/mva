<?php

namespace Tests\Feature\Learning;

use App\Enums\ReviewStatus;
use App\Models\AppSetting;
use App\Models\Exam;
use App\Models\Mistake;
use App\Models\PlanTask;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TestAttempt;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\User;
use App\Services\Learning\Tests;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TestsTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    /** @var array<string, Unit> */
    private array $units = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'Asia/Kolkata'));
        $tree = ['neet-ug' => ['Physics' => 2, 'Chemistry' => 2, 'Biology' => 2], 'jee-main' => ['Physics' => 1, 'Chemistry' => 1, 'Mathematics' => 1]];
        foreach ($tree as $code => $subjects) {
            $exam = Exam::create(['code' => $code, 'name' => strtoupper($code)]);
            $pos = 1;
            foreach ($subjects as $name => $chapters) {
                $subject = Subject::create(['exam_id' => $exam->id, 'name' => $name, 'position' => $pos++]);
                for ($c = 1; $c <= $chapters; $c++) {
                    $unit = Unit::create(['subject_id' => $subject->id, 'label' => "Unit {$c}", 'title' => "{$name} {$c}", 'position' => $c]);
                    $this->units["{$code}:{$name}:{$c}"] = $unit;
                    $topic = Topic::create(['unit_id' => $unit->id, 'title' => "{$name} topic {$c}", 'position' => 1]);
                    $this->questions($topic, $code === 'neet-ug' ? 15 : 12, $code === 'jee-main' ? 4 : 0);
                }
            }
        }
        $this->student = $this->makeStudent('+919876543210', 'neet');
    }

    private function questions(Topic $topic, int $choice, int $numerical): void
    {
        for ($i = 0; $i < $choice + $numerical; $i++) {
            $num = $i >= $choice;
            Question::create([
                'topic_id' => $topic->id, 'level' => ($i % 5) + 1, 'answer_type' => $num ? 'numerical' : 'single',
                'stem' => "{$topic->title} Q{$i}", 'options' => $num ? null : [
                    ['label' => 'A', 'text' => 'right', 'is_correct' => true, 'why_tempting' => null],
                    ['label' => 'B', 'text' => 'wrong', 'is_correct' => false, 'why_tempting' => 'A common slip'],
                ],
                'numerical_answer' => $num ? 10 : null, 'tolerance' => $num ? 0.1 : null,
                'hints' => ['h'], 'solution_steps' => ['s'], 'concept' => 'c', 'estimated_seconds' => 60, 'status' => ReviewStatus::Approved,
            ]);
        }
    }

    private function makeStudent(string $phone, string $choice): Student
    {
        $s = Student::create(['phone' => $phone, 'consent_state' => 'granted', 'name' => 'Ravi']);
        StudentProfile::create([
            'student_id' => $s->id, 'exam_choice' => $choice, 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now(),
        ]);
        Sanctum::actingAs($s, ['study']);

        return $s;
    }

    private function all(array $test): array
    {
        return collect($test['sections'])->flatMap(fn ($s) => $s['questions'])->all();
    }

    public function test_a_mini_mock_follows_the_neet_pattern_and_never_sends_answers(): void
    {
        $test = $this->postJson('/api/v1/tests', ['kind' => 'mini_mock'])->assertOk()->json('test');
        $this->assertSame(['Physics', 'Chemistry', 'Biology'], array_column($test['sections'], 'subject'));
        $this->assertSame([11, 11, 23], array_map(fn ($s) => count($s['questions']), $test['sections']));
        $this->assertSame(45, $test['minutes']);
        $this->assertSame(['right' => 4, 'wrong' => -1, 'blank' => 0], $test['marking']);
        $this->assertSame(2700, $test['seconds_left']);
        $q = $this->all($test)[0];
        $this->assertSame(['label', 'text'], array_keys($q['options'][0]));
        $this->assertSame(range(1, 45), array_column($this->all($test), 'position'));
        // Opening it again resumes the same paper.
        $this->assertSame($test['id'], $this->postJson('/api/v1/tests', ['kind' => 'mini_mock'])->json('test.id'));
        $this->assertSame(180, TestAttempt::first()->max_score);
    }

    public function test_saving_as_you_go_then_submitting_marks_plus_four_minus_one_and_analyses_at_once(): void
    {
        $task = PlanTask::create(['student_id' => $this->student->id, 'day' => '2026-12-14', 'kind' => 'test', 'unit_id' => null, 'subject' => 'All', 'title' => 'Mini mock', 'tracks' => ['neet'], 'minutes' => 45, 'status' => 'planned']);
        $test = $this->postJson('/api/v1/tests', ['kind' => 'mini_mock', 'plan_task_id' => $task->id])->assertOk()->json('test');
        $qs = $this->all($test);
        $this->putJson("/api/v1/tests/{$test['id']}/responses", ['responses' => [
            ['question_id' => $qs[0]['id'], 'answer' => 'A', 'visited' => true, 'seconds' => 40],
            ['question_id' => $qs[1]['id'], 'answer' => 'B', 'marked' => true, 'visited' => true, 'seconds' => 400],
        ]])->assertOk();
        // The saved answers come back when the test is resumed (another phone, or after a dropped signal).
        $saved = collect($this->getJson("/api/v1/tests/{$test['id']}")->json('test.responses'))->keyBy('question_id');
        $this->assertSame(['B', true], [$saved[$qs[1]['id']]['answer'], $saved[$qs[1]['id']]['marked']]);

        $r = $this->postJson("/api/v1/tests/{$test['id']}/submit", ['responses' => [
            ['question_id' => $qs[2]['id'], 'answer' => 'A', 'visited' => true, 'seconds' => 30],
        ]])->assertOk()->json();
        $this->assertSame(4 - 1 + 4, $r['score']);
        $a = $r['analysis'];
        $this->assertSame(['right' => 2, 'wrong' => 1, 'blank' => 42], array_intersect_key($a['totals'], array_flip(['right', 'wrong', 'blank'])));
        $this->assertSame(1, $a['marks_lost_to_wrong']);
        $this->assertSame(['Physics', 'Chemistry', 'Biology'], array_column($a['subjects'], 'subject'));
        $this->assertSame(7, $a['subjects'][0]['marks']);
        $this->assertSame([2], array_column($a['time_sinks'], 'position'), 'a wrong answer that took 400 s is a time sink');
        $this->assertNotEmpty($a['to_fix']);
        $this->assertNotEmpty($a['easy_missed']);
        $this->assertArrayNotHasKey('rank', $a);
        $this->assertSame(1, Mistake::count(), 'the wrong answer goes into the notebook');
        $this->assertSame('done', $task->fresh()->status);

        $review = collect($this->getJson("/api/v1/tests/{$test['id']}/review")->assertOk()->json('questions'))->keyBy('position');
        $this->assertSame([false, -1, 'B'], [$review[2]['correct'], $review[2]['marks'], $review[2]['yours']]);
        $this->assertSame('A common slip', collect($review[2]['options'])->firstWhere('label', 'B')['why_not']);
        $this->assertNull($review[45]['correct']);
        // A submitted test cannot change.
        $this->putJson("/api/v1/tests/{$test['id']}/responses", ['responses' => [['question_id' => $qs[3]['id'], 'answer' => 'A']]])->assertStatus(422);
    }

    public function test_the_coverage_gate_holds_back_a_paper_the_bank_cannot_fill(): void
    {
        $this->postJson('/api/v1/tests', ['kind' => 'mock'])->assertStatus(409)->assertJsonPath('code', 'not_enough_questions')
            ->assertJsonPath('coverage.0', ['label' => 'Physics', 'need' => 45, 'have' => 30]);
        $hub = collect($this->getJson('/api/v1/tests')->assertOk()->json('exams.0.kinds'))->keyBy('kind');
        $this->assertTrue($hub['mini_mock']['ready']);
        $this->assertFalse($hub['mock']['ready']);
        $this->assertSame('weekly_not_ready', $hub['weekly']['reason']);
        // Questions that failed a check never count towards coverage.
        Question::query()->whereHas('topic.unit.subject', fn ($q) => $q->where('name', 'Physics'))->limit(25)->update(['status' => ReviewStatus::InReview, 'flagged' => true]);
        $this->postJson('/api/v1/tests', ['kind' => 'mini_mock'])->assertStatus(409);
    }

    public function test_jee_numerical_answers_lose_one_mark_when_wrong_and_chapter_tests_keep_the_exam_ratio(): void
    {
        $this->makeStudent('+919811111111', 'jee');
        $unit = $this->units['jee-main:Physics:1'];
        $test = $this->postJson('/api/v1/tests', ['kind' => 'chapter', 'unit_id' => $unit->id])->assertOk()->json('test');
        $this->assertSame(['Physics 1 · choice', 'Physics 1 · numerical'], array_column($test['sections'], 'label'));
        $this->assertSame([12, 3], array_map(fn ($s) => count($s['questions']), $test['sections']));
        $this->assertSame(20, $test['minutes']);
        $num = $test['sections'][1]['questions'];
        $r = $this->postJson("/api/v1/tests/{$test['id']}/submit", ['responses' => [
            ['question_id' => $num[0]['id'], 'answer' => 10.05], ['question_id' => $num[1]['id'], 'answer' => 7],
        ]])->assertOk()->json();
        $this->assertSame(3, $r['score']);
        // A chapter of the other exam is refused.
        $this->postJson('/api/v1/tests', ['kind' => 'chapter', 'unit_id' => $this->units['neet-ug:Physics:1']->id])->assertStatus(422);
    }

    public function test_unseen_questions_come_first_and_the_trend_compares_with_the_students_own_past(): void
    {
        $first = $this->postJson('/api/v1/tests', ['kind' => 'mini_mock'])->json('test');
        $q1 = $this->all($first);
        $this->postJson("/api/v1/tests/{$first['id']}/submit", ['responses' => [['question_id' => $q1[0]['id'], 'answer' => 'A']]])->assertOk();
        $second = $this->postJson('/api/v1/tests', ['kind' => 'mini_mock'])->json('test');
        $q2 = $this->all($second);
        // Sprint 17C: a scored paper never repeats a question from an earlier test. Biology has 30 questions and each
        // mini mock wants 23, so the second paper is shorter there and the chapter goes to the top of tonight's refill.
        $this->assertCount(0, array_intersect(array_column($q1, 'id'), array_column($q2, 'id')));
        $this->assertLessThan(count($q1), count($q2));
        $this->assertNotEmpty(Cache::get('supply.urgent_units'));
        $r = $this->postJson("/api/v1/tests/{$second['id']}/submit", ['responses' => collect($q2)->take(3)->map(fn ($q) => ['question_id' => $q['id'], 'answer' => 'A'])->all()])->json();
        $this->assertSame(8, $r['analysis']['change']);
        $this->assertCount(2, $r['analysis']['trend']);
        $this->assertSame([4, 12], array_column($r['analysis']['trend'], 'score'));
        $this->assertSame(8, $this->getJson('/api/v1/tests')->json('history.0.change'));
    }

    public function test_a_late_paper_is_still_marked_and_other_students_cannot_open_it(): void
    {
        $test = $this->postJson('/api/v1/tests', ['kind' => 'mini_mock'])->json('test');
        $this->travel(2)->hours(); // answered offline, sent when the signal came back
        $r = $this->postJson("/api/v1/tests/{$test['id']}/submit", ['responses' => [['question_id' => $this->all($test)[0]['id'], 'answer' => 'A']]])->assertOk()->json();
        $this->assertSame(4, $r['score']);
        $this->assertTrue($r['analysis']['late']);

        $this->makeStudent('+919822222222', 'neet');
        $this->getJson("/api/v1/tests/{$test['id']}")->assertNotFound();
        $this->getJson("/api/v1/tests/{$test['id']}/review")->assertNotFound();
    }

    public function test_the_weekly_test_uses_the_chapters_of_the_week(): void
    {
        $this->postJson('/api/v1/tests', ['kind' => 'weekly'])->assertStatus(409)->assertJsonPath('code', 'weekly_not_ready');
        foreach (['neet-ug:Physics:1', 'neet-ug:Biology:2'] as $key) {
            PracticeSession::create(['student_id' => $this->student->id, 'unit_id' => $this->units[$key]->id, 'kind' => 'practice', 'size' => 15, 'status' => 'completed']);
        }
        $test = $this->postJson('/api/v1/tests', ['kind' => 'weekly'])->assertOk()->json('test');
        $this->assertSame(['Physics', 'Biology'], array_column($test['sections'], 'subject'));
        $this->assertSame(30, count($this->all($test)));
        $units = Question::query()->whereIn('id', array_column($this->all($test), 'id'))->with('topic')->get()->pluck('topic.unit_id')->unique()->sort()->values()->all();
        $this->assertSame([$this->units['neet-ug:Physics:1']->id, $this->units['neet-ug:Biology:2']->id], $units);
        $this->assertSame(45, $test['minutes']);
    }

    public function test_hq_sees_coverage_and_changes_patterns_settings_and_mastery(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->get('/hq/tests')->assertOk()->assertInertia(fn ($p) => $p->component('hq/tests/index')
            ->where('coverage.0.exam.code', 'neet-ug')
            ->where('coverage.0.papers.0.kind', 'mini_mock')->where('coverage.0.papers.0.ready', true)
            ->where('coverage.0.papers.1.ready', false)->where('coverage.0.papers.1.parts.0', ['label' => 'Physics', 'need' => 45, 'have' => 30])
            ->where('coverage.0.chapters_ready', 6)->where('plan.weekly.day', 0)->where('mastery.overall', 0.8));

        $plan = ['chapter' => ['questions' => 10, 'minutes' => 15], 'weekly' => ['questions' => 20, 'minutes' => 30, 'day' => 6],
            'mini_mock' => ['scale' => 0.2], 'late_grace_minutes' => 30, 'level_mix' => [1 => 10, 2 => 20, 3 => 40, 4 => 20, 5 => 5]];
        $this->actingAs($admin)->post('/hq/tests/plan', $plan)->assertSessionHasErrors('level_mix');
        $plan['level_mix'][5] = 10;
        $this->actingAs($admin)->post('/hq/tests/plan', $plan)->assertSessionHasNoErrors();
        $this->assertSame(6, app(Tests::class)->plan()['weekly']['day']);

        // The full NEET paper made smaller (e.g. a change by the exam body): it is now ready.
        $this->actingAs($admin)->post('/hq/tests/blueprints/neet-ug', ['minutes' => 120, 'marking' => ['right' => 4, 'wrong' => -1], 'counts' => [[30], [30], [30]]])->assertSessionHasNoErrors();
        $this->assertSame(120, app(Tests::class)->blueprint(Exam::where('code', 'neet-ug')->first())['minutes']);
        Sanctum::actingAs($this->student, ['study']);
        $this->postJson('/api/v1/tests', ['kind' => 'mock'])->assertOk()->assertJsonPath('test.minutes', 120);

        $this->actingAs($admin)->post('/hq/tests/mastery', ['overall' => 0.75, 'tough' => 0.5, 'min_days' => 2, 'min_answers' => 5, 'refresh_days' => 30])->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create())->get('/hq/tests')->assertForbidden();
    }

    public function test_the_parents_week_says_whether_the_weekly_test_was_done_without_marks(): void
    {
        $this->assertSame(['weekly_test_done' => false, 'chapters_strong' => []], app(Tests::class)->parentWeek($this->student));
        AppSetting::put('tests.plan', ['weekly' => ['questions' => 10]]);
        PracticeSession::create(['student_id' => $this->student->id, 'unit_id' => $this->units['neet-ug:Physics:1']->id, 'kind' => 'practice', 'size' => 15, 'status' => 'completed', 'level_best' => 4]);
        $test = $this->postJson('/api/v1/tests', ['kind' => 'weekly'])->assertOk()->json('test');
        $this->postJson("/api/v1/tests/{$test['id']}/submit", ['responses' => collect($this->all($test))->map(fn ($q) => ['question_id' => $q['id'], 'answer' => 'A'])->all()])->assertOk();
        $this->assertSame(['weekly_test_done' => true, 'chapters_strong' => ['Physics 1']], app(Tests::class)->parentWeek($this->student));
    }
}
