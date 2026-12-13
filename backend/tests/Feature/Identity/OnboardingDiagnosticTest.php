<?php

namespace Tests\Feature\Identity;

use App\Enums\ReviewStatus;
use App\Models\Diagnostic;
use App\Models\Exam;
use App\Models\Question;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\Unit;
use App\Services\Content\Publishing;
use App\Services\Learning\DiagnosticEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OnboardingDiagnosticTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private array $profile = [
        'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 120,
        'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 13));
        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi']);
        Sanctum::actingAs($this->student, ['study']);
    }

    /** NEET with Physics (2 chapters) and Biology (1 chapter); approved questions at L1–L5, plus drafts. */
    private function bank(): void
    {
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        foreach (['Physics' => ['Optics', 'Mechanics'], 'Biology' => ['Cell']] as $name => $units) {
            $subject = Subject::create(['exam_id' => $exam->id, 'name' => $name, 'position' => $name === 'Physics' ? 1 : 2]);
            foreach ($units as $i => $title) {
                $unit = Unit::create(['subject_id' => $subject->id, 'label' => 'Unit '.($i + 1), 'title' => $title, 'position' => $i]);
                $topic = Topic::create(['unit_id' => $unit->id, 'title' => "{$title} basics", 'position' => 1]);
                foreach (range(1, 5) as $level) {
                    foreach (range(1, 3) as $n) {
                        Question::create([
                            'topic_id' => $topic->id, 'level' => $level, 'answer_type' => 'single', 'stem' => "{$title} L{$level} Q{$n}?",
                            'options' => [['label' => 'A', 'text' => 'right', 'is_correct' => true], ['label' => 'B', 'text' => 'wrong', 'is_correct' => false]],
                            'status' => ReviewStatus::Approved,
                        ]);
                    }
                }
                Question::create(['topic_id' => $topic->id, 'level' => 1, 'answer_type' => 'single', 'stem' => "{$title} draft?", 'options' => [['label' => 'A', 'text' => 'x', 'is_correct' => true]], 'status' => ReviewStatus::InReview, 'flagged' => true]); // failed a check: never live
            }
        }
    }

    public function test_onboarding_needs_consent_and_saves_choices_and_tip_times(): void
    {
        $this->student->update(['consent_state' => 'parent_pending']);
        $this->getJson('/api/v1/onboarding')->assertForbidden()->assertJson(['code' => 'consent_needed', 'next' => 'parent_consent']);
        $this->student->update(['consent_state' => 'granted']);

        $this->getJson('/api/v1/onboarding')->assertOk()->assertJson(['profile' => null, 'options' => ['exam_year' => [2027, 2028]]]);
        $this->postJson('/api/v1/onboarding', array_merge($this->profile, ['tip_morning' => '25:00', 'exam_choice' => 'cat']))->assertJsonValidationErrors(['tip_morning', 'exam_choice']);
        $this->bank();
        $this->postJson('/api/v1/onboarding', $this->profile)->assertOk()->assertJson(['student' => ['next' => 'diagnostic']]);
        $this->assertSame(['neet'], $this->student->fresh()->profile->tracks());
        $this->assertSame(['neet', 'jee'], $this->student->fresh()->profile->fill(['exam_choice' => 'both'])->tracks());
    }

    public function test_check_is_not_offered_until_teachers_have_approved_questions(): void
    {
        $this->postJson('/api/v1/onboarding', $this->profile)->assertJson(['student' => ['next' => 'home']]); // no check to send them to yet
        $this->postJson('/api/v1/diagnostics', ['track' => 'jee'])->assertJsonValidationErrors(['track' => 'Choose this exam']);
        $this->postJson('/api/v1/diagnostics', ['track' => 'neet'])->assertStatus(409)->assertJson(['code' => 'diagnostic_not_ready']);

        // Once approved questions exist, the next app start offers the check.
        $this->bank();
        $this->getJson('/api/v1/me')->assertJson(['student' => ['next' => 'diagnostic']]);
        // NEET and JEE, with only NEET's check possible: after NEET's check the student goes home, not to an empty JEE check.
        $this->student->profile->update(['exam_choice' => 'both']);
        $this->student->diagnostics()->create(['track' => 'neet', 'status' => 'completed', 'exam_id' => Exam::query()->value('id'), 'plan' => []]);
        $this->getJson('/api/v1/me')->assertJson(['student' => ['next' => 'home']]);
    }

    public function test_toughness_rises_with_correct_answers_and_falls_gently_and_no_answers_leak(): void
    {
        $this->bank();
        $this->postJson('/api/v1/onboarding', $this->profile);
        $start = $this->postJson('/api/v1/diagnostics', ['track' => 'neet'])->assertOk()->json();
        $this->assertSame(['Physics', 'Biology'], $start['diagnostic']['subjects']);
        $this->assertSame(16, $start['next']['progress']['total']);
        $this->assertStringNotContainsString('is_correct', json_encode($start['next']));
        $id = $start['diagnostic']['id'];

        $levels = [];
        $next = $start['next'];
        // Physics: right, right, right, right (capped at L4), wrong, skip, right, right.
        foreach ([true, true, true, true, false, 'skip', true, true] as $answer) {
            $q = Question::find($next['question']['id']);
            $this->assertTrue(Publishing::isLive($q), 'only live questions (a question that failed a check never appears)');
            $levels[] = $q->level;
            $payload = $answer === 'skip' ? ['skipped' => true] : ['answer' => $answer ? 'A' : 'B'];
            $next = $this->postJson("/api/v1/diagnostics/{$id}/answers", $payload + ['question_id' => $q->id, 'seconds' => 40])->assertOk()->json('next');
        }
        $this->assertSame([1, 2, 3, 4, 4, 3, 2, 3], $levels);
        $this->assertSame('Biology', $next['subject']);
        $this->assertSame(1, Question::find($next['question']['id'])->level, 'each subject starts easy');

        // Wrong question id is refused; answers must be for the question on screen.
        $this->postJson("/api/v1/diagnostics/{$id}/answers", ['question_id' => 999999, 'answer' => 'A', 'seconds' => 5])->assertJsonValidationErrors('question_id');
        // Chapters rotate: both Physics chapters were sampled.
        $this->assertSame(2, Diagnostic::find($id)->answers()->where('subject_id', Subject::where('name', 'Physics')->value('id'))->distinct()->count('unit_id'));
    }

    public function test_pausing_resumes_and_finishing_gives_an_encouraging_starting_map_without_a_score(): void
    {
        $this->bank();
        $this->postJson('/api/v1/onboarding', $this->profile);
        $id = $this->postJson('/api/v1/diagnostics', ['track' => 'neet'])->json('diagnostic.id');
        $first = $this->getJson("/api/v1/diagnostics/{$id}/next")->json('next.question.id');
        // "Pause": starting again returns the same check and the same question.
        $this->assertSame($id, $this->postJson('/api/v1/diagnostics', ['track' => 'neet'])->json('diagnostic.id'));
        $this->assertSame($first, $this->getJson("/api/v1/diagnostics/{$id}/next")->json('next.question.id'));
        $this->getJson("/api/v1/diagnostics/{$id}/map")->assertStatus(409);

        $done = false;
        $i = 0;
        while (! $done) {
            $q = Question::with('topic.unit.subject')->find($this->getJson("/api/v1/diagnostics/{$id}/next")->json('next.question.id'));
            // Strong in Optics, new in Cell, mixed in Mechanics.
            $right = match ($q->topic->unit->title) {
                'Optics' => true, 'Cell' => false, default => $i++ % 2 === 0
            };
            $done = $this->postJson("/api/v1/diagnostics/{$id}/answers", ['question_id' => $q->id, 'answer' => $right ? 'A' : 'B', 'seconds' => 60])->json('done');
        }

        $map = $this->getJson("/api/v1/diagnostics/{$id}/map")->assertOk()->json();
        $this->assertSame('home', $map['student']['next']);
        $states = collect($map['map']['subjects'])->flatMap(fn ($s) => $s['units'])->pluck('state', 'title')->all();
        $this->assertSame('strong', $states['Unit 1 · Optics']);
        $this->assertSame('new', $states['Unit 1 · Cell']);
        $this->assertStringStartsWith('Great start! You already know Optics', $map['map']['message']);
        $this->assertContains('Unit 1 · Cell', array_column($map['map']['first_week'], 'title'));
        $json = json_encode($map);
        foreach (['score', 'rank', 'percent'] as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $json);
        }
        $this->postJson("/api/v1/diagnostics/{$id}/answers", ['question_id' => 1, 'answer' => 'A', 'seconds' => 1])->assertJsonValidationErrors('question_id');
        $this->assertSame(16 * 60, Diagnostic::find($id)->seconds_used);
        // Starting again shows the finished check (no retake), and onboarding lists it.
        $this->postJson('/api/v1/diagnostics', ['track' => 'neet'])->assertJson(['diagnostic' => ['id' => $id, 'status' => 'completed'], 'next' => null]);
        $this->getJson('/api/v1/onboarding')->assertJson(['checks' => [['id' => $id, 'track' => 'neet', 'status' => 'completed']]]);
    }

    public function test_a_student_cannot_see_another_students_check_and_numeric_answers_use_tolerance(): void
    {
        $this->bank();
        $this->postJson('/api/v1/onboarding', $this->profile);
        $id = $this->postJson('/api/v1/diagnostics', ['track' => 'neet'])->json('diagnostic.id');
        $other = Student::create(['phone' => '+919123456780', 'consent_state' => 'granted']);
        Sanctum::actingAs($other, ['study']);
        $this->getJson("/api/v1/diagnostics/{$id}/next")->assertNotFound();

        $q = new Question(['answer_type' => 'numerical', 'numerical_answer' => 2.5, 'tolerance' => 0.05]);
        $this->assertTrue(DiagnosticEngine::isCorrect($q, '2.54'));
        $this->assertFalse(DiagnosticEngine::isCorrect($q, 2.6));
        $m = new Question(['answer_type' => 'multiple', 'options' => [['label' => 'A', 'is_correct' => true], ['label' => 'C', 'is_correct' => true], ['label' => 'B', 'is_correct' => false]]]);
        $this->assertTrue(DiagnosticEngine::isCorrect($m, ['C', 'A']));
        $this->assertFalse(DiagnosticEngine::isCorrect($m, ['A']));
    }
}
