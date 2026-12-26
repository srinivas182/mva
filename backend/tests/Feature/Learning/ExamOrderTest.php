<?php

namespace Tests\Feature\Learning;

use App\Models\Exam;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Services\Learning\Tests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 25F: a student's exams come in their own order everywhere (NEET first for "both"). */
class ExamOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_exams_follow_the_students_choice_not_the_database_order(): void
    {
        foreach (['jee-advanced' => 'JEE Advanced', 'jee-main' => 'JEE Main', 'neet-ug' => 'NEET UG'] as $code => $name) {
            Exam::create(['code' => $code, 'name' => $name]);
        }
        $s = Student::create(['phone' => '+919876500001', 'consent_state' => 'granted', 'name' => 'Ravi']);
        StudentProfile::create([
            'student_id' => $s->id, 'exam_choice' => 'both', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now(),
        ]);

        $this->assertSame(['neet-ug', 'jee-main', 'jee-advanced'], app(Tests::class)->exams($s->fresh())->pluck('code')->all());
    }
}
