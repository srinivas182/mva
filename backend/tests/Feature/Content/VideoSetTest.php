<?php

namespace Tests\Feature\Content;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\Exam;
use App\Models\Pattern;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\Unit;
use App\Services\Content\VideoSet;
use App\Services\Learning\LessonCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

/** Sprint 18B: six short chunks per topic, solve-with-me per question type, played in order. */
class VideoSetTest extends TestCase
{
    use FakesAiMedia, RefreshDatabase;

    private Topic $topic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAiMedia();
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $subject = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        $unit = Unit::create(['subject_id' => $subject->id, 'label' => 'Unit 1', 'title' => 'Ray optics', 'position' => 1]);
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'Thin lenses']);
        $this->topic = Topic::create(['unit_id' => $unit->id, 'topic_group_id' => $group->id, 'title' => 'Thin lenses', 'position' => 1]);
        Pattern::create(['topic_id' => $this->topic->id, 'code' => 'lens', 'name' => 'Lens formula numericals', 'is_active' => true, 'past_frequency' => 4]);
        Pattern::create(['topic_id' => $this->topic->id, 'code' => 'power', 'name' => 'Power of a lens', 'is_active' => true, 'past_frequency' => 2]);
        Pattern::create(['topic_id' => $this->topic->id, 'code' => 'old', 'name' => 'Retired type', 'is_active' => false]);
    }

    public function test_generate_makes_every_chunk_once_with_a_solve_per_active_type(): void
    {
        $sets = app(VideoSet::class);
        $this->assertSame(7, $sets->generate($this->topic)); // concept, examiner, 2 × solve, tricks, traps, recap
        $kinds = $sets->existing($this->topic)->map(fn ($i) => VideoSet::kindOf($i))->countBy()->all();
        $this->assertSame(['concept' => 1, 'examiner' => 1, 'solve' => 2, 'tricks' => 1, 'traps' => 1, 'recap' => 1], $kinds);
        $solve = $sets->existing($this->topic)->first(fn ($i) => VideoSet::kindOf($i) === 'solve');
        $this->assertStringContainsString('Lens formula numericals', $solve->body['title']); // most-asked type first
        $this->assertCount(3, $solve->body['scenes'][0]['board_steps']);
        $this->assertSame(0, $sets->generate($this->topic)); // nothing missing, nothing made
    }

    public function test_lessons_play_in_chunk_order_with_a_board_scene_and_the_set(): void
    {
        app(VideoSet::class)->generate($this->topic);
        ContentItem::query()->where('type', ContentType::LessonScript)->update(['status' => ReviewStatus::Approved]);
        $student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi']);
        $catalog = app(LessonCatalog::class);
        $rows = $catalog->forUnit($this->topic->unit, $student);
        $this->assertSame(['concept', 'examiner', 'solve', 'solve', 'tricks', 'traps', 'recap'], array_column($rows, 'chunk'));
        $this->assertSame('60-second recap', end($rows)['chunk_label']);

        $solve = ContentItem::query()->where('body->chunk', 'solve')->orderBy('id')->first();
        $payload = $catalog->payload($solve, $student);
        $this->assertSame('Thin lenses', $payload['topic']);
        $this->assertCount(7, $payload['set']);
        $this->assertSame('board', collect($payload['scenes'][0]['doc']['objects'])->first()['kind']);
    }
}
