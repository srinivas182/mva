<?php

namespace Tests\Feature\Exams;

use App\Enums\ReviewStatus;
use App\Models\Exam;
use App\Models\Question;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\Unit;
use App\Services\Learning\Practice;
use App\Services\Learning\Tests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 24C: papers are bilingual as NTA prints them (NEET, JEE Main); JEE Advanced stays English. */
class BilingualPaperTest extends TestCase
{
    use RefreshDatabase;

    private function question(Exam $exam, array $translations = []): Question
    {
        $subject = Subject::firstOrCreate(['exam_id' => $exam->id, 'name' => 'Physics'], ['position' => 1]);
        $unit = Unit::firstOrCreate(['subject_id' => $subject->id, 'title' => 'Optics'], ['label' => 'Unit 1', 'position' => 1]);
        $topic = Topic::firstOrCreate(['unit_id' => $unit->id, 'title' => 'Lenses'], ['position' => 1]);
        $opts = collect(['A', 'B', 'C', 'D'])->map(fn ($l) => ['label' => $l, 'text' => "Option {$l}", 'is_correct' => $l === 'A', 'why_tempting' => 'slip'])->all();

        return Question::create(['topic_id' => $topic->id, 'level' => 3, 'hints' => ['h'], 'solution_steps' => ['s'], 'concept' => 'c', 'status' => ReviewStatus::Approved,
            'answer_type' => 'single', 'stem' => 'A convex lens has focal length 20 cm…', 'options' => $opts, 'translations' => $translations]);
    }

    public function test_neet_and_jee_main_show_kannada_and_jee_advanced_stays_english(): void
    {
        $kn = ['kn' => ['stem' => 'ಒಂದು ಪೀನ ಮಸೂರದ ನಾಭಿ ದೂರ 20 cm…', 'options' => ['A' => 'ಆಯ್ಕೆ A', 'B' => 'ಆಯ್ಕೆ B']]];
        $student = Student::create(['phone' => '+919800000031', 'consent_state' => 'granted', 'name' => 'Ravi']);
        $tests = app(Tests::class);

        $neet = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $q = $this->question($neet, $kn);
        $paper = fn ($q) => ['title' => 'Mock', 'minutes' => 60, 'marking' => ['right' => 4, 'wrong' => -1, 'blank' => 0], 'sections' => [
            ['label' => 'Physics', 'subject' => 'Physics', 'types' => ['single'], 'question_ids' => [$q->id]]]];
        $view = $tests->paper($tests->startFixed($student, 'mock', $neet, null, $paper($q)));
        $this->assertSame('ಒಂದು ಪೀನ ಮಸೂರದ ನಾಭಿ ದೂರ 20 cm…', $view['sections'][0]['questions'][0]['kn']['stem']);
        $this->assertSame('ಆಯ್ಕೆ B', $view['sections'][0]['questions'][0]['kn']['options']['B']);
        $this->assertSame('A convex lens has focal length 20 cm…', $view['sections'][0]['questions'][0]['stem']); // English always there

        $adv = Exam::create(['code' => 'jee-advanced', 'name' => 'JEE Advanced']);
        $q2 = $this->question($adv, $kn);
        $view = $tests->paper($tests->startFixed($student, 'mock', $adv, null, $paper($q2)));
        $this->assertNull($view['sections'][0]['questions'][0]['kn']);

        // Practice carries the Kannada version; a question not yet written in Kannada carries none.
        $this->assertSame('ಆಯ್ಕೆ A', Practice::questionPayload($q)['kn']['options']['A']);
        $this->assertNull(Practice::questionPayload($this->question($neet, ['kn' => ['stem' => '  ']]))['kn']);
        $this->assertStringNotContainsString('is_correct', json_encode(Practice::questionPayload($q)));
    }
}
