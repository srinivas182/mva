<?php

namespace Tests\Feature\Content;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\GenerationRun;
use App\Models\Pattern;
use App\Models\Question;
use App\Models\User;
use App\Services\Content\ContentGenerator;
use App\Services\Content\QuestionChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsCurriculum;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

class GenerationTest extends TestCase
{
    use BuildsCurriculum, FakesAiMedia, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAiMedia();
    }

    public function test_generation_covers_every_pattern_at_every_level_and_lands_in_review(): void
    {
        $exam = $this->examWithCurriculum();
        $topic = $this->topicTitled($exam, 'Thin lens');

        $this->actingAs(User::factory()->hqAdmin()->create())
            ->post('/hq/generation', ['topic_ids' => [$topic->id], 'per_level' => 2, 'include_pack' => true])
            ->assertRedirect();

        $run = GenerationRun::sole();
        $this->assertSame('completed', $run->status);
        $this->assertSame('test-ai', $run->provider);
        $this->assertSame(2, Pattern::where('topic_id', $topic->id)->count());
        // 2 patterns × 7 levels × 2 questions (Sprint 19F: seven levels)
        $this->assertSame(28, Question::where('topic_id', $topic->id)->count());
        $this->assertSame(28, $run->questions_created);
        foreach ([1, 2, 3, 4, 5, 6, 7] as $level) {
            $this->assertSame(4, Question::where('level', $level)->count());
        }
        $this->assertSame(0, Question::where('status', '!=', ReviewStatus::InReview)->count(), 'nothing is approved automatically');
        $this->assertSame(0, Question::where('flagged', true)->count());

        $types = ContentItem::pluck('type')->map->value->sort()->values()->all();
        $this->assertSame(collect(ContentType::cases())->map->value->sort()->values()->all(), $types);
        $this->assertTrue(ContentItem::firstWhere('type', ContentType::Notes)->checks['readability']['passed']);

        $q = Question::first();
        $this->assertSame(['independent_solve', 'duplicate', 'syllabus', 'readability', 'checked_at'], array_keys($q->checks));
        $this->assertSame(1, $q->versions()->count());
    }

    public function test_linked_topics_share_one_topic_pack(): void
    {
        $neet = $this->examWithCurriculum('neet-ug', 'NEET UG');
        $jee = $this->examWithCurriculum('jee-main', 'JEE Main', ['subjects' => [
            ['name' => 'Physics', 'units' => [['title' => 'Optics', 'text' => '', 'topics' => [['title' => 'Thin lens formula and lens maker formula']]]]],
        ]]);
        $generator = app(ContentGenerator::class);
        $generator->start($this->topicTitled($neet, 'Thin lens'), null, ['levels' => [1], 'per_level' => 1]);
        $generator->start($this->topicTitled($jee, 'Thin lens'), null, ['levels' => [1], 'per_level' => 1]);

        $this->assertSame(8, ContentItem::count(), 'pack (with its mind map, Sprint 28D) made once for the group');
        $this->assertSame(4, Question::count(), 'each exam gets its own questions');
    }

    public function test_failed_independent_solve_flags_the_question(): void
    {
        $this->solveMatches = false;
        $exam = $this->examWithCurriculum();
        app(ContentGenerator::class)->start($this->topicTitled($exam, 'Thin lens'), null, ['levels' => [3], 'per_level' => 1, 'include_pack' => false]);

        $q = Question::first();
        $this->assertTrue($q->flagged);
        $this->assertFalse($q->checks['independent_solve']['passed']);
        $this->assertSame('B', $q->checks['independent_solve']['answer']);
        $this->assertSame(0, ContentItem::count());
    }

    public function test_reading_level_is_advice_never_a_failure(): void
    {
        $this->readable = false;
        $exam = $this->examWithCurriculum();
        $topic = $this->topicTitled($exam, 'Thin lens');
        $q = Question::create(['topic_id' => $topic->id, 'level' => 1, 'stem' => 'Electromagnetic radiation question', 'options' => [['label' => 'A', 'text' => 'x', 'is_correct' => true]], 'hints' => ['h'], 'solution_steps' => ['s'], 'status' => ReviewStatus::InReview]);

        app(QuestionChecker::class)->run($q);

        $this->assertTrue($q->fresh()->checks['readability']['passed']);
        $this->assertSame(['Hard to read'], $q->fresh()->checks['readability']['tips']);
        $this->assertFalse($q->fresh()->flagged);
    }

    public function test_near_duplicate_questions_are_flagged(): void
    {
        $exam = $this->examWithCurriculum();
        $topic = $this->topicTitled($exam, 'Thin lens');
        $options = [['label' => 'A', 'text' => '20 cm', 'is_correct' => true], ['label' => 'B', 'text' => '10 cm', 'is_correct' => false, 'why_tempting' => 'x']];
        $make = fn (string $stem) => Question::create([
            'topic_id' => $topic->id, 'level' => 2, 'stem' => $stem, 'options' => $options, 'hints' => ['h'],
            'solution_steps' => ['s'], 'status' => ReviewStatus::InReview,
        ]);
        $make('An object is placed 20 cm in front of a convex lens of focal length 10 cm. Find the image distance.');
        $copy = $make('An object is placed 20 cm in front of a convex lens of focal length 10 cm. Find the image distance!');

        app(QuestionChecker::class)->run($copy);

        $this->assertTrue($copy->fresh()->flagged);
        $this->assertSame('question', $copy->fresh()->checks['duplicate']['similar_to']['type']);
    }

    public function test_ai_service_errors_fail_the_run_with_a_message(): void
    {
        $this->patternsError = 'AI provider error 401';
        $exam = $this->examWithCurriculum();

        try {
            app(ContentGenerator::class)->start($this->topicTitled($exam, 'Thin lens'), null);
        } catch (\RuntimeException) {
            // sync queue rethrows after failed() runs
        }

        $run = GenerationRun::sole();
        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('401', $run->error);
    }

    public function test_topic_page_shows_coverage_grid(): void
    {
        $exam = $this->examWithCurriculum();
        $topic = $this->topicTitled($exam, 'Thin lens');
        app(ContentGenerator::class)->start($topic, null, ['levels' => [1, 5], 'per_level' => 1, 'include_pack' => false]);
        $pattern = Pattern::where('topic_id', $topic->id)->first();

        $this->actingAs(User::factory()->hqAdmin()->create())->get("/hq/topics/{$topic->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->component('hq/topics/show')
                ->has('patterns', 2)
                ->where('patterns.0.coverage.1.in_review', 1)
                ->where('patterns.0.coverage.5.in_review', 1)
                ->has('questions', 4));

        $this->get("/hq/exams/{$exam->id}/patterns")->assertOk()
            ->assertInertia(fn ($page) => $page->component('hq/exams/patterns')
                ->where('subjects.0.units.0.topics.0.patterns.0.levels.1.waiting', 1));
        $this->assertNotNull($pattern);
    }
}
