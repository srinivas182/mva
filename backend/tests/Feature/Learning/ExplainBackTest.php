<?php

namespace Tests\Feature\Learning;

use App\Models\AppSetting;
use App\Models\Exam;
use App\Models\ExplainBack;
use App\Models\PracticeAttempt;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoPracticeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

/** Sprint 18C: explain it back after a guided solve — kind, capped, never a mark. */
class ExplainBackTest extends TestCase
{
    use FakesAiMedia, RefreshDatabase;

    private Student $student;

    private PracticeAttempt $attempt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAiMedia();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'Asia/Kolkata'));
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $physics = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        $unit = Unit::create(['subject_id' => $physics->id, 'label' => 'Unit 9', 'title' => 'Ray optics and optical instruments', 'position' => 9]);
        (new DemoPracticeSeeder)->run();
        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi']);
        StudentProfile::create(['student_id' => $this->student->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60, 'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now()]);
        Sanctum::actingAs($this->student, ['study']);
        $s = $this->postJson('/api/v1/practice/sessions', ['kind' => 'practice', 'unit_id' => $unit->id])->assertOk()->json();
        $q = Question::find($s['next']['question']['id']);
        $wrong = $q->answer_type === 'single' ? collect($q->options)->firstWhere('is_correct', false)['label'] : ($q->answer_type === 'multiple' ? [collect($q->options)->firstWhere('is_correct', false)['label']] : $q->numerical_answer + 99);
        $r = $this->postJson("/api/v1/practice/sessions/{$s['session']['id']}/answers", ['question_id' => $q->id, 'answer' => $wrong])->assertOk()->json();
        $this->attempt = PracticeAttempt::findOrFail($r['result']['attempt_id']);
    }

    public function test_explanation_gets_a_kind_check_with_one_missing_idea(): void
    {
        $this->postJson("/api/v1/practice/attempts/{$this->attempt->id}/explain", ['text' => 'I used the lens formula with signs'])
            ->assertOk()->assertJson(['verdict' => 'got_it', 'missing' => null])->assertJsonPath('cheer', __('practice.explain.cheer_got_it'));
        $this->postJson("/api/v1/practice/attempts/{$this->attempt->id}/explain", ['text' => 'it is just bigger I think'])
            ->assertOk()->assertJson(['verdict' => 'not_yet', 'missing' => 'Name the rule you use first.']);
        $this->assertSame(2, ExplainBack::query()->where('student_id', $this->student->id)->count());
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/check/explain') && ! empty($r->data()['solution']) && $r->data()['answer'] !== '');
    }

    public function test_too_short_someone_elses_attempt_and_the_daily_cap(): void
    {
        $this->postJson("/api/v1/practice/attempts/{$this->attempt->id}/explain", ['text' => 'idk'])->assertStatus(422);
        $other = Student::create(['phone' => '+919876543211', 'consent_state' => 'granted', 'name' => 'Asha']);
        StudentProfile::create(['student_id' => $other->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60, 'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now()]);
        Sanctum::actingAs($other, ['study']);
        $this->postJson("/api/v1/practice/attempts/{$this->attempt->id}/explain", ['text' => 'I used the lens formula'])->assertNotFound();

        Sanctum::actingAs($this->student, ['study']);
        AppSetting::put('explain.rules', ['daily_cap' => 1]);
        $this->postJson("/api/v1/practice/attempts/{$this->attempt->id}/explain", ['text' => 'I used the lens formula'])->assertJson(['verdict' => 'got_it']);
        // Past the cap: no AI call, still a warm reply and the steps to compare with.
        $this->postJson("/api/v1/practice/attempts/{$this->attempt->id}/explain", ['text' => 'I used the lens formula again'])
            ->assertOk()->assertJson(['verdict' => 'unchecked', 'nudge' => __('practice.explain.compare')]);
    }
}
