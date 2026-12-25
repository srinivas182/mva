<?php

namespace Tests\Feature\Learning;

use App\Models\Exam;
use App\Models\Question;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Unit;
use Database\Seeders\DemoPracticeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 18D: spot the trap and be the examiner. */
class DrillsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_deck_mixes_trap_and_examiner_cards_with_one_right_choice_each(): void
    {
        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        $physics = Subject::create(['exam_id' => $exam->id, 'name' => 'Physics', 'position' => 1]);
        $unit = Unit::create(['subject_id' => $physics->id, 'label' => 'Unit 9', 'title' => 'Ray optics and optical instruments', 'position' => 9]);
        (new DemoPracticeSeeder)->run();
        $student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi']);
        Sanctum::actingAs($student, ['study']);

        $cards = collect($this->getJson("/api/v1/practice/drills?unit_id={$unit->id}")->assertOk()->json('cards'));
        $this->assertCount(8, $cards);
        $this->assertEqualsCanonicalizing(['trap', 'examiner'], $cards->pluck('kind')->unique()->values()->all());
        $this->assertCount(8, $cards->pluck('question_id')->unique());
        foreach ($cards as $c) {
            $this->assertSame(1, collect($c['choices'])->where('correct', true)->count());
            $this->assertGreaterThanOrEqual(2, count($c['choices']));
        }
        $trap = $cards->firstWhere('kind', 'trap');
        $q = Question::find($trap['question_id']);
        $right = collect($trap['choices'])->firstWhere('correct', true)['text'];
        preg_match('/chose ([A-D]) /', $trap['prompt'], $m);
        $this->assertSame(collect($q->options)->firstWhere('label', $m[1])['why_tempting'], $right);
    }
}
