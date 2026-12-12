<?php

namespace Tests\Feature\Content;

use App\Models\PastPaper;
use App\Models\PastQuestion;
use App\Models\Pattern;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsCurriculum;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

class PastPaperTest extends TestCase
{
    use BuildsCurriculum, FakesAiMedia, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->fakeAiMedia();
    }

    public function test_upload_extracts_matches_answers_and_tags_questions(): void
    {
        $exam = $this->examWithCurriculum();
        $topic = $this->topicTitled($exam, 'Thin lens');
        Pattern::create(['topic_id' => $topic->id, 'code' => 'lens', 'name' => 'Lens formula numericals', 'source' => 'ai']);
        $admin = User::factory()->hqAdmin()->create();

        $this->actingAs($admin)->post("/hq/exams/{$exam->id}/papers", [
            'year' => 2024, 'session' => 'Main', 'source' => 'NTA',
            'paper' => UploadedFile::fake()->create('paper.pdf', 300, 'application/pdf'),
            'answer_key' => UploadedFile::fake()->create('key.pdf', 50, 'application/pdf'),
        ])->assertRedirect();

        $paper = PastPaper::sole();
        $this->assertSame('tagged', $paper->status);
        $this->assertSame([2, 1, 1], [$paper->question_count, $paper->needs_review_count, $paper->tagged_count]);
        $q1 = PastQuestion::firstWhere('number', 1);
        $this->assertSame('1', $q1->answer);
        $this->assertSame($topic->id, $q1->topic_id, 'two-stage tagging found the lens topic');
        $this->assertSame(3, $q1->difficulty);
        $this->assertSame(1, Pattern::firstWhere('code', 'lens')->past_frequency);
        $this->assertTrue(Pattern::firstWhere('code', 'lens')->seen_in_past_papers);

        $this->get("/hq/papers/{$paper->id}")->assertOk()->assertInertia(fn ($page) => $page->component('hq/papers/show')->has('questions', 2));
    }

    public function test_hq_completes_a_question_the_reader_could_not(): void
    {
        $exam = $this->examWithCurriculum();
        $topic = $this->topicTitled($exam, 'Cell theory');
        $paper = $exam->pastPapers()->create(['year' => 2023, 'session' => 'Main', 'paper_path' => 'p.pdf', 'status' => 'tagged']);
        $q = PastQuestion::create(['past_paper_id' => $paper->id, 'number' => 7, 'stem' => 'See figure', 'needs_review' => true]);

        $this->actingAs(User::factory()->hqAdmin()->create())->put("/hq/past-questions/{$q->id}", [
            'stem' => 'Which structure in the figure is the nucleolus?', 'options' => ['A', 'B', 'C', 'D'], 'answer' => '3',
            'topic_id' => $topic->id, 'pattern_name' => 'Diagram labelling', 'difficulty' => 2,
        ])->assertRedirect();

        $q->refresh();
        $this->assertFalse($q->needs_review);
        $this->assertSame('hq', $q->tagged_by);
        $this->assertSame($topic->id, $q->topic_id);
        $this->assertSame(0, $paper->fresh()->needs_review_count);
    }

    public function test_same_paper_cannot_be_uploaded_twice(): void
    {
        $exam = $this->examWithCurriculum();
        $exam->pastPapers()->create(['year' => 2024, 'session' => 'Main', 'paper_path' => 'p.pdf']);
        $this->actingAs(User::factory()->hqAdmin()->create())->post("/hq/exams/{$exam->id}/papers", [
            'year' => 2024, 'session' => 'Main', 'paper' => UploadedFile::fake()->create('paper.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('session');
    }
}
