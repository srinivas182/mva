<?php

namespace Tests\Feature\Studio;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Jobs\GenerateQuestions;
use App\Models\ContentItem;
use App\Models\Exam;
use App\Models\GenerationRun;
use App\Models\Pattern;
use App\Models\Question;
use App\Models\StudioRun;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\Unit;
use App\Models\UsageEvent;
use App\Models\User;
use App\Services\Content\ContentGenerator;
use App\Services\Costs\Usage;
use App\Services\Studio\Production;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

/** Sprint 28C: estimate → run with a budget cap → publish chapter. */
class StudioProductionTest extends TestCase
{
    use FakesAiMedia, RefreshDatabase;

    private Unit $unit;

    private Topic $done;

    private Topic $empty;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAiMedia();
        $this->admin = User::factory()->hqAdmin()->create();
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG', 'settings' => []]);
        $this->unit = Unit::create(['subject_id' => Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1])->id, 'label' => '9', 'title' => 'Ray optics', 'position' => 1]);
        $g1 = TopicGroup::create(['subject' => 'Physics', 'title' => 'Thin lens']);
        $this->done = Topic::create(['unit_id' => $this->unit->id, 'topic_group_id' => $g1->id, 'title' => 'Thin lens formula', 'position' => 1]);
        $this->empty = Topic::create(['unit_id' => $this->unit->id, 'topic_group_id' => TopicGroup::create(['subject' => 'Physics', 'title' => 'Mirrors'])->id, 'title' => 'Mirror formula', 'position' => 2]);
        foreach (['notes', 'key_formulas', 'flashcards', 'examiner_card', 'tips', 'traps'] as $type) {
            ContentItem::create(['topic_group_id' => $g1->id, 'type' => ContentType::from($type), 'status' => ReviewStatus::InReview, 'body' => ['items' => ['x'], 'markdown' => 'x', 'cards' => []]]);
        }
        $pattern = Pattern::create(['topic_id' => $this->done->id, 'code' => 'P1', 'name' => 'Find v', 'is_active' => true, 'source' => 'ai']);
        foreach (range(1, 5) as $level) {
            foreach (range(1, 5) as $n) {
                Question::create(['topic_id' => $this->done->id, 'pattern_id' => $pattern->id, 'level' => $level, 'answer_type' => 'single', 'stem' => "Q{$level}{$n}",
                    'status' => ReviewStatus::InReview, 'checks' => ['independent_solve' => ['passed' => true], 'duplicate' => ['passed' => true]]]);
            }
        }
        Question::query()->where('stem', 'Q11')->update(['flagged' => true]);
    }

    public function test_the_estimate_counts_only_what_is_missing(): void
    {
        $this->actingAs($this->admin)->get("/studio/chapters/{$this->unit->id}")->assertOk()->assertInertia(fn ($p) => $p
            ->where('production.estimate.rows.0.title', 'Thin lens formula')
            ->where('production.estimate.rows.0.pack', false)
            ->where('production.estimate.rows.0.questions', 0)
            ->where('production.estimate.rows.0.parts', 6)
            ->where('production.estimate.rows.1.pack', true)
            ->where('production.estimate.rows.1.levels', [1, 2, 3, 4, 5])
            ->where('production.estimate.rows.1.per_level', 2) // 5 per level ÷ 4 assumed patterns, rounded up
            ->where('production.estimate.rows.1.questions', 40)
            ->where('production.estimate.rows.1.minutes_en', 30)
            ->where('production.estimate.rows.1.minutes_kn', 0) // Kannada videos are switched off
            ->where('production.estimate.prices.voice_name', 'Sarvam bulbul:v3 (list price)')
            ->where('production.publishable.items', 6)
            ->where('production.publishable.questions', 24)
            ->where('production.publishable.blocked', 1));

        // Prices: 40 questions × (2500 in, 2000 out) + pack (6000, 9000) + 6 parts × (5000, 5000) at $2/$10 per million, ₹86 a dollar.
        $rows = app(Production::class)->estimate(Topic::query()->with('unit.subject.exam')->whereKey($this->empty->id)->get())['rows'];
        $this->assertEqualsWithDelta((40 * 0.025 + 0.102 + 6 * 0.06) * 86, $rows[0]['ai'], 0.05);
        $this->assertEqualsWithDelta(30 * 850 / 1e6 * 3000, $rows[0]['voice'], 0.01); // Sarvam v3 ₹30 per 10,000 characters
        $this->assertNull($rows[0]['render']); // no render rate entered yet
    }

    public function test_a_run_needs_a_budget_above_the_estimate_and_tags_its_usage(): void
    {
        $this->actingAs($this->admin)->post("/studio/chapters/{$this->unit->id}/run", ['topic_ids' => [$this->empty->id], 'budget' => 1])
            ->assertSessionHasErrors('budget');
        $this->assertSame(0, StudioRun::count());

        $this->post("/studio/chapters/{$this->unit->id}/run", ['topic_ids' => [$this->empty->id, $this->done->id], 'budget' => 500])->assertSessionHasNoErrors();
        $run = StudioRun::query()->sole();
        $this->assertSame([$this->done->id, $this->empty->id], collect($run->topic_ids)->sort()->values()->all());
        $jobs = GenerationRun::query()->where('options->studio_run_id', $run->id)->get();
        $this->assertCount(2, $jobs);
        $this->assertFalse($jobs->firstWhere('topic_id', $this->done->id)->options['questions'], 'a topic with enough questions gets none');
        $this->assertSame([1, 2, 3, 4, 5], $jobs->firstWhere('topic_id', $this->empty->id)->options['levels']);
        $this->assertGreaterThan(0, Question::query()->where('topic_id', $this->empty->id)->count());

        Usage::tagged($run->source(), fn () => Usage::add('ai', 'production', 'claude-sonnet-5-5', 'tokens_out', 1_000_000));
        $this->assertSame($run->source(), UsageEvent::query()->where('quantity', 1_000_000)->value('source'));
        $this->assertEqualsWithDelta(860, app(Production::class)->spent($run), 0.01);
    }

    public function test_jobs_stop_once_the_run_reaches_its_budget(): void
    {
        $run = StudioRun::create(['unit_id' => $this->unit->id, 'topic_ids' => [$this->empty->id], 'estimate' => ['text' => 50], 'budget' => 100, 'started_by' => $this->admin->id]);
        $gen = GenerationRun::create(['topic_id' => $this->empty->id, 'status' => 'running', 'options' => ['studio_run_id' => $run->id], 'jobs_total' => 1]);
        $pattern = Pattern::create(['topic_id' => $this->empty->id, 'code' => 'M1', 'name' => 'Find f', 'is_active' => true, 'source' => 'ai']);
        UsageEvent::create(['category' => 'ai', 'purpose' => 'production', 'provider' => 'claude-sonnet-5-5', 'unit' => 'tokens_out', 'quantity' => 200_000, 'day' => now()->toDateString(), 'source' => $run->source()]);

        (new GenerateQuestions($gen->id, $pattern->id, 1, 2))->handle(app(ContentGenerator::class));
        $this->assertSame(0, Question::query()->where('topic_id', $this->empty->id)->count());
        $this->assertSame('stopped', $run->fresh()->status);
        $this->assertSame(1, $gen->fresh()->jobs_done);
    }

    public function test_publish_approves_what_passed_its_checks_and_only_hq_can_run_or_publish(): void
    {
        $this->actingAs(User::factory()->expert(['Physics'])->create())->post("/studio/chapters/{$this->unit->id}/publish")->assertForbidden();
        $this->post("/studio/chapters/{$this->unit->id}/run", ['topic_ids' => [$this->empty->id], 'budget' => 500])->assertForbidden();
        $this->get("/studio/chapters/{$this->unit->id}")->assertInertia(fn ($p) => $p->missing('production'));

        $this->actingAs($this->admin)->post("/studio/chapters/{$this->unit->id}/publish")->assertSessionHasNoErrors();
        $this->assertSame(24, Question::query()->where('status', ReviewStatus::Approved)->count());
        $this->assertSame(ReviewStatus::InReview, Question::query()->where('stem', 'Q11')->sole()->status, 'a flagged question waits for a person');
        $this->assertSame(6, ContentItem::query()->where('status', ReviewStatus::Approved)->count());
        $this->assertNotNull($this->unit->fresh()->published_at);
    }
}
