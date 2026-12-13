<?php

namespace Tests\Feature\Messaging;

use App\Models\AppSetting;
use App\Models\Consent;
use App\Models\Exam;
use App\Models\Integration;
use App\Models\ParentContact;
use App\Models\ParentMessage;
use App\Models\PlanTask;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\Messaging\ParentBot;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 7D: the Sunday parent summary, PLAN / HELP / STOP / START, and what is never said. */
class ParentBotTest extends TestCase
{
    use RefreshDatabase;

    private const PARENT = '+919812345678';

    private Student $student;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::now('Asia/Kolkata')->next(CarbonImmutable::SUNDAY)->setTime(10, 0)); // a Sunday morning
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*' => function (Request $r) {
            $this->sent[] = $r->data();

            return Http::response(['messages' => [['id' => 'wamid.X']]]);
        }]);
        Integration::create(['kind' => Integration::KIND_WHATSAPP, 'provider' => 'meta', 'is_active' => true,
            'settings' => ['phone_number_id' => '1234567', 'parent_weekly_template' => 'mva_parent_weekly', 'language' => 'en'],
            'credentials' => ['api_key' => 'token', 'app_secret' => 'app-secret', 'verify_token' => 'verify-me']]);

        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi Kumar']);
        StudentProfile::create([
            'student_id' => $this->student->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now()->subDays(10),
        ]);
        Consent::create(['student_id' => $this->student->id, 'given_by' => 'parent', 'parent_phone' => self::PARENT, 'parent_name' => 'Lakshmi', 'relation' => 'mother',
            'notice_version' => 'v1', 'purposes' => ['learning'], 'status' => 'granted', 'method' => 'whatsapp_link', 'granted_at' => now()->subDays(10)]);

        // A week of study: three days, 150 minutes, and the weekly test with its marks.
        foreach ([1, 2, 4] as $i => $ago) {
            PlanTask::create(['student_id' => $this->student->id, 'day' => now()->subDays($ago)->toDateString(), 'position' => 0, 'kind' => 'lesson', 'subject' => 'Physics',
                'title' => 'Learn: Ray optics', 'tracks' => ['neet'], 'minutes' => 50, 'level' => 2, 'status' => 'done', 'done_at' => now()->subDays($ago)]);
        }
        PlanTask::create(['student_id' => $this->student->id, 'day' => now()->addDays(2)->toDateString(), 'position' => 0, 'kind' => 'practice', 'subject' => 'Chemistry',
            'title' => 'Practise: Chemical bonding', 'tracks' => ['neet'], 'minutes' => 30, 'level' => 2, 'status' => 'planned']);
        $exam = Exam::create(['code' => 'neet', 'name' => 'NEET']);
        TestAttempt::create(['student_id' => $this->student->id, 'exam_id' => $exam->id, 'kind' => 'weekly', 'title' => 'Weekly test', 'paper' => [], 'minutes' => 45,
            'started_at' => now()->subDays(1), 'deadline_at' => now()->subDays(1)->addMinutes(45), 'submitted_at' => now()->subDays(1), 'status' => 'submitted', 'score' => 62, 'max_score' => 120]);
    }

    private function sunday(int $hour = 18): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Kolkata')->setTime($hour, 5); // the same Sunday
    }

    private function inbound(string $text, string $from = '919812345678')
    {
        $body = json_encode(['entry' => [['changes' => [['value' => ['messages' => [['from' => $from, 'type' => 'text', 'text' => ['body' => $text]]]]]]]]]);

        return $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'app-secret')], $body);
    }

    public function test_the_sunday_summary_is_about_effort_and_hides_marks_unless_the_student_shares_them(): void
    {
        $bot = app(ParentBot::class);
        $this->assertSame(0, $bot->sendWeekly($this->sunday(17))); // before HQ's hour
        $this->travelTo($this->sunday(18));
        $this->assertSame(1, $bot->sendWeekly($this->sunday(18)));
        $this->assertSame(0, $bot->sendWeekly($this->sunday(19))); // once a week

        $params = array_column($this->sent[0]['template']['components'][0]['parameters'], 'text');
        $this->assertSame('mva_parent_weekly', $this->sent[0]['template']['name']);
        $this->assertSame('Lakshmi', $params[0]);
        $this->assertSame('Ravi', $params[1]);
        $this->assertStringStartsWith('3 of 7 days', $params[2]);
        $this->assertSame('weekly test done', $params[3]); // no marks: Ravi has not chosen to share them
        $this->assertStringNotContainsString('62', implode(' ', $params));
        $text = strtolower(implode(' ', $params));
        foreach (['rank', 'wellbeing', 'counsel', 'stress', 'mood'] as $never) {
            $this->assertStringNotContainsString($never, $text);
        }

        // Ravi shares his marks from the app; next week they appear.
        Sanctum::actingAs($this->student, ['study']);
        $this->getJson('/api/v1/parent')->assertOk()->assertJsonPath('linked', true)->assertJsonPath('parent', 'Lakshmi')->assertJsonPath('share_marks', false);
        $this->postJson('/api/v1/parent/share-marks', ['share_marks' => true])->assertOk()->assertJsonPath('share_marks', true);
        $w = $bot->weekly(ParentContact::query()->sole()->fresh('student.profile'));
        $this->assertSame('weekly test done, 62 out of 120 (shared by Ravi)', $w['tests']);
    }

    public function test_parents_reply_plan_help_stop_and_start_and_their_words_are_not_kept(): void
    {
        app(ParentBot::class)->syncContacts();
        $this->inbound('plan please')->assertOk()->assertJsonPath('handled', 1);
        $this->assertStringContainsString("Ravi's plan for the next 7 days", $this->sent[0]['text']['body']);
        $this->assertStringContainsString('Chemical bonding', $this->sent[0]['text']['body']);

        $this->inbound('My son seems very stressed, what should I do?');
        $this->assertStringContainsString('Reply:', $this->sent[1]['text']['body']); // HELP, nothing about wellbeing
        $this->assertSame('other', ParentMessage::query()->where('direction', 'in')->latest('id')->first()->kind);
        $this->assertStringNotContainsString('stressed', json_encode(ParentMessage::query()->get()->toArray()));

        $this->inbound('STOP');
        $this->assertNotNull(ParentContact::query()->sole()->stopped_at);
        $this->travelTo($this->sunday(18));
        $this->assertSame(0, app(ParentBot::class)->sendWeekly($this->sunday(18)));
        $this->inbound('start');
        $this->assertNull(ParentContact::query()->sole()->stopped_at);

        $this->inbound('PLAN', '919000000001'); // a number we do not know
        $this->assertStringContainsString('did not recognise', end($this->sent)['text']['body']);
    }

    public function test_the_webhook_checks_meta_signature_and_handshake(): void
    {
        $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=12345')->assertOk()->assertSee('12345');
        $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=12345')->assertForbidden();
        $body = json_encode(['entry' => []]);
        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=forged'], $body)->assertForbidden();
    }

    public function test_a_withdrawn_consent_stops_everything(): void
    {
        Consent::query()->update(['status' => 'withdrawn', 'withdrawn_at' => now()]);
        $this->travelTo($this->sunday(18));
        $this->assertSame(0, app(ParentBot::class)->sendWeekly($this->sunday(18)));
        $this->inbound('PLAN');
        $this->assertStringContainsString('did not recognise', end($this->sent)['text']['body']);
    }

    public function test_hq_sees_the_setup_preview_and_log_and_switches_whatsapp_tips(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->get('/hq/parents')->assertOk()->assertInertia(fn ($p) => $p->component('hq/parents/index')
            ->where('counts.parents', 1)->where('preview.student', 'Ravi')->where('settings.tips_whatsapp', false)->has('templates', 2));
        $this->actingAs($admin)->post('/hq/parents', ['on' => true, 'day' => 0, 'hour' => 19, 'contact' => 'help@example.test', 'tips_whatsapp' => true])->assertSessionHasNoErrors();
        $this->assertTrue((bool) AppSetting::get('tips.whatsapp'));
        $this->assertSame(19, ParentBot::settings()['hour']);
    }
}
