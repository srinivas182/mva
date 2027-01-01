<?php

namespace Tests\Feature\Studio;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\ContentReport;
use App\Models\Exam;
use App\Models\LessonScene;
use App\Models\LessonVideo;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudioFeedback;
use App\Models\StudioRedraft;
use App\Models\StudioUpdate;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

/** Sprint 28B: feedback → AI redraft → compare → accept; dependent parts need updating; history and My work. */
class StudioFeedbackTest extends TestCase
{
    use FakesAiMedia, RefreshDatabase;

    private Topic $topic;

    private ContentItem $cards;

    private ContentItem $script;

    private LessonVideo $video;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAiMedia();
        $this->admin = User::factory()->hqAdmin()->create();
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG', 'settings' => []]);
        $unit = Unit::create(['subject_id' => Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1])->id, 'label' => '9', 'title' => 'Ray optics', 'position' => 1]);
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'Thin lens']);
        $this->topic = Topic::create(['unit_id' => $unit->id, 'topic_group_id' => $group->id, 'title' => 'Thin lens formula', 'position' => 1]);
        $this->cards = ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::Flashcards, 'status' => ReviewStatus::Approved, 'body' => ['cards' => [['front' => 'Power', 'back' => 'P = 1/f (f in cm)']]]]);
        ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::Notes, 'status' => ReviewStatus::Approved, 'body' => ['markdown' => '## Lens']]);
        $this->script = ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::Approved, 'body' => ['scenes' => [['order' => 1, 'narration' => 'Light bends.']]]]);
        LessonScene::create(['content_item_id' => $this->script->id, 'scene_index' => 0, 'status' => 'approved', 'doc' => ['objects' => []], 'duration' => 3]);
        $this->video = LessonVideo::create(['content_item_id' => $this->script->id, 'kind' => 'lesson', 'title' => 'Thin lens', 'language' => 'en', 'status' => 'approved', 'version' => 1, 'built_at' => now()->subDay()]);
    }

    public function test_feedback_then_redraft_then_accept_saves_a_new_version_and_resolves_the_feedback(): void
    {
        $expert = User::factory()->expert(['Physics'])->create();
        $this->cards->recordVersion(null, 'Generated');
        $this->actingAs($this->admin)->post("/studio/topics/{$this->topic->id}/feedback", [
            'asset' => 'flashcards', 'text' => 'Card 1 must use metres', 'anchor' => 'card 1', 'assigned_to' => $expert->id, 'due_on' => now()->addDay()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->post("/studio/topics/{$this->topic->id}/feedback", ['asset' => 'flashcards', 'text' => 'x', 'assigned_to' => User::factory()->expert(['Biology'])->create()->id])->assertStatus(422);

        $this->actingAs($expert)->get('/studio/my-work')->assertInertia(fn ($p) => $p->component('studio/my-work')->has('assigned', 1)->where('assigned.0.anchor', 'card 1'));
        $this->get("/studio/topics/{$this->topic->id}?asset=flashcards")->assertInertia(fn ($p) => $p->has('feedback', 1)->where('feedback.0.kind', 'staff')->where('feedback.0.assignee', $expert->name));

        $this->post("/studio/topics/{$this->topic->id}/redraft", ['asset' => 'flashcards'])->assertRedirect();
        $redraft = StudioRedraft::query()->sole();
        $this->assertSame('Card 1 must use metres', $this->redraftCalls[0]['feedback'][0]['text']);
        $this->assertSame('card 1', $this->redraftCalls[0]['feedback'][0]['where']);
        $this->assertSame('flashcards', $this->redraftCalls[0]['kind']);
        $this->get("/studio/redrafts/{$redraft->id}")->assertOk()->assertInertia(fn ($p) => $p->component('studio/redraft')
            ->where('redraft.type', 'flashcards')->where('changedKeys', ['cards'])->where('redraft.proposed.cards.0.back', 'P = 1/f (f in cm) (fixed)'));
        $this->assertSame('P = 1/f (f in cm)', $this->cards->fresh()->body['cards'][0]['back'], 'nothing changes before a person accepts');

        $this->post("/studio/redrafts/{$redraft->id}", ['decision' => 'accept'])->assertRedirect();
        $cards = $this->cards->fresh();
        $this->assertSame(2, $cards->version);
        $this->assertSame(ReviewStatus::InReview, $cards->status);
        $this->assertSame('P = 1/f (f in cm) (fixed)', $cards->body['cards'][0]['back']);
        $this->assertSame('resolved', StudioFeedback::query()->sole()->status);
        $this->assertSame('accepted', $redraft->fresh()->status);
        $this->post("/studio/redrafts/{$redraft->id}", ['decision' => 'accept'])->assertStatus(409);

        // The first version can be brought back, as version 3.
        $this->get("/studio/topics/{$this->topic->id}?asset=flashcards")->assertInertia(fn ($p) => $p->where('history.0.version', 2)->where('history.0.current', true));
        $first = $cards->versions()->where('version', 1)->sole();
        $this->actingAs($this->admin)->post("/studio/versions/{$first->id}/revert")->assertRedirect();
        $this->assertSame([3, 'P = 1/f (f in cm)'], [$cards->fresh()->version, $cards->fresh()->body['cards'][0]['back']]);
    }

    public function test_student_reports_feed_the_redraft_and_are_closed_when_it_is_accepted(): void
    {
        $q = Question::create(['topic_id' => $this->topic->id, 'level' => 2, 'answer_type' => 'single', 'stem' => 'Find v.', 'status' => ReviewStatus::Approved,
            'options' => [['label' => 'A', 'text' => '10 cm', 'is_correct' => true]], 'solution_steps' => ['Use the lens formula']]);
        $student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi']);
        $report = ContentReport::create(['student_id' => $student->id, 'reportable_type' => $q->getMorphClass(), 'reportable_id' => $q->id, 'reason' => 'wrong_answer', 'note' => 'It should be 15 cm', 'status' => 'open']);

        $this->actingAs($this->admin)->post("/studio/topics/{$this->topic->id}/redraft", ['asset' => 'questions'])->assertSessionHasErrors('question_id');
        $this->post("/studio/topics/{$this->topic->id}/redraft", ['asset' => 'questions', 'question_id' => $q->id])->assertRedirect();
        $this->assertStringContainsString('It should be 15 cm', $this->redraftCalls[0]['feedback'][0]['text']);
        $this->assertSame('question', $this->redraftCalls[0]['kind']);
        $redraft = StudioRedraft::query()->sole();

        $this->post("/studio/redrafts/{$redraft->id}", ['decision' => 'accept_approve'])->assertRedirect();
        $this->assertSame('Find v. (fixed)', $q->fresh()->stem);
        $this->assertSame(ReviewStatus::Approved, $q->fresh()->status);
        $this->assertSame('fixed', $report->fresh()->status);
    }

    public function test_a_redraft_needs_feedback_and_a_text_asset(): void
    {
        $this->actingAs($this->admin)->post("/studio/topics/{$this->topic->id}/redraft", ['asset' => 'flashcards'])->assertSessionHasErrors('feedback');
        $this->post("/studio/topics/{$this->topic->id}/redraft", ['asset' => 'video_en'])->assertSessionHasErrors('asset');
        $this->assertSame(0, StudioRedraft::count());
    }

    public function test_a_changed_script_marks_scenes_and_videos_until_they_are_rebuilt_or_confirmed(): void
    {
        $this->travel(-1)->minutes();
        LessonScene::query()->update(['updated_at' => now()]);
        $this->travelBack();
        $this->script->update(['body' => ['scenes' => [['order' => 1, 'narration' => 'Light bends towards the normal.']]]]);
        $this->assertSame(['scenes', 'video_en', 'video_kn'], StudioUpdate::query()->orderBy('id')->pluck('asset')->all());

        $this->travel(1)->seconds();
        $this->actingAs($this->admin)->get("/studio/topics/{$this->topic->id}")->assertInertia(fn ($p) => $p
            ->where('summary.assets.scenes.state', 'needs_update')->where('summary.assets.scenes.because', 'the lesson script')
            ->where('summary.assets.video_en.state', 'needs_update')
            ->where('summary.assets.video_kn.state', 'missing') // nothing to update yet
            ->where('summary.needs_update', 2));
        $this->get('/studio/my-work')->assertInertia(fn ($p) => $p->has('needs', 2));

        // Rebuilding the video clears its mark; staff confirm the scenes are still right.
        $this->travel(1)->minutes();
        $this->video->update(['built_at' => now()]);
        $this->post("/studio/topics/{$this->topic->id}/up-to-date", ['asset' => 'scenes'])->assertRedirect();
        $this->get("/studio/topics/{$this->topic->id}")->assertInertia(fn ($p) => $p
            ->where('summary.assets.video_en.state', 'approved')->where('summary.assets.scenes.state', 'approved'));

        // Editing a scene marks both videos again.
        $this->travel(1)->minutes();
        LessonScene::query()->first()->update(['doc' => ['objects' => [['id' => 'lens']]]]);
        $this->assertSame(2, StudioUpdate::query()->where('because', 'scenes')->count());
    }

    public function test_experts_work_only_in_their_subjects(): void
    {
        $bio = User::factory()->expert(['Biology'])->create();
        $this->actingAs($bio)->post("/studio/topics/{$this->topic->id}/feedback", ['asset' => 'notes', 'text' => 'x'])->assertForbidden();
        $this->post("/studio/topics/{$this->topic->id}/redraft", ['asset' => 'notes'])->assertForbidden();
        $version = $this->cards->recordVersion(null, 'Generated');
        $this->post("/studio/versions/{$version->id}/revert")->assertForbidden();
        $this->get('/studio/my-work')->assertInertia(fn ($p) => $p->has('assigned', 0)->where('waiting.items', 0));
    }
}
