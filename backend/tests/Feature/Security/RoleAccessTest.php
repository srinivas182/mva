<?php

namespace Tests\Feature\Security;

use App\Enums\PortalRole;
use App\Models\CounsellorProfile;
use App\Models\PracticeSession;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\Identity\DeviceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/**
 * Sprint 25B (security audit, OWASP ASVS V4 access control): each role reaches its own portal and
 * no other; a student reaches only their own records; staff sessions cannot use the student API.
 */
class RoleAccessTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    private const HOMES = ['hq' => '/hq/students', 'partner' => '/partner', 'faculty' => '/faculty', 'mentor' => '/mentor', 'counsellor' => '/counsellor'];

    public function test_each_portal_admits_only_its_own_role(): void
    {
        $this->setUpCollege();
        $users = [
            'hq' => User::factory()->hqAdmin()->create(),
            'partner' => $this->owner,
            'faculty' => User::query()->where('email', 'prakash@srividya.example')->sole(),
            'mentor' => User::factory()->create(['role' => PortalRole::Mentor]),
            'counsellor' => tap(User::factory()->create(['role' => PortalRole::Counsellor]), fn (User $u) => CounsellorProfile::create(['user_id' => $u->id, 'qualification' => 'M.Phil Clinical Psychology', 'registration_no' => 'RCI-1', 'languages' => ['kn', 'en'], 'verified_at' => now()])),
            'expert' => User::factory()->expert(['Physics'])->create(),
        ];
        $matrix = [];
        foreach ($users as $who => $user) {
            foreach (self::HOMES as $portal => $url) {
                $this->app['auth']->forgetGuards();
                $res = $this->actingAs($user)->get($url);
                $status = $res->getStatusCode();
                // A redirect counts as entry only when it stays inside that portal.
                if ($status === 302 && ! str_contains((string) $res->headers->get('Location'), $url)) {
                    $status = 403;
                }
                $matrix[$who][$portal] = $status;
            }
        }
        foreach ($matrix as $who => $row) {
            foreach ($row as $portal => $status) {
                if ($who === $portal) {
                    $this->assertContains($status, [200, 302], "{$who} should open {$portal}"); // 302: on to their first page
                } else {
                    $this->assertNotSame(200, $status, "{$who} must not open {$portal}");
                }
            }
        }
    }

    public function test_a_student_sees_only_their_own_records_and_staff_cannot_use_the_student_api(): void
    {
        $this->setUpCollege();
        $asha = $this->student('+919811111111', 'Asha Kumari');
        $ravi = $this->student('+919822222222', 'Ravi Shankar');
        $session = PracticeSession::create(['student_id' => $ravi->id, 'unit_id' => $this->units['Physics']->id, 'size' => 5, 'level_start' => 1, 'level' => 1, 'level_best' => 1]);
        $attempt = TestAttempt::query()->create(['student_id' => $ravi->id, 'exam_id' => $this->units['Physics']->subject->exam_id, 'kind' => 'chapter', 'title' => 'Ravi only', 'status' => 'in_progress', 'minutes' => 30,
            'paper' => ['marking' => ['right' => 4, 'wrong' => -1, 'blank' => 0], 'sections' => []], 'max_score' => 0, 'started_at' => now(), 'deadline_at' => now()->addMinutes(30)]);

        Sanctum::actingAs($asha, ['study']);
        $this->assertContains($this->getJson("/api/v1/practice/sessions/{$session->id}")->getStatusCode(), [403, 404], 'another student\'s practice');
        $this->assertContains($this->getJson("/api/v1/tests/{$attempt->id}")->getStatusCode(), [403, 404], 'another student\'s test');

        // A staff session is not a student: the student API answers 401 (staff cannot hold API tokens at all).
        $this->app['auth']->forgetGuards();
        $this->actingAs(User::factory()->hqAdmin()->create())->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertFalse(method_exists(User::class, 'createToken'));
    }

    public function test_device_sign_ins_expire_after_180_days(): void
    {
        $s = Student::create(['phone' => '+919833333333', 'consent_state' => 'granted', 'name' => 'Kiran']);
        $token = app(DeviceService::class)->signIn($s, ['uid' => 'device-kiran-0001', 'platform' => 'android'], false)['token'];
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
        $this->travel(181)->days();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }
}
