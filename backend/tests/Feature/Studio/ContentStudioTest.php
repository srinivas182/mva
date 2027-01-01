<?php

namespace Tests\Feature\Studio;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\ContentReport;
use App\Models\Exam;
use App\Models\LessonScene;
use App\Models\LessonVideo;
use App\Models\NcertRef;
use App\Models\Question;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\Unit;
use App\Models\User;
use App\Models\VideoNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 28A: the Content Studio organises every subject by class, chapter and topic. */
class ContentStudioTest extends TestCase
{
    use RefreshDatabase;

    private Topic $neetLens;

    private Topic $jeeLens;

    private ContentItem $script;

    protected function setUp(): void
    {
        parent::setUp();
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'Thin lens']);
        foreach ([['neet-ug', 'NEET UG'], ['jee-main', 'JEE Main']] as $i => [$code, $name]) {
            $exam = Exam::create(['code' => $code, 'name' => $name, 'settings' => []]);
            $physics = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
            $unit = Unit::create(['subject_id' => $physics->id, 'label' => $i ? 'Unit 6' : '9', 'title' => 'Ray Optics and Optical Instruments', 'position' => 1]);
            $topic = Topic::create(['unit_id' => $unit->id, 'topic_group_id' => $group->id, 'title' => 'Thin lens formula', 'position' => 1]);
            $i ? $this->jeeLens = $topic : $this->neetLens = $topic;
            $bio = Subject::create(['exam_id' => $exam->id, 'name' => $i ? 'Mathematics' : 'Biology', 'position' => 2]);
            $u2 = Unit::create(['subject_id' => $bio->id, 'label' => '1', 'title' => $i ? 'Sets' : 'Cell: the unit of life', 'position' => 1]);
            Topic::create(['unit_id' => $u2->id, 'title' => $i ? 'Sets and subsets' : 'Cell theory', 'position' => 1]);
        }
        // Shared pack (topic group) plus questions for the NEET topic.
        $this->script = ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::Approved, 'body' => ['scenes' => [['order' => 1, 'narration' => 'x']]]]);
        ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::Notes, 'status' => ReviewStatus::Approved, 'body' => ['markdown' => '## Lens']]);
        ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::Traps, 'status' => ReviewStatus::ChangesRequested, 'body' => ['items' => []]]);
        LessonScene::create(['content_item_id' => $this->script->id, 'scene_index' => 0, 'status' => 'approved', 'doc' => ['objects' => []], 'duration' => 3]);
        LessonScene::create(['content_item_id' => $this->script->id, 'scene_index' => 1, 'status' => 'in_review', 'doc' => ['objects' => []], 'duration' => 3]);
        $video = LessonVideo::create(['content_item_id' => $this->script->id, 'kind' => 'lesson', 'title' => 'Thin lens', 'language' => 'en', 'status' => 'approved', 'version' => 2]);
        VideoNote::create(['lesson_video_id' => $video->id, 'segment_key' => 'scene-1', 'at_seconds' => 65, 'note' => 'Ray should bend at the lens', 'user_id' => User::factory()->create()->id]);
        foreach ([1, 2, 3, 4, 5] as $level) {
            for ($n = 0; $n < 5; $n++) {
                $q = Question::create(['topic_id' => $this->neetLens->id, 'level' => $level, 'answer_type' => 'single', 'stem' => "Q{$level}.{$n}", 'status' => ReviewStatus::Approved]);
            }
        }
        NcertRef::create(['linkable_type' => (new Question)->getMorphClass(), 'linkable_id' => $q->id, 'book' => 'leph2', 'chapter' => 9, 'page' => 310, 'line_from' => 1, 'line_to' => 5, 'status' => 'approved', 'source' => 'ai']);
        $student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi']);
        ContentReport::create(['student_id' => $student->id, 'reportable_type' => $q->getMorphClass(), 'reportable_id' => $q->id, 'reason' => 'wrong_answer', 'note' => 'Option B is right', 'status' => 'open']);
    }

    public function test_home_shows_a_card_per_subject_with_progress_and_feedback(): void
    {
        $this->actingAs(User::factory()->hqAdmin()->create())->get('/studio')->assertOk()
            ->assertInertia(fn ($p) => $p->component('studio/index')
                ->has('subjects', 3)
                ->where('subjects.0.name', 'Physics')->where('subjects.0.chapters', 1)->where('subjects.0.topics', 2)
                ->where('subjects.0.feedback', 3) // the shared video note counts for both exams' topics; NEET also has the report
                ->where('subjects.1.name', 'Biology')->where('subjects.2.name', 'Mathematics'));

        $this->get('/studio?exam=jee-main')->assertInertia(fn ($p) => $p->has('subjects', 2)->where('exam', 'jee-main'));
    }

    public function test_subject_groups_the_same_chapter_across_exams_and_reads_the_class_from_ncert_tags(): void
    {
        $this->actingAs(User::factory()->hqAdmin()->create())->get('/studio/physics')->assertOk()
            ->assertInertia(fn ($p) => $p->component('studio/subject')
                ->has('groups', 1)->where('groups.0.label', 'Class 12')
                ->has('groups.0.chapters', 1)
                ->where('groups.0.chapters.0.title', 'Ray Optics and Optical Instruments')
                ->has('groups.0.chapters.0.exams', 2)
                ->where('groups.0.chapters.0.topics', 1) // shared topic counted once
                ->where('groups.0.chapters.0.changes', 1));

        $this->get('/studio/history')->assertNotFound();
    }

    public function test_topic_workspace_shows_a_state_for_every_asset(): void
    {
        $this->actingAs(User::factory()->hqAdmin()->create())->get("/studio/topics/{$this->neetLens->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->component('studio/topic')
                ->where('summary.assets.script.state', 'approved')
                ->where('summary.assets.scenes.state', 'review')->where('summary.assets.scenes.note', '1 of 2 approved')
                ->where('summary.assets.video_en.state', 'approved')
                ->where('summary.assets.video_kn.state', 'missing')
                ->where('summary.assets.notes.state', 'approved')
                ->where('summary.assets.traps.state', 'changes')
                ->where('summary.assets.flashcards.state', 'missing')
                ->where('summary.assets.questions.state', 'approved') // NEET needs L1–L5, 5 each
                ->where('summary.assets.questions.top', 5)
                ->where('detail.notes.body.markdown', '## Lens')
                ->has('feedback', 2)
                ->where('feedback.0.text', fn ($t) => in_array($t, ['Wrong answer: Option B is right', 'Ray should bend at the lens'], true)));

        // JEE needs L1–L7 and this topic has no questions of its own.
        $this->get("/studio/topics/{$this->jeeLens->id}")->assertInertia(fn ($p) => $p->where('summary.assets.questions.state', 'missing')->where('summary.assets.questions.top', 7)
            ->where('summary.assets.notes.state', 'approved')); // the shared pack counts for both exams
    }

    public function test_chapter_lists_topics_siblings_and_hq_can_set_the_class(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $unit = $this->neetLens->unit;
        $this->actingAs($admin)->get("/studio/chapters/{$unit->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->component('studio/chapter')->has('topics', 1)->has('siblings', 1)->where('siblings.0.code', 'jee-main')
                ->where('unit.class', 12)->where('unit.class_set', false)->has('assets', 12));

        $this->put("/studio/chapters/{$unit->id}/class", ['class_level' => 11])->assertSessionHasNoErrors();
        $this->assertSame(11, $unit->fresh()->class_level);
        $this->put("/studio/chapters/{$unit->id}/class", ['class_level' => 10])->assertSessionHasErrors('class_level');
    }

    public function test_experts_see_only_their_subjects_and_cannot_change_classes(): void
    {
        $expert = User::factory()->expert(['Physics'])->create();
        $this->actingAs($expert)->get('/studio')->assertInertia(fn ($p) => $p->has('subjects', 1)->where('subjects.0.name', 'Physics'));
        $this->get('/studio/biology')->assertNotFound();
        $bio = Topic::query()->where('title', 'Cell theory')->sole();
        $this->get("/studio/topics/{$bio->id}")->assertForbidden();
        $this->get("/studio/chapters/{$this->neetLens->unit_id}")->assertInertia(fn ($p) => $p->where('canManage', false));
        $this->put("/studio/chapters/{$this->neetLens->unit_id}/class", ['class_level' => 11])->assertForbidden();

        $this->actingAs(User::factory()->create())->get('/studio')->assertForbidden();
    }
}
