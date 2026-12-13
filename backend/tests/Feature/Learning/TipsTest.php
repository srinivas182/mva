<?php

namespace Tests\Feature\Learning;

use App\Models\Exam;
use App\Models\Mistake;
use App\Models\PlanTask;
use App\Models\PushToken;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Tip;
use App\Models\Unit;
use App\Services\Learning\Tips;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoPracticeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 7A: Gargi's morning and night tips, quiet hours and notifications. */
class TipsTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private Unit $unit;

    private array $pushed = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake([Tips::PUSH_URL => function (Request $r) {
            $this->pushed[] = $r->data();

            return Http::response(['data' => [['status' => 'ok']]]);
        }]);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 06:35', 'Asia/Kolkata')); // a Monday morning
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $physics = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        $this->unit = Unit::create(['subject_id' => $physics->id, 'label' => 'Unit 9', 'title' => 'Ray optics and optical instruments', 'position' => 9]);
        (new DemoPracticeSeeder)->run();
        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi Kumar']);
        StudentProfile::create([
            'student_id' => $this->student->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now(),
        ]);
        Sanctum::actingAs($this->student, ['study']);
    }

    private function task(string $kind, string $day, string $status = 'planned', ?int $unit = null): PlanTask
    {
        return PlanTask::create(['student_id' => $this->student->id, 'day' => $day, 'kind' => $kind, 'unit_id' => $unit ?? $this->unit->id, 'subject' => 'Physics',
            'title' => $kind === 'test' ? 'Weekly test' : $this->unit->title, 'tracks' => ['neet'], 'minutes' => 20, 'status' => $status, 'done_at' => $status === 'done' ? now() : null]);
    }

    public function test_the_morning_tip_gives_todays_focus_a_trap_and_the_mistakes_due_and_is_sent(): void
    {
        $this->postJson('/api/v1/push-token', ['token' => 'ExponentPushToken[abc123]', 'platform' => 'android'])->assertOk();
        $this->postJson('/api/v1/push-token', ['token' => 'not-a-token', 'platform' => 'android'])->assertStatus(422);
        $this->task('practice', '2026-12-14');
        Mistake::create(['student_id' => $this->student->id, 'question_id' => Question::first()->id, 'unit_id' => $this->unit->id, 'due_on' => '2026-12-14']);

        $this->assertSame(1, app(Tips::class)->sendDue());
        $this->assertSame(0, app(Tips::class)->sendDue(), 'one morning tip a day');
        $tip = Tip::sole();
        $this->assertSame(['morning', 'Good morning, Ravi', 'sent'], [$tip->slot, $tip->title, $tip->pushed]);
        $this->assertStringContainsString('Today: Ray optics', $tip->lines[0]);
        $this->assertStringStartsWith('Watch out today:', $tip->lines[1]);
        $this->assertStringContainsString('One mistake from your notebook comes back today', $tip->lines[2]);
        $this->assertSame('ExponentPushToken[abc123]', $this->pushed[0][0]['to']);
        $this->assertSame('tips', $this->pushed[0][0]['channelId']);

        $feed = $this->getJson('/api/v1/tips')->assertOk()->json();
        $this->assertSame(1, $feed['unread']);
        $this->postJson("/api/v1/tips/{$tip->id}/read")->assertOk();
        $this->assertSame(0, $this->getJson('/api/v1/tips')->json('unread'));
        $this->assertSame($tip->id, $this->getJson('/api/v1/tips/latest')->json('tip.id'));
    }

    public function test_the_night_tip_is_kind_about_a_light_day_and_says_what_tomorrow_starts_with(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 21:05', 'Asia/Kolkata'));
        $this->task('lesson', '2026-12-14', 'done');
        $this->task('practice', '2026-12-14');
        $this->task('test', '2026-12-15', 'planned', null)->update(['unit_id' => null]);
        app(Tips::class)->sendDue();
        $tip = Tip::where('slot', 'night')->sole();
        $this->assertSame('Good night, Ravi', $tip->title);
        $this->assertStringContainsString('You finished one task today (20 min)', $tip->lines[0]);
        $this->assertStringContainsString('lighter than planned, and that is fine', implode(' ', $tip->lines));
        $this->assertStringContainsString('Tomorrow is your weekly test', collect($tip->lines)->last());
        $this->assertSame('no_token', $tip->pushed);
    }

    public function test_quiet_hours_and_switched_off_notifications_keep_the_tip_in_the_app_only(): void
    {
        PushToken::create(['student_id' => $this->student->id, 'token' => 'ExponentPushToken[abc]', 'platform' => 'android']);
        $this->student->profile->update(['tip_night' => '23:00']);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 23:02', 'Asia/Kolkata'));
        app(Tips::class)->sendDue();
        $this->assertSame('quiet', Tip::where('slot', 'night')->sole()->pushed);
        $this->assertSame([], $this->pushed);

        $this->student->profile->update(['notifications_ok' => false]);
        $this->travelTo(CarbonImmutable::parse('2026-12-15 06:31', 'Asia/Kolkata'));
        app(Tips::class)->sendDue();
        $this->assertSame('off', Tip::where('slot', 'morning')->sole()->pushed);
        // A tip whose time passed more than an hour ago is not sent late.
        $this->travelTo(CarbonImmutable::parse('2026-12-15 08:00', 'Asia/Kolkata'));
        Tip::query()->delete();
        $this->assertSame(0, app(Tips::class)->sendDue());
    }

    public function test_a_light_week_gets_one_cheer_and_a_mistake_coming_back_is_named(): void
    {
        foreach (range(8, 14) as $d) {
            $this->task('practice', "2026-12-{$d}", 'planned', Unit::create(['subject_id' => $this->unit->subject_id, 'label' => "U{$d}", 'title' => "Chapter {$d}", 'position' => $d])->id);
        }
        Mistake::create(['student_id' => $this->student->id, 'question_id' => Question::first()->id, 'unit_id' => $this->unit->id, 'due_on' => '2026-12-15', 'sure_but_wrong' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 21:10', 'Asia/Kolkata'));
        app(Tips::class)->sendDue();
        $tip = Tip::where('slot', 'night')->sole();
        $this->assertContains('This week was lighter than planned. One good day turns it around: start with the first task tomorrow.', $tip->lines);
        $this->assertStringContainsString('Tomorrow this comes back from your notebook', collect($tip->lines)->last());
        $this->assertTrue($tip->data['week_cheer']);

        $this->travelTo(CarbonImmutable::parse('2026-12-15 21:10', 'Asia/Kolkata'));
        app(Tips::class)->sendDue();
        $this->assertNotContains('This week was lighter than planned. One good day turns it around: start with the first task tomorrow.', Tip::whereDate('day', '2026-12-15')->where('slot', 'night')->sole()->lines);
    }

    public function test_quiet_hours_cross_midnight(): void
    {
        $this->assertTrue(Tips::quiet('22:30', '06:00', '23:00'));
        $this->assertTrue(Tips::quiet('22:30', '06:00', '05:59'));
        $this->assertFalse(Tips::quiet('22:30', '06:00', '06:00'));
        $this->assertTrue(Tips::quiet('13:00', '15:00', '14:00'));
        $this->assertFalse(Tips::quiet('13:00', '15:00', '15:30'));
    }
}
