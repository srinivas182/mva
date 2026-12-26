<?php

namespace Tests\Feature\Exams;

use App\Enums\ReviewStatus;
use App\Models\Exam;
use App\Models\Passage;
use App\Models\Question;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\Unit;
use App\Services\Learning\Practice;
use App\Services\Learning\Tests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 21A: JEE Advanced answer formats in a test: each section's own rule, partial marks, the risk report. */
class AdvancedFormatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_paper_marks_each_section_by_its_own_rule_and_reports_the_risk(): void
    {
        $exam = Exam::create(['code' => 'jee-advanced', 'name' => 'JEE Advanced']);
        $subject = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        $unit = Unit::create(['subject_id' => $subject->id, 'label' => 'Unit 1', 'title' => 'Optics', 'position' => 1]);
        $topic = Topic::create(['unit_id' => $unit->id, 'title' => 'Lenses', 'position' => 1]);
        $base = ['topic_id' => $topic->id, 'level' => 6, 'hints' => ['h'], 'solution_steps' => ['s'], 'concept' => 'c', 'status' => ReviewStatus::Approved];
        $opts = fn (array $right) => collect(['A', 'B', 'C', 'D'])->map(fn ($l) => ['label' => $l, 'text' => "Option {$l}", 'is_correct' => in_array($l, $right, true), 'why_tempting' => 'slip'])->all();

        $multi1 = Question::create($base + ['answer_type' => 'multiple', 'stem' => 'Which are true (1)?', 'options' => $opts(['A', 'B', 'C'])]);
        $multi2 = Question::create($base + ['answer_type' => 'multiple', 'stem' => 'Which are true (2)?', 'options' => $opts(['B', 'D'])]);
        $match = Question::create($base + ['answer_type' => 'match', 'stem' => 'Match the lens to the image.', 'options' => $opts(['C']),
            'lists' => ['left' => [['key' => 'P', 'text' => 'Convex, object beyond 2F']], 'right' => [['key' => '1', 'text' => 'Real, smaller']]]]);
        $passage = Passage::create(['topic_id' => $topic->id, 'body' => 'A lens of focal length 20 cm forms an image...']);
        $num = Question::create($base + ['answer_type' => 'numerical', 'stem' => 'Image distance in cm?', 'numerical_answer' => 60, 'tolerance' => 0.5, 'passage_id' => $passage->id]);
        $student = Student::create(['phone' => '+919800000021', 'consent_state' => 'granted', 'name' => 'Kiran']);

        $paper = ['title' => 'JEE Advanced · Paper 1', 'minutes' => 180, 'marking' => ['right' => 4, 'wrong' => -1, 'blank' => 0], 'sections' => [
            ['label' => 'Physics · one or more', 'subject' => 'Physics', 'types' => ['multiple'], 'question_ids' => [$multi1->id, $multi2->id],
                'marking' => ['right' => 4, 'wrong' => -1, 'blank' => 0, 'partial' => 'jee-advanced']],
            ['label' => 'Physics · matching', 'subject' => 'Physics', 'types' => ['match'], 'question_ids' => [$match->id]],
            ['label' => 'Physics · passage', 'subject' => 'Physics', 'types' => ['numerical'], 'question_ids' => [$num->id], 'marking' => ['right' => 2, 'wrong' => 0, 'blank' => 0]],
        ]];
        $tests = app(Tests::class);
        $a = $tests->startFixed($student, 'mock', $exam, null, $paper);
        $this->assertSame(14, $a->max_score); // 4 + 4 + 4 + 2

        $view = $tests->paper($a);
        $this->assertSame('P', $view['sections'][1]['questions'][0]['lists']['left'][0]['key']);
        $this->assertStringContainsString('focal length', $view['sections'][2]['questions'][0]['passage']['body']);

        $a = $tests->submit($a, [
            ['question_id' => $multi1->id, 'answer' => ['A', 'C']],      // two of three right: +2
            ['question_id' => $multi2->id, 'answer' => ['B', 'C']],      // a wrong tick: −1
            ['question_id' => $match->id, 'answer' => 'C'],              // +4
            ['question_id' => $num->id, 'answer' => 59.8],               // within tolerance: +2
        ]);
        $this->assertSame(7, $a->score);
        $analysis = $a->analysis;
        $this->assertSame(1, $analysis['totals']['partial']);
        $this->assertSame(1, $analysis['marks_lost_to_wrong']);
        $this->assertSame(['over_ticked' => 1, 'marks_lost' => 1, 'under_ticked' => 1, 'marks_left' => 2],
            array_intersect_key($analysis['risk'], array_flip(['over_ticked', 'marks_lost', 'under_ticked', 'marks_left'])));
        $formats = collect($analysis['formats'])->keyBy('format');
        $this->assertSame([1, 8], [$formats['one or more']['marks'], $formats['one or more']['max']]);
        $this->assertSame(2, $formats['numerical']['max']);

        $review = collect($tests->review($a))->keyBy('question_id');
        $this->assertTrue($review[$multi1->id]['partial']);
        $this->assertSame(['B'], $review[$multi1->id]['marking_coach']['missed']);
        $this->assertSame(['C'], $review[$multi2->id]['marking_coach']['extra']);

        // Practice shows the lists and the passage before the answer, never the answer itself.
        $payload = Practice::questionPayload($num);
        $this->assertStringContainsString('focal length', $payload['passage']);
        $this->assertArrayNotHasKey('numerical_answer', $payload);
        $this->assertSame('1', Practice::questionPayload($match)['lists']['right'][0]['key']);
    }
}
