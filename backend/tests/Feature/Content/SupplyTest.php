<?php

namespace Tests\Feature\Content;

use App\Enums\ReviewStatus;
use App\Jobs\GenerateTopicContent;
use App\Models\AppSetting;
use App\Models\GenerationRun;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\QuestionTemplate;
use App\Models\Student;
use App\Models\SupplyRun;
use App\Models\Topic;
use App\Models\User;
use App\Services\Content\QuestionSupply;
use App\Services\Learning\Practice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BuildsCollege;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

class SupplyTest extends TestCase
{
    use BuildsCollege, FakesAiMedia, RefreshDatabase;

    private Topic $topic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        $this->fakeAiMedia();
        Queue::fake();
        $this->topic = $this->units['Physics']->topics()->first();
    }

    private function practised(Student $s, array $questionIds): void
    {
        $unit = $this->units['Physics'];
        $session = PracticeSession::create(['student_id' => $s->id, 'unit_id' => $unit->id, 'kind' => 'practice', 'size' => 15, 'level' => 2, 'status' => 'active']);
        foreach ($questionIds as $id) {
            PracticeAttempt::create(['practice_session_id' => $session->id, 'student_id' => $s->id, 'unit_id' => $unit->id, 'question_id' => $id, 'level' => 1, 'correct' => true]);
        }
    }

    private function cell(string $subject, int $level): array
    {
        return app(QuestionSupply::class)->cells()->first(fn ($c) => $c['subject'] === $subject && $c['level'] === $level);
    }

    public function test_cells_count_what_a_typical_active_student_has_not_seen(): void
    {
        // 15 questions per chapter, levels 1–5: three per level.
        $this->assertSame([3, 0, 3, true], array_values(array_intersect_key($this->cell('Physics', 1), array_flip(['published', 'active', 'unseen', 'thin']))));
        $l1 = Question::query()->where('topic_id', $this->topic->id)->where('level', 1)->orderBy('id')->pluck('id');
        $this->practised($this->student('+919800000001', 'Asha'), $l1->take(2)->all());
        $this->practised($this->student('+919800000002', 'Ravi'), $l1->take(1)->all());
        $l2 = Question::query()->where('topic_id', $this->topic->id)->where('level', 2)->value('id');
        $this->practised($this->student('+919800000003', 'Meena'), [$l2]); // active in the chapter, nothing seen at level 1
        $c = $this->cell('Physics', 1);
        $this->assertSame([3, 2], [$c['active'], $c['unseen']]); // unseen 1, 2 and 3: the median is 2
        AppSetting::put('supply.rules', ['buffer' => 2]);
        $this->assertFalse($this->cell('Physics', 1)['thin']);
        $this->assertTrue($this->cell('Physics', 3)['next_level']); // students are at level 2, so level 3 comes first
    }

    public function test_refill_uses_templates_first_then_ai_within_the_budget(): void
    {
        QuestionTemplate::create(['topic_id' => $this->topic->id, 'level' => 1, 'answer_type' => 'single', 'status' => 'approved', 'origin' => 'manual', 'body' => [
            'stem' => 'A stone is dropped from a height of {h} m. Taking g = {g} m/s², find its speed just before it hits the ground.',
            'variables' => [['name' => 'h', 'min' => 5, 'max' => 80, 'step' => 5], ['name' => 'g', 'choices' => [9.8, 10]]],
            'answer' => ['expr' => 'sqrt(2*g*h)', 'decimals' => 1, 'unit' => 'm/s'],
            'distractors' => [['expr' => '2*g*h', 'why_tempting' => 'No square root'], ['expr' => 'sqrt(g*h)', 'why_tempting' => 'Dropped the 2'], ['expr' => 'g*sqrt(h)', 'why_tempting' => 'v = gt mix-up']],
            'hints' => ['u = 0'], 'solution' => ['v = {=sqrt(2*g*h):1} m/s'],
        ]]);
        AppSetting::put('supply.rules', ['buffer' => 6, 'ai_budget_inr' => 10, 'inr_per_ai_question' => 1]);

        $run = app(QuestionSupply::class)->refill();
        $this->assertSame(15, $run->thin_cells); // 3 chapters × 5 levels, 3 questions each
        $this->assertSame(3, $run->from_templates); // Physics L1 needed 3 more
        $this->assertSame(3, Question::query()->whereNotNull('template_id')->where('status', ReviewStatus::Approved)->count());
        $this->assertSame(9, $run->ai_requested); // ₹10 budget at ₹1 a question: three runs of 3
        $this->assertLessThanOrEqual(10, $run->estimate_inr);
        $this->assertSame(3, GenerationRun::query()->where('origin', 'supply')->count());
        Queue::assertPushed(GenerateTopicContent::class, 3);
        $this->assertSame(0, $this->cell('Physics', 1)['deficit']);

        AppSetting::put('supply.rules', ['buffer' => 6, 'enabled' => 0]);
        $this->artisan('mva:question-supply')->assertExitCode(0);
        $this->assertSame(0, SupplyRun::query()->latest('id')->first()->ai_requested);
    }

    public function test_hq_sees_the_supply_and_sets_the_rules(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->get('/hq/supply')->assertOk()->assertInertia(fn ($page) => $page
            ->component('hq/supply/index')->where('summary.thin', 15)->has('cells', 15));
        $this->post('/hq/supply/rules', ['enabled' => true, 'buffer' => 2, 'active_days' => 30, 'ai_budget_inr' => 500, 'inr_per_ai_question' => 2, 'max_cells' => 10])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, app(QuestionSupply::class)->rules()['buffer']);
        $this->get('/hq/supply')->assertInertia(fn ($page) => $page->where('summary.thin', 0));
        $this->post('/hq/supply/rules', ['enabled' => true, 'buffer' => 0])->assertSessionHasErrors(['buffer', 'active_days']);
        $this->post('/hq/supply/refill')->assertRedirect();
        $this->assertSame(1, SupplyRun::query()->count());
        $this->actingAs($this->lecturer)->get('/hq/supply')->assertForbidden();
    }

    public function test_gargi_cheers_when_a_chapter_is_nearly_worked_through(): void
    {
        for ($i = 0; $i < 20; $i++) {
            Question::create(['topic_id' => $this->topic->id, 'level' => 2, 'answer_type' => 'single', 'stem' => "Extra question about vectors number {$i} with its own wording",
                'options' => [['label' => 'A', 'text' => 'right', 'is_correct' => true], ['label' => 'B', 'text' => 'wrong', 'is_correct' => false, 'why_tempting' => 'x']],
                'hints' => ['h'], 'solution_steps' => ['s'], 'concept' => 'c', 'estimated_seconds' => 60, 'status' => ReviewStatus::Approved]);
        }
        $student = $this->student('+919800000004', 'Kiran');
        $ids = Question::query()->where('topic_id', $this->topic->id)->orderBy('id')->pluck('id');
        $this->practised($student, $ids->take(25)->all());
        $supply = app(QuestionSupply::class);
        $this->assertNull($supply->cheerFor($student, $this->units['Physics']->id));
        $this->practised($student, $ids->slice(25, 6)->all());
        $this->assertStringContainsString('Fresh questions are on the way', $supply->cheerFor($student, $this->units['Physics']->id));

        $s = PracticeSession::query()->where('student_id', $student->id)->latest('id')->first();
        $this->assertStringContainsString('Fresh questions', app(Practice::class)->complete($s)->summary['cheer']);
    }
}
