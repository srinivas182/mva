<?php

namespace Tests\Feature\Content;

use App\Models\Exam;
use App\Models\PastPaper;
use App\Models\PastQuestion;
use App\Models\Question;
use App\Models\Subject;
use App\Models\TestAttempt;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\User;
use App\Services\Learning\DiagnosticEngine;
use App\Services\Media\SceneValidator;
use Database\Seeders\DemoChaptersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 20C: MVA's own solutions for past questions, solve-with-me scenes, and the JEE Main Maths demo chapter. */
class PastSolutionsTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
    }

    public function test_hq_writes_solutions_students_watch_them_and_a_disagreement_waits_for_hq(): void
    {
        $exam = Exam::query()->where('code', 'neet-ug')->firstOrFail();
        $topic = Topic::query()->whereHas('unit.subject', fn ($s) => $s->where('name', 'Physics'))->firstOrFail();
        $paper = PastPaper::query()->create(['exam_id' => $exam->id, 'year' => 2025, 'session' => null, 'source' => 'NTA', 'paper_path' => 'p.pdf', 'status' => 'tagged']);
        $good = PastQuestion::query()->create(['past_paper_id' => $paper->id, 'number' => 12, 'stem' => 'A convex lens of focal length 10 cm forms an image of an object at 30 cm. Image distance?',
            'options' => ['15 cm', '7.5 cm', '30 cm', '20 cm'], 'answer' => '15 cm', 'topic_id' => $topic->id, 'concept' => 'Lens formula']);
        $odd = PastQuestion::query()->create(['past_paper_id' => $paper->id, 'number' => 13, 'stem' => 'Power of a lens of focal length 50 cm?', 'options' => ['2 D', '0.5 D'], 'answer' => '2 D', 'topic_id' => $topic->id]);
        PastQuestion::query()->create(['past_paper_id' => $paper->id, 'number' => 14, 'stem' => 'No key yet', 'options' => [], 'answer' => null, 'topic_id' => $topic->id]);

        Http::fake(['*/v1/past/solve' => function ($request) {
            $agrees = str_contains($request['stem'], 'convex');

            return Http::response(['steps' => ['1/v − 1/u = 1/f', '1/v = 1/10 − 1/30 = 1/15', 'Answer: 15 cm'], 'trap' => 'Taking u as +30 cm', 'agrees_with_key' => $agrees]);
        }]);
        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->post("/hq/papers/{$paper->id}/solve")->assertSessionHas('success');
        $this->assertSame('ready', $good->fresh()->solution_status);
        $this->assertSame('needs_review', $odd->fresh()->solution_status); // disagrees with the key: HQ first
        $this->assertNull(PastQuestion::query()->where('number', 14)->first()->solution_status); // no key, no solution

        $asha = $this->student('+919811111111', 'Asha');
        Sanctum::actingAs($asha, ['study']);
        $list = $this->getJson("/api/v1/units/{$topic->unit_id}/past-questions")->assertOk();
        $this->assertCount(3, $list->json('questions'));
        $this->assertTrue(collect($list->json('questions'))->firstWhere('number', 12)['video']);
        $scene = $this->getJson("/api/v1/past-questions/{$good->id}/scene")->assertOk()->assertJsonPath('teacher', 'Kanad');
        $this->assertCount(3, $scene->json('scenes')); // question, working, trap
        foreach ($scene->json('scenes') as $s) {
            $this->assertSame([], app(SceneValidator::class)->validate($s['doc']));
        }
        $this->getJson("/api/v1/past-questions/{$odd->id}/scene")->assertNotFound();

        // HQ fixes and approves the one that disagreed; now students can watch it.
        $this->actingAs($hq)->put("/hq/past-questions/{$odd->id}/solution", ['steps' => ['P = 1/f in metres', 'f = 0.5 m', 'P = 2 D'], 'trap' => 'Using f in cm'])->assertSessionHasNoErrors();
        Sanctum::actingAs($asha, ['study']);
        $this->getJson("/api/v1/past-questions/{$odd->id}/scene")->assertOk();
    }

    public function test_a_submitted_test_question_has_a_solve_scene_with_the_students_own_trap(): void
    {
        $exam = Exam::query()->where('code', 'neet-ug')->firstOrFail();
        $topic = Topic::query()->firstOrFail();
        $q = Question::query()->create(['topic_id' => $topic->id, 'level' => 2, 'answer_type' => 'single', 'stem' => 'Which is a vector?', 'status' => 'approved', 'source' => 'demo',
            'options' => [['label' => 'A', 'text' => 'Velocity', 'is_correct' => true], ['label' => 'B', 'text' => 'Speed', 'is_correct' => false, 'why_tempting' => 'Speed sounds like velocity but has no direction.']],
            'solution_steps' => ['A vector has size and direction', 'Velocity has a direction'], 'estimated_seconds' => 40]);
        $asha = $this->student('+919811111111', 'Asha');
        $a = TestAttempt::query()->create(['student_id' => $asha->id, 'exam_id' => $exam->id, 'kind' => 'chapter', 'title' => 'Chapter test', 'minutes' => 20,
            'paper' => ['sections' => [['subject' => 'Physics', 'question_ids' => [$q->id]]], 'marking' => ['right' => 4, 'wrong' => -1]],
            'started_at' => now(), 'deadline_at' => now()->addMinutes(20), 'status' => 'in_progress', 'max_score' => 4]);
        $a->responses()->create(['question_id' => $q->id, 'position' => 1, 'answer' => ['value' => 'B']]);
        Sanctum::actingAs($asha, ['study']);
        $this->getJson("/api/v1/tests/{$a->id}/questions/{$q->id}/scene")->assertNotFound(); // not yet submitted
        $a->update(['status' => 'submitted', 'submitted_at' => now()]);
        $r = $this->getJson("/api/v1/tests/{$a->id}/questions/{$q->id}/scene")->assertOk();
        $this->assertSame('Speed sounds like velocity but has no direction.', $r->json('scenes.2.narration'));
        Sanctum::actingAs($this->student('+919822222222', 'Ravi'), ['study']);
        $this->getJson("/api/v1/tests/{$a->id}/questions/{$q->id}/scene")->assertNotFound();
    }

    public function test_the_jee_main_maths_demo_chapter_has_all_seven_levels_and_numerical_answers(): void
    {
        $jee = Exam::query()->firstOrCreate(['code' => 'jee-main'], ['name' => 'JEE Main']);
        $maths = Subject::create(['exam_id' => $jee->id, 'name' => 'Mathematics', 'position' => 3]);
        Unit::create(['subject_id' => $maths->id, 'label' => 'Unit 2', 'title' => 'Complex numbers and quadratic equations', 'position' => 2]);
        (new DemoChaptersSeeder)->run();
        $questions = Question::query()->whereHas('topic', fn ($t) => $t->where('title', 'like', 'Quadratic%'))->get();
        $this->assertEqualsCanonicalizing([1, 2, 3, 4, 5, 6, 7], $questions->pluck('level')->unique()->values()->all());
        $numerical = $questions->where('answer_type', 'numerical');
        $this->assertCount(6, $numerical);
        $this->assertSame(40.0, (float) $numerical->firstWhere('level', 3)->numerical_answer);
        $this->assertTrue(DiagnosticEngine::isCorrect($numerical->firstWhere('level', 3), '40'));
        $this->assertFalse(DiagnosticEngine::isCorrect($numerical->firstWhere('level', 3), '41'));
    }
}
