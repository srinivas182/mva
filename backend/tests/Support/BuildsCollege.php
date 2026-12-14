<?php

namespace Tests\Support;

use App\Enums\PortalRole;
use App\Enums\ReviewStatus;
use App\Models\Batch;
use App\Models\BatchStudent;
use App\Models\Exam;
use App\Models\Integration;
use App\Models\Partner;
use App\Models\Question;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\User;
use App\Services\Partners\Partners;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

/** Sprint 10: a college with a NEET batch, a Physics lecturer and questions, for college tests. */
trait BuildsCollege
{
    protected Partner $partner;

    protected User $owner;

    protected User $lecturer;

    protected Batch $batch;

    /** @var array<string, Unit> */
    protected array $units = [];

    protected array $sent = [];

    protected function setUpCollege(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Kolkata'));
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*' => function (Request $r) {
            $this->sent[] = $r->data();

            return Http::response(['messages' => [['id' => 'wamid.X']]]);
        }]);
        Integration::create(['kind' => Integration::KIND_WHATSAPP, 'provider' => 'meta', 'is_active' => true,
            'settings' => ['phone_number_id' => '1234567', 'language' => 'en'], 'credentials' => ['api_key' => 'token', 'app_secret' => 's', 'verify_token' => 'v']]);

        $exam = Exam::create(['code' => 'neet-ug', 'name' => 'NEET UG']);
        foreach (['Physics', 'Chemistry', 'Biology'] as $pos => $name) {
            $subject = Subject::create(['exam_id' => $exam->id, 'name' => $name, 'position' => $pos + 1]);
            $unit = Unit::create(['subject_id' => $subject->id, 'label' => 'Unit 1', 'title' => "{$name} 1", 'position' => 1]);
            $this->units[$name] = $unit;
            $topic = Topic::create(['unit_id' => $unit->id, 'title' => "{$name} topic", 'position' => 1]);
            for ($i = 0; $i < 15; $i++) {
                Question::create(['topic_id' => $topic->id, 'level' => ($i % 5) + 1, 'answer_type' => 'single', 'stem' => "{$name} Q{$i}",
                    'options' => [['label' => 'A', 'text' => 'right', 'is_correct' => true], ['label' => 'B', 'text' => 'tempting wrong', 'is_correct' => false, 'why_wrong' => 'Sign slip']],
                    'hints' => ['h'], 'solution_steps' => ['s'], 'concept' => 'c', 'estimated_seconds' => 60, 'status' => ReviewStatus::Approved]);
            }
        }

        $this->partner = Partner::create(['name' => 'Sri Vidya PU College', 'kind' => 'school', 'phone' => '+919845012345', 'email' => 'office@srividya.example',
            'state' => 'Karnataka', 'commission_pct' => 8, 'commission_months' => 12, 'active' => true]);
        $people = app(Partners::class);
        $this->owner = $people->person($this->partner, 'Meena Rao', 'meena@srividya.example', PortalRole::PartnerOwner);
        $people->acceptTerms($this->partner, $this->owner, '127.0.0.1');

        $this->actingAs($this->owner)->post('/partner/team', ['name' => 'Prakash Physics', 'email' => 'prakash@srividya.example', 'role' => 'faculty'])->assertSessionHasNoErrors();
        $this->lecturer = User::query()->where('email', 'prakash@srividya.example')->sole();
        $this->lecturer->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($this->owner)->post('/partner/batches', ['name' => '12 Science A', 'exam_choice' => 'neet', 'exam_year' => 2027])->assertSessionHasNoErrors();
        $this->batch = Batch::query()->sole();
        $this->actingAs($this->owner)->put("/partner/batches/{$this->batch->id}", ['name' => '12 Science A', 'active' => true,
            'faculty' => [['user_id' => $this->lecturer->id, 'subject_id' => $this->units['Physics']->subject_id]]])->assertSessionHasNoErrors();
    }

    protected function student(string $phone, string $name, ?int $birthYear = 2006): Student
    {
        $s = Student::create(['phone' => $phone, 'consent_state' => 'granted', 'name' => $name, 'birth_year' => $birthYear, 'birth_month' => $birthYear ? 1 : null]);
        StudentProfile::create(['student_id' => $s->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now()]);

        return $s;
    }

    /** An adult student joins with the class code and agrees. */
    protected function join(Student $s): BatchStudent
    {
        Sanctum::actingAs($s, ['study']);
        $id = $this->postJson('/api/v1/billing/redeem', ['code' => strtolower($this->batch->code)])->assertOk()->json('batch.id');
        $this->postJson("/api/v1/college/{$id}", ['action' => 'agree'])->assertOk();

        return BatchStudent::query()->findOrFail($id);
    }
}
