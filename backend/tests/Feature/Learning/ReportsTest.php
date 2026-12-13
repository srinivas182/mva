<?php

namespace Tests\Feature\Learning;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\ContentReport;
use App\Models\Exam;
use App\Models\Mistake;
use App\Models\PracticeAttempt;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoPracticeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 5E: open publishing with "Report a problem", auto-pause, fixes and re-checking answers. */
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'Asia/Kolkata'));
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $physics = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        $this->unit = Unit::create(['subject_id' => $physics->id, 'label' => 'Unit 9', 'title' => 'Ray optics and optical instruments', 'position' => 9]);
        (new DemoPracticeSeeder)->run();
    }

    private function student(string $phone): Student
    {
        $s = Student::create(['phone' => $phone, 'consent_state' => 'granted', 'name' => 'Student']);
        StudentProfile::create([
            'student_id' => $s->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now(),
        ]);
        Sanctum::actingAs($s, ['study']);

        return $s;
    }

    private function packIds(): array
    {
        return collect($this->getJson("/api/v1/units/{$this->unit->id}/practice-pack")->assertOk()->json('questions'))->pluck('id')->all();
    }

    public function test_checked_questions_go_live_unless_a_check_failed_and_the_switch_restores_expert_approval(): void
    {
        $this->student('+919800000001');
        [$a, $b, $c] = Question::query()->orderBy('id')->take(3)->get()->all();
        $a->update(['status' => ReviewStatus::InReview]);                    // passed the checks, not reviewed yet
        $b->update(['status' => ReviewStatus::InReview, 'flagged' => true]); // a check failed
        $c->update(['status' => ReviewStatus::Rejected]);

        $ids = $this->packIds();
        $this->assertContains($a->id, $ids);
        $this->assertNotContains($b->id, $ids);
        $this->assertNotContains($c->id, $ids);

        AppSetting::put('content.publishing', ['expert_approval' => true]);
        $this->assertNotContains($a->id, $this->packIds());
    }

    public function test_three_students_reporting_hides_an_item_until_hq_fixes_it_and_reporters_are_thanked(): void
    {
        $q = Question::query()->orderBy('id')->first();
        foreach (['+919800000001', '+919800000002'] as $i => $phone) {
            $this->student($phone);
            $this->postJson('/api/v1/reports', ['kind' => 'question', 'id' => $q->id, 'reason' => 'wrong_answer', 'note' => 'B looks right'])->assertOk();
        }
        // The same student again counts once.
        $this->postJson('/api/v1/reports', ['kind' => 'question', 'id' => $q->id, 'reason' => 'typo'])->assertOk();
        $this->assertFalse($q->fresh()->paused);
        $third = $this->student('+919800000003');
        $this->postJson('/api/v1/reports', ['kind' => 'question', 'id' => $q->id, 'reason' => 'wrong_answer'])->assertOk();
        $this->assertTrue($q->fresh()->paused);
        $this->assertNotContains($q->id, $this->packIds());
        $this->assertSame(3, ContentReport::count());

        $expert = User::factory()->expert(['Physics'])->create(['name' => 'Physics Reviewer', 'email' => 'reviewer@example.test']);
        $this->actingAs($expert)->get('/hq/reports')->assertOk()->assertInertia(fn ($p) => $p->component('hq/reports/index')
            ->has('items', 1)->where('items.0.students', 3)->where('items.0.paused', true)->where('items.0.reasons.wrong_answer', 2)
            ->where('items.0.edit_url', route('review.questions.show', $q))->where('canManage', false));
        // Experts fix reports but cannot change the publishing switch.
        $this->actingAs($expert)->post('/hq/reports/settings', ['expert_approval' => true, 'pause_after_reports' => 3])->assertForbidden();
        $this->actingAs($expert)->post("/hq/reports/question/{$q->id}", ['outcome' => 'fixed'])->assertSessionHasNoErrors();
        $this->assertFalse($q->fresh()->paused);

        Sanctum::actingAs($third, ['study']);
        $mine = $this->getJson('/api/v1/reports')->assertOk()->json('reports');
        $this->assertSame(['fixed', true], [$mine[0]['status'], $mine[0]['new']]);
        $this->assertFalse($this->getJson('/api/v1/reports')->json('reports.0.new'), 'the thank-you shows once');
    }

    public function test_a_fixed_answer_key_checks_earlier_answers_again_and_clears_wrong_mistakes(): void
    {
        $this->student('+919800000001');
        $q = Question::query()->where('answer_type', 'single')->orderBy('level')->orderBy('id')->first();
        $wrongLabel = collect($q->options)->firstWhere('is_correct', false)['label'];
        $this->postJson('/api/v1/practice/sync', ['sittings' => [['unit_id' => $this->unit->id, 'answers' => [
            ['client_id' => 'x1', 'question_id' => $q->id, 'answer' => $wrongLabel],
        ]]]])->assertOk();
        $this->assertSame(1, Mistake::count());

        // The student was right: the key was wrong. HQ fixes the key and marks the report fixed.
        $this->postJson('/api/v1/reports', ['kind' => 'question', 'id' => $q->id, 'reason' => 'wrong_answer'])->assertOk();
        $q->update(['options' => collect($q->options)->map(fn ($o) => ['is_correct' => $o['label'] === $wrongLabel] + $o)->all()]);
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->post("/hq/reports/question/{$q->id}", ['outcome' => 'fixed'])->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($m) => str_contains($m, '1 changed, 1 mistakes taken out'));
        $this->assertTrue(PracticeAttempt::first()->correct);
        $this->assertSame(0, Mistake::count());
    }

    public function test_every_kind_can_be_reported_and_nonsense_is_refused(): void
    {
        $this->student('+919800000001');
        $cards = ContentItem::query()->where('type', ContentType::Flashcards)->first();
        $this->postJson('/api/v1/reports', ['kind' => 'flashcard', 'id' => $cards->id, 'card' => 2, 'reason' => 'typo'])->assertOk();
        $this->postJson('/api/v1/reports', ['kind' => 'examiner', 'id' => $this->unit->id, 'reason' => 'unclear'])->assertOk();
        $this->assertSame(2, ContentReport::where('status', 'open')->count());
        $this->assertSame(['card' => 2, 'kind' => 'flashcard'], ContentReport::first()->detail);

        $this->postJson('/api/v1/reports', ['kind' => 'question', 'id' => 999999, 'reason' => 'typo'])->assertStatus(422);
        $this->postJson('/api/v1/reports', ['kind' => 'homework', 'id' => 1, 'reason' => 'typo'])->assertStatus(422);
        $this->postJson('/api/v1/reports', ['kind' => 'question', 'id' => 1, 'reason' => 'boring'])->assertStatus(422);

        // HQ: "Nothing wrong" closes it; "Remove" takes it away from students.
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->post("/hq/reports/item/{$cards->id}", ['outcome' => 'dismissed'])->assertSessionHasNoErrors();
        $this->assertSame('dismissed', ContentReport::first()->status);
        $examiner = ContentItem::query()->where('type', ContentType::ExaminerCard)->first();
        $this->actingAs($admin)->post("/hq/reports/item/{$examiner->id}", ['outcome' => 'removed'])->assertSessionHasNoErrors();
        $this->assertSame(ReviewStatus::Rejected, $examiner->fresh()->status);
        $this->actingAs($admin)->post('/hq/reports/settings', ['expert_approval' => true, 'pause_after_reports' => 5])->assertSessionHasNoErrors();
        $this->assertSame(['expert_approval' => true, 'pause_after_reports' => 5], AppSetting::get('content.publishing'));
    }
}
