<?php

namespace Tests\Feature\College;

use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 23D: the principal's dashboard and monthly report — learning only, batches not students, never wellbeing. */
class PrincipalReportTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCollege();
    }

    private function work(Student $s, int $n): void
    {
        $session = PracticeSession::create(['student_id' => $s->id, 'unit_id' => $this->units['Physics']->id, 'size' => $n, 'level_start' => 1, 'level' => 1, 'level_best' => 1]);
        $q = Question::query()->where('stem', 'Physics Q1')->sole();
        for ($i = 0; $i < $n; $i++) {
            PracticeAttempt::create(['practice_session_id' => $session->id, 'student_id' => $s->id, 'question_id' => $q->id, 'unit_id' => $this->units['Physics']->id,
                'level' => 2, 'answer' => ['value' => 'A'], 'correct' => $i % 2 === 0, 'skipped' => false, 'seconds' => 30]);
        }
    }

    public function test_the_principal_sees_learning_for_the_college_and_can_download_the_monthly_report(): void
    {
        $asha = $this->student('+919811111111', 'Asha Kumari');
        $ravi = $this->student('+919822222222', 'Ravi Shankar');
        $notJoined = $this->student('+919833333333', 'Not In Batch');
        $this->join($asha);
        $this->join($ravi);
        $this->work($asha, 30);
        $this->work($notJoined, 50); // not in a batch: never counted

        $page = $this->actingAs($this->owner)->get('/partner/report')->assertOk();
        $r = $page->viewData('page')['props']['report'];
        $this->assertSame('Sri Vidya PU College', $r['college']);
        $this->assertSame('December 2026', $r['month']);
        $this->assertSame(2, $r['students']);
        $this->assertSame(1, $r['active']);
        $this->assertSame(30.0, (float) $r['weeks'][5]['per_active']);
        $this->assertSame([['name' => '12 Science A', 'students' => 2, 'per_student' => 15]], array_map(fn ($b) => ['name' => $b['name'], 'students' => $b['students'], 'per_student' => (int) $b['per_student']], $r['batches']));
        $this->assertSame('NEET UG', $r['readiness'][0]['exam']);
        $json = json_encode($r);
        $this->assertStringNotContainsString('Asha', $json); // no student names
        $this->assertStringNotContainsString('wellbeing', strtolower(json_encode(array_diff_key($r, ['never' => 1]))));

        $pdf = $this->actingAs($this->owner)->get('/partner/report/pdf?month=2026-12')->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->actingAs($this->owner)->get('/partner/report?month=2026-13')->assertOk(); // a bad month falls back to this month
        $this->actingAs($this->lecturer)->get('/partner/report')->assertForbidden();
    }
}
