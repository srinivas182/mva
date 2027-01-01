<?php

namespace Tests\Feature\Learning;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\Doubt;
use App\Models\Integration;
use App\Models\LessonScene;
use App\Models\Student;
use App\Models\TopicGroup;
use App\Models\UsageEvent;
use App\Models\User;
use App\Services\Media\VideoBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DoubtsTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private ContentItem $lesson;

    /** What the fake AI teacher replies next. */
    private array $reply = ['answer' => 'Kanad (AI): u is negative because the object is on the left.', 'confidence' => 0.9, 'kind' => 'study', 'show' => ['object_distance_cm' => 30]];

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $base = rtrim((string) config('services.ai_media.url'), '/');
        Http::preventStrayRequests();
        Http::fake(["{$base}/v1/ai/ask" => function (Request $r) {
            $this->sent[] = $r->data();

            return Http::response($this->reply, 200, ['X-AI-Usage' => json_encode(['claude-haiku-5-5' => ['input_tokens' => 400, 'output_tokens' => 120]])]);
        }]);

        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi Kumar']);
        Sanctum::actingAs($this->student, ['study']);
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'Thin lenses']);
        $this->lesson = ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::Approved, 'body' => ['title' => 'Convex lens', 'scenes' => [
            ['narration' => 'Put the object at 2f.'],
        ]]]);
        LessonScene::create(['content_item_id' => $this->lesson->id, 'scene_index' => 0, 'duration' => 8, 'status' => 'approved', 'doc' => [
            'version' => 1, 'duration' => 8, 'background' => '#eef3f4', 'camera' => 'front', 'events' => [],
            'objects' => [['id' => 'lens', 'kind' => 'rays', 'optic' => 'convex_lens', 'focalLength' => 10, 'objectDistance' => 20, 'objectHeight' => 3, 'position' => [0, 0, 0]]],
        ]]);
    }

    private function ask(string $q = 'Why is u negative if the object is 30 cm away?')
    {
        return $this->postJson("/api/v1/lessons/{$this->lesson->id}/ask", ['scene_index' => 0, 'question' => $q]);
    }

    public function test_the_subject_teacher_answers_as_ai_and_replays_the_students_numbers(): void
    {
        $doubt = $this->ask()->assertOk()->json('doubt');
        $this->assertSame('Kanad', $doubt['teacher']);
        $this->assertTrue($doubt['ai']);
        $this->assertFalse($doubt['checking']);
        $this->assertSame(['object_distance_cm' => 30, 'object' => 'lens'], $doubt['show']);
        $this->assertSame(['optic' => 'convex_lens', 'focal_length_cm' => 10, 'object_distance_cm' => 20], $this->sent[0]['lens']);
        $this->assertSame('Put the object at 2f.', $this->sent[0]['scene_text']);
        // The tokens count as this student's running cost.
        $this->assertSame(400.0, (float) UsageEvent::where('student_id', $this->student->id)->where('unit', 'tokens_in')->sum('quantity'));
        $this->assertSame(1, count($this->getJson('/api/v1/doubts')->assertOk()->json('doubts')));
    }

    public function test_unsure_or_unhelpful_answers_go_to_an_expert_who_never_sees_the_student(): void
    {
        $this->reply['confidence'] = 0.4;
        $unsure = $this->ask('Is the image real here?')->json('doubt');
        $this->assertTrue($unsure['checking']);

        $this->reply['confidence'] = 0.95;
        $ok = $this->ask('What is f?')->json('doubt');
        $this->postJson("/api/v1/doubts/{$ok['id']}/feedback", ['helpful' => false])->assertOk()->assertJson(['doubt' => ['checking' => true, 'helpful' => false]]);

        $expert = User::factory()->expert(['Physics'])->create(['name' => 'Physics Reviewer', 'email' => 'reviewer@example.test']); // fixed: a random name could contain "Ravi"
        $this->actingAs($expert)->get('/review/doubts')->assertOk()->assertInertia(fn ($p) => $p->component('review/doubts')
            ->has('doubts', 2)->where('doubts.0.reason', 'low_confidence')->where('doubts.1.reason', 'unhelpful')
            ->missing('doubts.0.student')->missing('doubts.0.phone'));
        // What the expert's page is given (not the whole HTML, whose random tokens can contain any letters).
        $props = json_encode($this->actingAs($expert)->get('/review/doubts')->viewData('page')['props']['doubts']);
        $this->assertStringNotContainsString('Ravi', $props);
        $this->assertStringNotContainsString('9876543210', $props);

        $this->actingAs($expert)->post("/review/doubts/{$unsure['id']}/answer", ['answer' => 'Yes: at 2f the image is real and inverted.'])->assertSessionHasNoErrors();
        Sanctum::actingAs($this->student, ['study']);
        $mine = collect($this->getJson('/api/v1/doubts')->json('doubts'))->firstWhere('id', $unsure['id']);
        $this->assertSame('Yes: at 2f the image is real and inverted.', $mine['expert_answer']);
        $this->assertFalse($mine['checking']);
    }

    public function test_a_student_in_distress_gets_care_and_it_stays_private(): void
    {
        $this->reply = ['answer' => 'You are not alone. Please talk to a trusted adult, or call Tele-MANAS on 14416.', 'confidence' => 1, 'kind' => 'upset', 'show' => null];
        $doubt = $this->ask('I feel hopeless')->assertOk()->json('doubt');
        $this->assertSame('upset', $doubt['kind']);
        $this->assertNull($doubt['show']);
        $this->postJson("/api/v1/doubts/{$doubt['id']}/feedback", ['helpful' => false])->assertOk();
        $this->assertSame('private', Doubt::find($doubt['id'])->status);

        $expert = User::factory()->expert(['Physics'])->create(['name' => 'Physics Reviewer', 'email' => 'reviewer@example.test']); // fixed: a random name could contain "Ravi"
        $this->actingAs($expert)->get('/review/doubts')->assertInertia(fn ($p) => $p->has('doubts', 0));
        $this->actingAs($expert)->post("/review/doubts/{$doubt['id']}/answer", ['answer' => 'Trying to read it.'])->assertNotFound();
    }

    public function test_daily_limit_drafts_and_other_students(): void
    {
        AppSetting::put('content.publishing', ['expert_approval' => true]); // strict mode: experts approve first
        AppSetting::put('doubts.daily_limit', 2);
        $first = $this->ask()->assertOk()->json('doubt');
        $this->ask()->assertOk();
        $this->ask()->assertJsonValidationErrors('question');

        $draft = ContentItem::create(['topic_group_id' => $this->lesson->topic_group_id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::InReview, 'body' => ['scenes' => [['narration' => 'x']]]]);
        AppSetting::put('doubts.daily_limit', 30);
        $this->postJson("/api/v1/lessons/{$draft->id}/ask", ['scene_index' => 0, 'question' => 'Hello there'])->assertNotFound();

        Sanctum::actingAs(Student::create(['phone' => '+919876500000', 'consent_state' => 'granted']), ['study']);
        $this->postJson("/api/v1/doubts/{$first['id']}/feedback", ['helpful' => true])->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/doubts')->json('doubts'));
    }

    public function test_busy_lessons_do_not_use_up_the_allowance_for_asking(): void
    {
        // Regression: every throttled route shared one counter, so a busy lesson blocked "Ask Kanad".
        foreach (range(1, 15) as $i) {
            $this->postJson("/api/v1/lessons/{$this->lesson->id}/progress", ['scene_index' => 0, 'seconds' => 5])->assertOk();
        }
        $this->ask()->assertOk();
        foreach (range(1, 9) as $i) {
            $this->ask()->assertOk();
        }
        $this->ask()->assertStatus(429); // ten questions a minute is the limit for asking
    }

    public function test_hq_sets_each_teachers_english_and_kannada_voice_and_videos_use_them(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->get('/hq/teachers')->assertOk()->assertInertia(fn ($p) => $p->component('hq/teachers/index')
            ->has('teachers', 5)->where('teachers.0.name', 'Kanad')->where('teachers.4.name', 'Gargi')->where('dailyLimit', 30));
        $this->actingAs($admin)->post('/hq/teachers', ['daily_limit' => 0])->assertSessionHasErrors('daily_limit');
        $this->actingAs($admin)->post('/hq/teachers', ['daily_limit' => 20, 'media' => ['physics' => ['voice' => 'shubh', 'voice_kn' => 'manan', 'avatar_id' => 'av-kanad']]])->assertSessionHasNoErrors();
        $this->assertSame(['voice' => 'shubh', 'voice_kn' => 'manan'], AppSetting::get('teachers.media')['physics'], 'no avatar fields are kept (Sprint 27)');
        Integration::create(['kind' => 'voice', 'provider' => 'sarvam', 'credentials' => ['api_key' => 's'], 'settings' => ['voice' => 'ishita', 'voice_kn' => 'shreya', 'model' => 'bulbul:v3'], 'is_active' => true]);
        $this->assertSame('shubh', VideoBuilder::voice('Physics')['voice']);
        $this->assertSame('manan', VideoBuilder::voice('Physics', 'kn')['voice']);
        $this->assertSame('shreya', VideoBuilder::voice('Chemistry', 'kn')['voice'], 'other teachers use the main Kannada voice');
        $this->assertSame('bulbul:v3', VideoBuilder::voice('Physics')['model']);

        $this->assertSame('Kanad', VideoBuilder::presenter('Physics')['name']);
        $this->assertSame('Sushruta', VideoBuilder::presenter('Botany')['name']);
        $this->assertSame('Gargi, AI coach', VideoBuilder::presenter()['name']); // no subject: the coach's name badge
        $this->actingAs(User::factory()->expert(['Physics'])->create())->get('/hq/teachers')->assertForbidden();
    }
}
