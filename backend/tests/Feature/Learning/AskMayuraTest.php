<?php

namespace Tests\Feature\Learning;

use App\Models\AppSetting;
use App\Models\Doubt;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Ask Mayura (Sprint 7B): one place to ask, routed to the right AI teacher, with photos. */
class AskMayuraTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private array $reply = ['subject' => 'Chemistry', 'question_text' => '', 'answer' => 'Nagarjuna (AI): count electrons step by step.', 'confidence' => 0.9, 'kind' => 'study'];

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $base = rtrim((string) config('services.ai_media.url'), '/');
        Http::preventStrayRequests();
        Http::fake(["{$base}/v1/ai/mayura" => function (Request $r) {
            $this->sent[] = $r->data();

            return Http::response($this->reply);
        }]);
        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi Kumar']);
        StudentProfile::create(['student_id' => $this->student->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => false, 'onboarded_at' => now()]);
        Sanctum::actingAs($this->student, ['study']);
    }

    public function test_a_typed_question_goes_to_the_right_ai_teacher_with_the_students_subjects(): void
    {
        $this->getJson('/api/v1/ask/teachers')->assertOk()->assertJsonPath('teachers.2', ['subject' => 'Biology', 'teacher' => 'Sushruta', 'key' => 'biology']);

        $this->postJson('/api/v1/ask', ['question' => 'How do I balance a redox reaction?'])->assertOk()
            ->assertJsonPath('doubt.teacher', 'Nagarjuna')->assertJsonPath('doubt.subject', 'Chemistry')
            ->assertJsonPath('doubt.source', 'mayura')->assertJsonPath('doubt.ai', true)->assertJsonPath('doubt.checking', false);
        $this->assertSame(['Physics', 'Chemistry', 'Biology'], array_column($this->sent[0]['teachers'], 'subject'));
        $this->assertSame('NEET UG', $this->sent[0]['exam']);

        // A follow-up carries the last question, so "and why?" makes sense to the AI.
        $this->postJson('/api/v1/ask', ['question' => 'And why does oxygen gain them?', 'via' => 'voice'])->assertOk()->assertJsonPath('doubt.via', 'voice');
        $this->assertSame('How do I balance a redox reaction?', $this->sent[1]['recent'][0]['q']);
        $this->assertCount(2, $this->getJson('/api/v1/doubts?source=mayura')->json('doubts'));
    }

    public function test_a_photo_of_a_question_is_read_kept_private_and_shown_to_the_checking_expert(): void
    {
        $this->reply = ['subject' => 'Physics', 'question_text' => 'A ball is thrown up at 20 m/s. Find the maximum height.', 'answer' => 'Kanad (AI): h = u²/2g = 20 m.', 'confidence' => 0.4, 'kind' => 'study'];
        $doubt = $this->post('/api/v1/ask', ['photo' => UploadedFile::fake()->image('q.jpg', 800, 600)], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('doubt.via', 'photo')->assertJsonPath('doubt.photo', true)->assertJsonPath('doubt.teacher', 'Kanad')
            ->assertJsonPath('doubt.checking', true)->json('doubt');
        $this->assertSame('image/jpeg', $this->sent[0]['image_type']);
        $this->assertNotEmpty($this->sent[0]['image_base64']);
        $this->assertStringContainsString('20 m/s', $doubt['photo_text']);
        $this->getJson("/api/v1/doubts/{$doubt['id']}/photo")->assertOk();

        $other = Student::create(['phone' => '+919876543211', 'consent_state' => 'granted', 'name' => 'Anu']);
        Sanctum::actingAs($other, ['study']);
        $this->getJson("/api/v1/doubts/{$doubt['id']}/photo")->assertNotFound();

        $expert = User::factory()->expert(['Physics'])->create(['name' => 'Physics Reviewer', 'email' => 'reviewer@example.test']);
        $this->actingAs($expert)->get('/review/doubts')->assertOk()->assertInertia(fn ($p) => $p->where('doubts.0.source', 'mayura')->where('doubts.0.photo', route('review.doubts.photo', $doubt['id'])));
        $this->actingAs($expert)->get("/review/doubts/{$doubt['id']}/photo")->assertOk();
    }

    public function test_a_student_in_distress_gets_care_and_their_photo_is_not_kept(): void
    {
        $this->reply = ['subject' => 'General', 'question_text' => 'x', 'answer' => 'You are not alone. Tele-MANAS 14416.', 'confidence' => 1, 'kind' => 'upset'];
        $this->post('/api/v1/ask', ['question' => 'I cannot do this any more', 'photo' => UploadedFile::fake()->image('q.png')], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('doubt.kind', 'upset')->assertJsonPath('doubt.teacher', 'Gargi')->assertJsonPath('doubt.photo', false)->assertJsonPath('doubt.photo_text', null);
        $this->assertSame('private', Doubt::query()->sole()->status);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_nothing_to_ask_a_bad_file_or_the_daily_limit_is_refused_kindly(): void
    {
        $this->postJson('/api/v1/ask', ['question' => ''])->assertUnprocessable();
        $this->post('/api/v1/ask', ['photo' => UploadedFile::fake()->create('q.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable();
        AppSetting::put('doubts.daily_limit', 1);
        $this->postJson('/api/v1/ask', ['question' => 'What is a mole?'])->assertOk();
        $this->postJson('/api/v1/ask', ['question' => 'What is molarity?'])->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->assertCount(1, $this->sent);
    }
}
