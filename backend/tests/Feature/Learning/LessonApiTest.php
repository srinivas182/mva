<?php

namespace Tests\Feature\Learning;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\Exam;
use App\Models\LessonProgress;
use App\Models\LessonScene;
use App\Models\ModelAsset;
use App\Models\PlanTask;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\Unit;
use App\Models\UsageEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LessonApiTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private Unit $unit;

    private ContentItem $lesson;

    private ModelAsset $approved;

    private ModelAsset $unchecked;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'Asia/Kolkata'));
        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi']);
        Sanctum::actingAs($this->student, ['study']);

        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $subject = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        $this->unit = Unit::create(['subject_id' => $subject->id, 'label' => 'Unit 1', 'title' => 'Ray optics', 'position' => 1]);
        $topic = Topic::create(['unit_id' => $this->unit->id, 'title' => 'Thin lenses', 'position' => 1]);
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'Thin lenses']);

        Storage::disk('local')->put('models/lens.glb', str_repeat('x', 2048));
        $this->approved = ModelAsset::create(['name' => 'Convex lens', 'source' => 'cgtrader_ai', 'original_path' => 'models/lens.glb', 'original_bytes' => 2048, 'status' => 'approved']);
        $this->unchecked = ModelAsset::create(['name' => 'Eye', 'source' => 'upload', 'original_path' => 'models/lens.glb', 'original_bytes' => 2048, 'status' => 'checked']);

        $scenes = [
            ['order' => 1, 'narration' => 'A convex lens bends light towards one point.', 'checkpoint_question' => null],
            ['order' => 2, 'narration' => 'Place the object at 2f and watch the image form at 2f on the other side.', 'checkpoint_question' => 'Where is the image when the object is at 2f?'],
            ['order' => 3, 'narration' => 'Inside the eye, the lens does the same job.'],
        ];
        $this->lesson = ContentItem::create(['topic_group_id' => $group->id, 'topic_id' => $topic->id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::Approved, 'body' => ['title' => 'How a convex lens makes an image', 'scenes' => $scenes]]);
        $doc = fn (array $objects) => ['version' => 1, 'duration' => 8, 'background' => '#eef3f4', 'camera' => 'front', 'objects' => $objects, 'events' => []];
        LessonScene::create(['content_item_id' => $this->lesson->id, 'scene_index' => 0, 'doc' => $doc([['id' => 'l', 'kind' => 'model', 'modelId' => $this->approved->id, 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => 1]]), 'duration' => 8, 'status' => 'approved']);
        LessonScene::create(['content_item_id' => $this->lesson->id, 'scene_index' => 1, 'doc' => $doc([['id' => 'r', 'kind' => 'rays', 'optic' => 'convex_lens', 'focalLength' => 10, 'objectDistance' => 20, 'objectHeight' => 3, 'position' => [0, 0, 0]]]), 'duration' => 12, 'status' => 'approved']);
        // Scene 3 uses a model that is not approved yet: it must play as captions only.
        LessonScene::create(['content_item_id' => $this->lesson->id, 'scene_index' => 2, 'doc' => $doc([['id' => 'e', 'kind' => 'model', 'modelId' => $this->unchecked->id, 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => 1]]), 'duration' => 6, 'status' => 'approved']);

        // A draft lesson in the same chapter must never reach students.
        ContentItem::create(['topic_group_id' => $group->id, 'topic_id' => $topic->id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::InReview, 'body' => ['title' => 'Draft', 'scenes' => $scenes]]);
    }

    public function test_only_approved_lessons_scenes_and_models_reach_students(): void
    {
        AppSetting::put('content.publishing', ['expert_approval' => true]); // strict mode: experts approve first
        $list = $this->getJson("/api/v1/units/{$this->unit->id}/lessons")->assertOk()->json('lessons');
        $this->assertCount(1, $list);
        $this->assertSame('How a convex lens makes an image', $list[0]['title']);
        $this->assertSame(['scene_index' => 0, 'completed' => false, 'try_level' => 1, 'percent' => 0], $list[0]['progress']);

        $lesson = $this->getJson("/api/v1/lessons/{$this->lesson->id}")->assertOk()->json('lesson');
        $this->assertSame('Kanad', $lesson['teacher']['name']);
        $this->assertSame('Kanad, your AI Physics teacher', $lesson['teacher']['label']);
        $this->assertCount(3, $lesson['scenes']);
        $this->assertNotNull($lesson['scenes'][0]['doc']);
        $this->assertSame('rays', $lesson['scenes'][1]['doc']['objects'][0]['kind']);
        $this->assertSame('Where is the image when the object is at 2f?', $lesson['scenes'][1]['checkpoint']);
        $this->assertNull($lesson['scenes'][2]['doc']); // unapproved model: captions only
        $this->assertSame([$this->approved->id], array_column($lesson['models'], 'id'));
        $this->assertSame('AI-generated 3D illustration', $lesson['models'][0]['label']);
        $this->assertSame(1, $lesson['minutes']);
        $this->assertGreaterThan(2048, $lesson['download']['bytes']);
        $this->assertStringStartsWith('+9198•••••210 · MVA', $lesson['watermark']);
        $this->assertNull($lesson['video']);

        $draft = ContentItem::where('status', ReviewStatus::InReview)->first();
        $this->getJson("/api/v1/lessons/{$draft->id}")->assertNotFound();
    }

    public function test_model_files_need_a_signed_link_and_approval(): void
    {
        AppSetting::put('content.publishing', ['expert_approval' => true]); // strict mode: experts approve first
        $url = $this->getJson("/api/v1/lessons/{$this->lesson->id}")->json('lesson.models.0.url');
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'model/gltf-binary');
        $this->get("/api/v1/models/{$this->approved->id}.glb")->assertForbidden();
        $this->get(URL::temporarySignedRoute('api.lessons.model', now()->addHour(), ['model' => $this->unchecked->id]))->assertNotFound();
    }

    public function test_finishing_a_lesson_ticks_off_the_plan_and_downloads_are_measured(): void
    {
        StudentProfile::create([
            'student_id' => $this->student->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now(),
        ]);
        $today = $this->getJson('/api/v1/plan/today')->assertOk()->json('tasks');
        $this->assertSame(['lesson', $this->lesson->id], [$today[0]['kind'], $today[0]['lesson_id']]);
        $this->assertNull($today[1]['lesson_id']);
        $week = $this->getJson('/api/v1/plan/week')->assertOk()->json('days.0.tasks');
        $this->assertSame($this->lesson->id, $week[0]['lesson_id']); // the app downloads ahead from the week view

        $this->getJson("/api/v1/lessons/{$this->lesson->id}?download=1")->assertOk();
        $this->assertSame(1, UsageEvent::where('category', 'download')->where('student_id', $this->student->id)->count());

        $url = "/api/v1/lessons/{$this->lesson->id}/progress";
        $this->postJson($url, ['scene_index' => 1, 'seconds' => 40, 'try_level' => 2, 'try_right' => 2])->assertOk()->assertJson(['progress' => ['scene_index' => 1, 'percent' => 33, 'try_level' => 2]]);
        $this->postJson($url, ['scene_index' => 0, 'seconds' => 10])->assertJson(['progress' => ['scene_index' => 1]]); // never goes backwards
        $this->assertSame('planned', PlanTask::where('kind', 'lesson')->value('status'));
        $this->postJson($url, ['scene_index' => 2, 'seconds' => 30, 'completed' => true, 'offline' => true])->assertJson(['progress' => ['completed' => true, 'percent' => 100]]);
        $this->assertSame('done', PlanTask::where('kind', 'lesson')->value('status'));
        $this->postJson($url, ['scene_index' => 999])->assertJsonValidationErrors('scene_index');

        // Sprint 15A: an offline update the phone sends twice (the answer was lost on a bad network) counts once.
        $this->postJson($url, ['scene_index' => 2, 'seconds' => 25, 'try_right' => 1, 'client_id' => 'p-abc-1'])->assertOk();
        $this->postJson($url, ['scene_index' => 2, 'seconds' => 25, 'try_right' => 1, 'client_id' => 'p-abc-1'])->assertOk();
        $p = LessonProgress::query()->where('student_id', $this->student->id)->sole();
        $this->assertSame([105, 3], [$p->seconds, $p->try_right]);
    }

    public function test_lessons_need_consent(): void
    {
        $this->student->update(['consent_state' => 'parent_pending']);
        $this->getJson("/api/v1/lessons/{$this->lesson->id}")->assertForbidden();
    }

    public function test_with_expert_approval_off_checked_content_plays_and_failed_checks_wait(): void
    {
        // Default (decision 13 Dec 2026): content goes live once it passes the automatic checks.
        $list = $this->getJson("/api/v1/units/{$this->unit->id}/lessons")->assertOk()->json('lessons');
        $this->assertCount(2, $list);
        $lesson = $this->getJson("/api/v1/lessons/{$this->lesson->id}")->assertOk()->json('lesson');
        $this->assertNotNull($lesson['scenes'][2]['doc'], 'a model that passed its check plays in 3D');
        $this->assertCount(2, $lesson['models']);

        // A model that failed its check still waits: the scene falls back to captions.
        $this->unchecked->update(['status' => 'needs_fix']);
        $lesson = $this->getJson("/api/v1/lessons/{$this->lesson->id}")->assertOk()->json('lesson');
        $this->assertNull($lesson['scenes'][2]['doc']);
        $this->get(URL::temporarySignedRoute('api.lessons.model', now()->addHour(), ['model' => $this->unchecked->id]))->assertNotFound();

        // A paused scene (reported by several students) plays as captions until fixed.
        LessonScene::query()->where('content_item_id', $this->lesson->id)->where('scene_index', 1)->update(['paused' => true]);
        $this->assertNull($this->getJson("/api/v1/lessons/{$this->lesson->id}")->json('lesson.scenes.1.doc'));
    }
}
