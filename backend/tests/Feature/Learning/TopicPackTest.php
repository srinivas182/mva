<?php

namespace Tests\Feature\Learning;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\Question;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Services\Learning\TopicPack;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 19A: the topic pack — items with progress, branded notes PDF, a topic test of fresh questions. */
class TopicPackTest extends TestCase
{
    use BuildsCollege, RefreshDatabase;

    private Student $ravi;

    private Topic $topic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
        $this->ravi = $this->student('+919800000011', 'Ravi');
        Sanctum::actingAs($this->ravi, ['study']);
        $this->topic = $this->units['Physics']->topics()->first();
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'Physics topic']);
        $this->topic->update(['topic_group_id' => $group->id]);
        $item = fn (ContentType $t, array $body) => ContentItem::create(['topic_group_id' => $group->id, 'topic_id' => $this->topic->id, 'type' => $t, 'status' => ReviewStatus::Approved, 'body' => $body]);
        $item(ContentType::Notes, ['markdown' => "## Thin lens\nA convex lens **converges** light.<script>alert(1)</script>"]);
        $item(ContentType::KeyFormulas, ['items' => ['1/v - 1/u = 1/f']]);
        $item(ContentType::Traps, ['items' => [['trap' => 'Sign of u', 'why_students_fall' => 'Forget direction', 'how_to_avoid' => 'Measure from the lens']]]);
        $item(ContentType::Tips, ['items' => ['Draw the ray diagram first']]);
        $item(ContentType::ExaminerCard, ['what_gets_asked' => ['Image position'], 'common_traps' => [], 'time_savers' => []]);
        $item(ContentType::Flashcards, ['cards' => [['front' => 'Lens formula', 'back' => '1/v - 1/u = 1/f']]]);
        // A second topic in the same chapter: the topic test must never take from it.
        $other = Topic::create(['unit_id' => $this->topic->unit_id, 'title' => 'Other topic', 'position' => 2]);
        foreach (range(1, 5) as $i) {
            Question::create(['topic_id' => $other->id, 'level' => 2, 'answer_type' => 'single', 'stem' => "Other Q{$i}", 'options' => [['label' => 'A', 'text' => 'x', 'is_correct' => true], ['label' => 'B', 'text' => 'y', 'is_correct' => false]],
                'hints' => ['h'], 'solution_steps' => ['s'], 'concept' => 'c', 'estimated_seconds' => 60, 'status' => ReviewStatus::Approved]);
        }
    }

    public function test_pack_lists_every_item_and_ticks_off_what_was_read(): void
    {
        $pack = $this->getJson("/api/v1/topics/{$this->topic->id}/pack")->assertOk()->json();
        $this->assertSame(['1/v - 1/u = 1/f'], $pack['formulas']['items']);
        $this->assertSame(1, $pack['flashcards']['count']);
        $this->assertSame('Sign of u', $pack['traps']['items'][0]['trap']);
        $this->assertSame(15, array_sum(array_column($pack['practice']['levels'], 'questions')));
        $this->assertTrue($pack['test']['ready']);
        $this->assertSame(['done' => 0, 'total' => 7], $pack['progress']);

        $this->postJson("/api/v1/topics/{$this->topic->id}/pack/done", ['item' => 'notes'])->assertOk()->assertJsonPath('progress.done', 1);
        $this->postJson("/api/v1/topics/{$this->topic->id}/pack/done", ['item' => 'notes'])->assertOk()->assertJsonPath('progress.done', 1);
        $this->postJson("/api/v1/topics/{$this->topic->id}/pack/done", ['item' => 'videos'])->assertStatus(422);
        $this->getJson("/api/v1/units/{$this->topic->unit_id}/topics")->assertOk()->assertJsonPath('topics.0.progress.done', 1)->assertJsonCount(2, 'topics');
    }

    public function test_notes_pdf_is_branded_signed_and_strips_html(): void
    {
        $data = app(TopicPack::class)->pdfData($this->topic, $this->ravi);
        $this->assertStringContainsString('<strong>converges</strong>', $data['html']);
        $this->assertStringNotContainsString('<script', $data['html']);

        $url = $this->getJson("/api/v1/topics/{$this->topic->id}/pack")->json('notes.pdf_url');
        $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(preg_replace('/signature=[^&]+/', 'signature=bad', $url))->assertForbidden();
    }

    public function test_topic_test_takes_ten_fresh_questions_from_the_topic_only(): void
    {
        $paper = $this->postJson('/api/v1/tests', ['kind' => 'topic', 'topic_id' => $this->topic->id])->assertOk()->json('test');
        $attempt = TestAttempt::findOrFail($paper['id']);
        $this->assertSame([$this->topic->id, 'topic'], [$attempt->topic_id, $attempt->kind]);
        $ids = collect($attempt->paper['sections'])->flatMap(fn ($s) => $s['question_ids']);
        $this->assertCount(10, $ids);
        $this->assertSame([$this->topic->id], Question::query()->whereIn('id', $ids)->distinct()->pluck('topic_id')->all());
        // Asking again resumes the open topic test.
        $this->assertSame($attempt->id, $this->postJson('/api/v1/tests', ['kind' => 'topic', 'topic_id' => $this->topic->id])->json('test.id'));
    }
}
