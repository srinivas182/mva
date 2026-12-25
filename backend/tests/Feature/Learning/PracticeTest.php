<?php

namespace Tests\Feature\Learning;

use App\Models\AppSetting;
use App\Models\Exam;
use App\Models\Mistake;
use App\Models\PlanTask;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use App\Services\Learning\Mistakes;
use App\Services\Learning\Practice;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoPracticeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PracticeTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'Asia/Kolkata'));
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $physics = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        $this->unit = Unit::create(['subject_id' => $physics->id, 'label' => 'Unit 9', 'title' => 'Ray optics and optical instruments', 'position' => 9]);
        (new DemoPracticeSeeder)->run();
        $this->student = $this->makeStudent('+919876543210');
        Sanctum::actingAs($this->student, ['study']);
    }

    private function makeStudent(string $phone): Student
    {
        $s = Student::create(['phone' => $phone, 'consent_state' => 'granted', 'name' => 'Ravi']);
        StudentProfile::create([
            'student_id' => $s->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now(),
        ]);

        return $s;
    }

    private function start(array $body = []): array
    {
        return $this->postJson('/api/v1/practice/sessions', $body + ['kind' => 'practice', 'unit_id' => $this->unit->id])->assertOk()->json();
    }

    private function right(int $id): mixed
    {
        $q = Question::find($id);

        return match ($q->answer_type) {
            'single' => $q->correctKey(),
            'multiple' => explode(',', $q->correctKey()),
            default => $q->numerical_answer,
        };
    }

    private function wrong(int $id): mixed
    {
        $q = Question::find($id);

        return match ($q->answer_type) {
            'single' => collect($q->options)->firstWhere('is_correct', false)['label'],
            'multiple' => [collect($q->options)->firstWhere('is_correct', false)['label']],
            default => $q->numerical_answer + 99,
        };
    }

    private function answer(int $session, int $question, mixed $answer, array $extra = []): array
    {
        return $this->postJson("/api/v1/practice/sessions/{$session}/answers", ['question_id' => $question, 'answer' => $answer, 'seconds' => 40] + $extra)->assertOk()->json();
    }

    public function test_the_question_never_carries_the_answer_and_right_answers_climb_the_ladder(): void
    {
        $state = $this->start();
        $q = $state['next']['question'];
        $this->assertSame(1, $state['next']['progress']['level']);
        $this->assertSame(1, $q['level']);
        $this->assertTrue($q['demo']);
        $this->assertSame(2, $q['hints']);
        $this->assertArrayNotHasKey('is_correct', $q['options'][0] ?? []);
        $this->assertArrayNotHasKey('why_tempting', $q['options'][0] ?? []);
        $this->assertArrayNotHasKey('solution_steps', $q);

        $r = $this->answer($state['session']['id'], $q['id'], $this->right($q['id']), ['confidence' => 'sure']);
        $this->assertTrue($r['result']['correct']);
        $this->assertSame(['from' => 1, 'to' => 2], $r['result']['level']);
        $this->assertSame(2, $r['next']['question']['level']);
        $this->assertNotEmpty($r['result']['solution']);
        $this->assertStringContainsString('level 2', $r['result']['cheer']);

        // A right guess stays at the level; so does a right answer after a hint.
        $q = $r['next']['question'];
        $r = $this->answer($state['session']['id'], $q['id'], $this->right($q['id']), ['confidence' => 'guess']);
        $this->assertSame(['from' => 2, 'to' => 2], $r['result']['level']);
        $q = $r['next']['question'];
        $this->postJson("/api/v1/practice/sessions/{$state['session']['id']}/hint", ['question_id' => $q['id']])->assertOk();
        $r = $this->answer($state['session']['id'], $q['id'], $this->right($q['id']));
        $this->assertSame(['from' => 2, 'to' => 2], $r['result']['level']);
    }

    public function test_two_wrong_answers_in_a_row_step_down_one_level_kindly(): void
    {
        AppSetting::put('practice.rules', ['session_size' => 15]);
        $state = $this->start();
        $sid = $state['session']['id'];
        $q = $state['next']['question'];
        $r = $this->answer($sid, $q['id'], $this->right($q['id']));
        $q = $r['next']['question'];
        $r = $this->answer($sid, $q['id'], $this->right($q['id']));
        $this->assertSame(3, $r['result']['level']['to']);
        $q = $r['next']['question'];
        $r = $this->answer($sid, $q['id'], $this->wrong($q['id']));
        $this->assertSame(['from' => 3, 'to' => 3], $r['result']['level']);
        $q = $r['next']['question'];
        $r = $this->answer($sid, $q['id'], $this->wrong($q['id']));
        $this->assertSame(['from' => 3, 'to' => 2], $r['result']['level']);
        $this->assertStringContainsString('a step easier', $r['result']['cheer']);
    }

    public function test_two_step_hints_and_why_not_for_every_wrong_option(): void
    {
        $state = $this->start();
        $sid = $state['session']['id'];
        $q = $state['next']['question'];
        $first = $this->postJson("/api/v1/practice/sessions/{$sid}/hint", ['question_id' => $q['id']])->assertOk()->json();
        $second = $this->postJson("/api/v1/practice/sessions/{$sid}/hint", ['question_id' => $q['id']])->assertOk()->json();
        $this->assertSame([1, 2, 2], [$first['index'], $second['index'], $second['total']]);
        $this->assertNotSame($first['hint'], $second['hint']);
        // A hint for a question that is not on screen is refused.
        $this->postJson("/api/v1/practice/sessions/{$sid}/hint", ['question_id' => $q['id'] + 1000])->assertStatus(422);

        $wrong = $this->wrong($q['id']);
        $r = $this->answer($sid, $q['id'], $wrong, ['confidence' => 'sure']);
        $this->assertFalse($r['result']['correct']);
        $chosen = collect($r['result']['options'])->firstWhere('chosen', true);
        $this->assertSame($wrong, $chosen['label']);
        $this->assertNotEmpty($chosen['why_not']);
        foreach ($r['result']['options'] as $o) {
            $this->assertSame($o['correct'], $o['why_not'] === null, 'every wrong option explains itself');
        }
        $this->assertSame(['added' => true, 'returns_on' => '2026-12-15', 'ask_cause' => true], $r['result']['notebook']);
        $this->assertStringContainsString('You were sure', $r['result']['cheer']);
        $this->assertSame(2, PracticeAttempt::find($r['result']['attempt_id'])->hints_used);
    }

    public function test_mistakes_come_back_after_1_3_7_14_days_and_leave_when_right_twice(): void
    {
        $state = $this->start();
        $q = $state['next']['question'];
        $r = $this->answer($state['session']['id'], $q['id'], $this->wrong($q['id']), ['confidence' => 'sure']);
        $this->postJson("/api/v1/practice/attempts/{$r['result']['attempt_id']}/cause", ['cause' => 'trap'])->assertOk();
        $this->postJson("/api/v1/practice/attempts/{$r['result']['attempt_id']}/cause", ['cause' => 'nonsense'])->assertStatus(422);

        $book = $this->getJson('/api/v1/mistakes')->assertOk()->json();
        $this->assertSame(['due' => 0, 'open' => 1, 'fixed' => 0, 'to_fix' => 2], $book['counts']);
        $this->assertSame('trap', $book['groups'][0]['cause']);
        $this->assertTrue($book['groups'][0]['items'][0]['sure_but_wrong']);
        $this->assertSame(409, $this->postJson('/api/v1/practice/sessions', ['kind' => 'mistakes'])->status()); // nothing due today

        $this->travel(1)->days();
        $m = $this->postJson('/api/v1/practice/sessions', ['kind' => 'mistakes'])->assertOk()->json();
        $this->assertTrue($m['next']['question']['from_notebook']);
        $r = $this->answer($m['session']['id'], $q['id'], $this->right($q['id']));
        $this->assertSame(['status' => 'right'], $r['result']['notebook']);
        $this->assertSame('2026-12-18', Mistake::first()->due_on->toDateString()); // next gap: 3 days
        $this->assertNotNull($r['summary']);

        $this->travel(3)->days();
        $m = $this->postJson('/api/v1/practice/sessions', ['kind' => 'mistakes'])->assertOk()->json();
        $r = $this->answer($m['session']['id'], $q['id'], $this->right($q['id']));
        $this->assertSame(['status' => 'fixed'], $r['result']['notebook']);
        $this->assertStringContainsString('Fixed', $r['result']['cheer']);
        $this->assertSame('fixed', Mistake::first()->status);
    }

    public function test_a_finished_sitting_ticks_the_plan_and_has_no_score_or_rank(): void
    {
        AppSetting::put('practice.rules', ['session_size' => 3]);
        $task = PlanTask::create(['student_id' => $this->student->id, 'day' => '2026-12-14', 'kind' => 'practice', 'unit_id' => $this->unit->id, 'subject' => 'Physics', 'title' => $this->unit->title, 'tracks' => ['neet'], 'minutes' => 20, 'level' => 2, 'status' => 'planned']);
        $state = $this->postJson('/api/v1/practice/sessions', ['kind' => 'practice', 'plan_task_id' => $task->id])->assertOk()->json();
        $this->assertSame(2, $state['next']['progress']['level']); // starts at the plan's level
        // Opening it again resumes the same sitting.
        $this->assertSame($state['session']['id'], $this->postJson('/api/v1/practice/sessions', ['kind' => 'practice', 'plan_task_id' => $task->id])->json('session.id'));

        $sid = $state['session']['id'];
        $next = $state['next'];
        for ($i = 0; $i < 3; $i++) {
            $r = $this->answer($sid, $next['question']['id'], $this->right($next['question']['id']));
            $next = $r['next'];
        }
        $this->assertNull($next);
        $this->assertEquals(['answered' => 3, 'right' => 3, 'level_start' => 2, 'level_best' => 5, 'to_fix' => 0], array_intersect_key($r['summary'], array_flip(['answered', 'right', 'level_start', 'level_best', 'to_fix'])));
        $this->assertStringContainsString('from level 2 to level 5', $r['summary']['message']);
        $this->assertArrayNotHasKey('rank', $r['summary']);
        $this->assertArrayNotHasKey('percent', $r['summary']);
        $this->assertSame('done', $task->fresh()->status);

        // The next sitting starts where this one finished.
        $this->assertSame(5, $this->start()['next']['progress']['level']);
    }

    public function test_stopping_early_keeps_what_was_answered_and_a_chapter_without_questions_says_so(): void
    {
        $state = $this->start();
        $q = $state['next']['question'];
        $this->answer($state['session']['id'], $q['id'], $this->right($q['id']));
        $this->postJson("/api/v1/practice/sessions/{$state['session']['id']}/stop")->assertOk()->assertJsonPath('summary.answered', 1);

        $other = Unit::create(['subject_id' => $this->unit->subject_id, 'label' => 'Unit 10', 'title' => 'Waves', 'position' => 10]);
        $this->postJson('/api/v1/practice/sessions', ['kind' => 'practice', 'unit_id' => $other->id])->assertStatus(409)->assertJsonPath('code', 'practice_not_ready');
    }

    public function test_flashcards_unlock_with_the_chapter_and_return_on_a_spaced_schedule(): void
    {
        $this->assertSame([], $this->getJson('/api/v1/flashcards')->assertOk()->json('cards'));
        $this->start();
        $this->assertSame(8, $this->getJson('/api/v1/practice')->json('flashcards_due')); // new cards count before the deck is opened
        $cards = $this->getJson('/api/v1/flashcards')->assertOk()->json();
        $this->assertCount(8, $cards['cards']);
        $this->assertTrue($cards['cards'][0]['demo']);
        $first = $cards['cards'][0];
        $this->postJson('/api/v1/flashcards/review', ['item_id' => $first['item_id'], 'card' => $first['card'], 'knew' => true])->assertOk()->assertJson(['box' => 1, 'due_on' => '2026-12-15']);
        $second = $cards['cards'][1];
        $this->postJson('/api/v1/flashcards/review', ['item_id' => $second['item_id'], 'card' => $second['card'], 'knew' => false])->assertOk()->assertJson(['box' => 0, 'due_on' => '2026-12-15']);
        $this->assertCount(6, $this->getJson('/api/v1/flashcards')->json('cards'));
        $this->assertSame(6, $this->getJson('/api/v1/practice')->json('flashcards_due'));
    }

    public function test_examiner_card_lists_every_question_type_and_what_the_student_has_met(): void
    {
        $state = $this->start();
        $card = $this->getJson("/api/v1/units/{$this->unit->id}/examiner")->assertOk()->json();
        $this->assertTrue($card['ready']);
        $this->assertCount(6, $card['types']);
        $this->assertSame('Find where the image forms', $card['types'][0]['name']); // asked most in past papers first
        $this->assertSame(9, $card['types'][0]['times_asked']);
        $this->assertFalse(collect($card['types'])->firstWhere('name', 'When the object moves')['in_past_papers']);
        $this->assertCount(3, $card['traps']);
        $this->assertSame(0, collect($card['types'])->where('met', true)->count());

        $q = $state['next']['question'];
        $this->answer($state['session']['id'], $q['id'], $this->right($q['id']));
        $this->assertSame(1, collect($this->getJson("/api/v1/units/{$this->unit->id}/examiner")->json('types'))->where('met', true)->count());
    }

    public function test_practise_tab_overview_and_privacy_between_students(): void
    {
        $state = $this->start();
        $o = $this->getJson('/api/v1/practice')->assertOk()->json();
        $this->assertEquals(['unit_id' => $this->unit->id, 'questions' => 24, 'types_total' => 6, 'level' => 1], array_intersect_key($o['chapters'][0], array_flip(['unit_id', 'questions', 'types_total', 'level'])));

        Sanctum::actingAs($this->makeStudent('+919811111111'), ['study']);
        $this->getJson("/api/v1/practice/sessions/{$state['session']['id']}")->assertNotFound();
        $this->postJson("/api/v1/practice/sessions/{$state['session']['id']}/answers", ['question_id' => $state['next']['question']['id'], 'answer' => 'A'])->assertNotFound();
    }

    public function test_every_question_type_is_met_before_types_repeat(): void
    {
        AppSetting::put('practice.rules', ['session_size' => 12]);
        $state = $this->start();
        $sid = $state['session']['id'];
        $next = $state['next'];
        $patterns = [];
        for ($i = 0; $i < 12 && $next; $i++) {
            $patterns[] = Question::find($next['question']['id'])->pattern_id;
            $r = $this->answer($sid, $next['question']['id'], $this->right($next['question']['id']));
            $next = $r['next'];
        }
        $this->assertCount(6, array_unique($patterns), 'all six question types appear in one sitting');
    }

    public function test_level_rule(): void
    {
        $this->assertSame(2, Practice::nextLevel(1, true, 'sure', 0, 0, 5, 2));
        $this->assertSame(5, Practice::nextLevel(5, true, null, 0, 0, 5, 2));
        $this->assertSame(3, Practice::nextLevel(3, true, 'guess', 0, 0, 5, 2));
        $this->assertSame(3, Practice::nextLevel(3, true, 'think', 1, 0, 5, 2));
        $this->assertSame(3, Practice::nextLevel(3, false, 'sure', 0, 1, 5, 2));
        $this->assertSame(2, Practice::nextLevel(3, false, null, 0, 2, 5, 2));
        $this->assertSame(1, Practice::nextLevel(1, false, null, 0, 5, 5, 2));
    }

    public function test_due_mistakes_of_the_chapter_are_mixed_into_practice(): void
    {
        $state = $this->start();
        $q = $state['next']['question'];
        $this->answer($state['session']['id'], $q['id'], $this->wrong($q['id']));
        $this->postJson("/api/v1/practice/sessions/{$state['session']['id']}/stop")->assertOk();

        $this->travel(1)->days();
        $state = $this->start();
        $sid = $state['session']['id'];
        $next = $state['next'];
        for ($i = 0; $i < 3; $i++) {
            $this->assertFalse($next['question']['from_notebook']);
            $next = $this->answer($sid, $next['question']['id'], $this->right($next['question']['id']))['next'];
        }
        $this->assertSame($q['id'], $next['question']['id'], 'the fourth question is the due mistake');
        $this->assertTrue($next['question']['from_notebook']);
    }

    public function test_hq_sets_practice_rules(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->get('/hq/planner')->assertOk()->assertInertia(fn ($p) => $p->where('practice.session_size', 15)->where('practice.return_days', '1, 3, 7, 14'));
        $rules = ['session_size' => 20, 'revise_size' => 10, 'mistakes_size' => 10, 'max_level' => 5, 'down_after_wrong' => 2, 'mistakes_mixed_in' => 3, 'repeat_after_days' => 21, 'repeat_family_days' => 60, 'fixed_after_right' => 2];
        $this->actingAs($admin)->post('/hq/planner/practice', $rules + ['return_days' => '7, 3'])->assertSessionHasErrors('return_days');
        $this->actingAs($admin)->post('/hq/planner/practice', $rules + ['return_days' => 'soon'])->assertSessionHasErrors('return_days');
        $this->actingAs($admin)->post('/hq/planner/practice', $rules + ['return_days' => '1, 2, 5, 10, 21'])->assertSessionHasNoErrors();
        $this->assertSame(20, app(Practice::class)->rules()['session_size']);
        $this->assertSame([1, 2, 5, 10, 21], app(Mistakes::class)->rules()['return_days']);
        $this->actingAs(User::factory()->create())->post('/hq/planner/practice', $rules + ['return_days' => '1'])->assertForbidden();
    }

    public function test_offline_pack_carries_answers_for_the_phone_to_check(): void
    {
        AppSetting::put('content.publishing', ['expert_approval' => true]); // strict mode: experts approve first
        $pack = $this->getJson("/api/v1/units/{$this->unit->id}/practice-pack")->assertOk()->json();
        $this->assertCount(24, $pack['questions']);
        $this->assertSame(['session_size' => 15, 'revise_size' => 10, 'max_level' => 7, 'down_after_wrong' => 2], $pack['rules']);
        $q = collect($pack['questions'])->firstWhere('answer_type', 'single');
        $this->assertSame([Question::find($q['id'])->correctKey()], $q['answer']);
        $this->assertCount(2, $q['hint_texts']);
        $this->assertNotEmpty(collect($q['options'])->firstWhere('correct', false)['why_not']);
        $this->assertTrue($q['demo']);
        // Unapproved questions never travel.
        Question::query()->whereKey($q['id'])->update(['status' => 'in_review']);
        $this->assertCount(23, $this->getJson("/api/v1/units/{$this->unit->id}/practice-pack")->json('questions'));
    }

    public function test_offline_answers_sync_once_are_checked_again_and_feed_the_notebook(): void
    {
        $task = PlanTask::create(['student_id' => $this->student->id, 'day' => '2026-12-14', 'kind' => 'practice', 'unit_id' => $this->unit->id, 'subject' => 'Physics', 'title' => $this->unit->title, 'tracks' => ['neet'], 'minutes' => 20, 'level' => 1, 'status' => 'planned']);
        $qs = Question::query()->orderBy('level')->orderBy('id')->get();
        $answers = [
            ['client_id' => 'a1', 'question_id' => $qs[0]->id, 'answer' => $this->right($qs[0]->id), 'confidence' => 'sure', 'seconds' => 30],
            ['client_id' => 'a2', 'question_id' => $qs[1]->id, 'answer' => $this->right($qs[1]->id), 'seconds' => 30],
            // The phone said right, but it is wrong: the server's check wins.
            ['client_id' => 'a3', 'question_id' => $qs[2]->id, 'answer' => $this->wrong($qs[2]->id), 'confidence' => 'sure', 'cause' => 'trap', 'seconds' => 30],
        ];
        $body = ['sittings' => [['unit_id' => $this->unit->id, 'plan_task_id' => $task->id, 'finished' => true, 'answers' => $answers]]];
        $this->postJson('/api/v1/practice/sync', $body)->assertOk()->assertJson(['saved' => 3, 'repeats' => 0]);
        $this->postJson('/api/v1/practice/sync', $body)->assertOk()->assertJson(['saved' => 0, 'repeats' => 3]);

        $this->assertSame(3, PracticeAttempt::count());
        $this->assertSame('done', $task->fresh()->status);
        $m = Mistake::first();
        $this->assertSame([$qs[2]->id, 'trap', true], [$m->question_id, $m->cause, $m->sure_but_wrong]);
        // Two confident right answers climbed to level 3; the next online sitting starts there.
        $this->assertSame(3, $this->start()['next']['progress']['level']);

        // Questions from another chapter are ignored.
        $other = Unit::create(['subject_id' => $this->unit->subject_id, 'label' => 'Unit 10', 'title' => 'Waves', 'position' => 10]);
        $this->postJson('/api/v1/practice/sync', ['sittings' => [['unit_id' => $other->id, 'answers' => [['client_id' => 'x1', 'question_id' => $qs[3]->id, 'answer' => 'A']]]]])
            ->assertOk()->assertJson(['saved' => 0]);
    }

    public function test_a_sitting_stopped_early_offline_keeps_the_plan_task(): void
    {
        $task = PlanTask::create(['student_id' => $this->student->id, 'day' => '2026-12-14', 'kind' => 'practice', 'unit_id' => $this->unit->id, 'subject' => 'Physics', 'title' => $this->unit->title, 'tracks' => ['neet'], 'minutes' => 20, 'level' => 1, 'status' => 'planned']);
        $q = Question::query()->orderBy('id')->first();
        $this->postJson('/api/v1/practice/sync', ['sittings' => [['unit_id' => $this->unit->id, 'plan_task_id' => $task->id, 'finished' => false, 'answers' => [
            ['client_id' => 'b1', 'question_id' => $q->id, 'answer' => $this->right($q->id)],
        ]]]])->assertOk()->assertJson(['saved' => 1]);
        $this->assertSame('planned', $task->fresh()->status);
    }

    /** Sprint 18E walkthrough: a sitting with no answers claims no climb. */
    public function test_a_sitting_with_no_answers_claims_no_climb(): void
    {
        $s = PracticeSession::create(['student_id' => $this->student->id, 'unit_id' => $this->unit->id, 'kind' => 'practice', 'size' => 15, 'level' => 2, 'level_start' => 1, 'level_best' => 2, 'status' => 'active']);
        $summary = app(Practice::class)->complete($s)->summary;
        $this->assertSame(__('practice.done.empty'), $summary['message']);
        $this->assertSame([0, 1], [$summary['answered'], $summary['level_best']]);
    }
}
