<?php

namespace Tests\Feature\Hq;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\Exam;
use App\Models\LessonScene;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\TopicVisual;
use App\Models\Unit;
use App\Models\User;
use App\Services\Media\VisualScores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 21D: HQ sees each topic's visual score out of 10, what is missing, and model needs. */
class VisualScoresTest extends TestCase
{
    use RefreshDatabase;

    public function test_scores_count_what_a_topic_has_and_a_reviewer_score_replaces_it(): void
    {
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $subject = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        $unit = Unit::create(['subject_id' => $subject->id, 'label' => 'Unit 9', 'title' => 'Optics', 'position' => 9]);
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'Lenses']);
        $lenses = Topic::create(['unit_id' => $unit->id, 'topic_group_id' => $group->id, 'title' => 'Lenses', 'position' => 1]);
        $empty = Topic::create(['unit_id' => $unit->id, 'title' => 'Prisms', 'position' => 2]);
        $lesson = ContentItem::create(['topic_group_id' => $group->id, 'topic_id' => $lenses->id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::Approved, 'body' => ['scenes' => []]]);
        LessonScene::create(['content_item_id' => $lesson->id, 'scene_index' => 0, 'duration' => 8, 'status' => 'approved', 'doc' => ['version' => 1, 'duration' => 8, 'background' => '#0B2F3A', 'camera' => 'front',
            'objects' => [['id' => 'r', 'kind' => 'rays', 'optic' => 'convex_lens', 'focalLength' => 10, 'objectDistance' => 30, 'objectHeight' => 1, 'position' => [0, 0, 0]]], 'events' => []]]);

        $scores = app(VisualScores::class);
        $s = $scores->forTopic($lenses);
        $this->assertTrue($s['checks']['scenes'] && $s['checks']['depth'] && $s['checks']['stage']);
        $this->assertFalse($s['checks']['video']);
        $this->assertSame(6, $s['auto']); // scenes 2 + depth 2 + no reports 1 + stage 1
        $this->assertContains('No video set yet', $s['missing']);
        $this->assertSame(1, $scores->forTopic($empty)['auto']); // only "no reports"

        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->get('/hq/visuals')->assertOk();
        $this->actingAs($admin)->post("/hq/visuals/{$lenses->id}", ['review_score' => 7, 'leader_sample' => 'PW thin lens lecture', 'need_kind' => 'rebuild',
            'needs' => 'Lens should be glass with a caustic glow'])->assertSessionHasNoErrors();
        $this->assertSame(7, $scores->forTopic($lenses)['score']);
        $this->assertSame('rebuild', TopicVisual::query()->sole()->need_kind);
        $row = $scores->report()->firstWhere('topic_id', $lenses->id);
        $this->assertSame([7, 6, true], [$row['score'], $row['auto'], $row['reviewed']]);
        $this->actingAs($admin)->post("/hq/visuals/{$lenses->id}", ['review_score' => 11])->assertSessionHasErrors('review_score');
    }
}
