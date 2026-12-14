<?php

namespace Tests\Feature\College;

use App\Enums\PortalRole;
use App\Enums\ReviewStatus;
use App\Models\AppSetting;
use App\Models\Batch;
use App\Models\BatchFaculty;
use App\Models\BatchStudent;
use App\Models\BatchTest;
use App\Models\Consent;
use App\Models\Exam;
use App\Models\Integration;
use App\Models\Package;
use App\Models\Partner;
use App\Models\PlanTask;
use App\Models\PracticeAttempt;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Seat;
use App\Models\SeatOrder;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TestAttempt;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\User;
use App\Services\College\Batches;
use App\Services\Learning\Tips;
use App\Services\Partners\Partners;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 10A + 10B: college batches (students agree first) and the faculty portal. */
class BatchesTest extends TestCase
{
    use RefreshDatabase;

    private Partner $partner;

    private User $owner;

    private User $lecturer;

    private Batch $batch;

    /** @var array<string, Unit> */
    private array $units = [];

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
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

    private function student(string $phone, string $name, ?int $birthYear = 2006): Student
    {
        $s = Student::create(['phone' => $phone, 'consent_state' => 'granted', 'name' => $name, 'birth_year' => $birthYear, 'birth_month' => $birthYear ? 1 : null]);
        StudentProfile::create(['student_id' => $s->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now()]);

        return $s;
    }

    /** An adult student joins with the class code and agrees. */
    private function join(Student $s): BatchStudent
    {
        Sanctum::actingAs($s, ['study']);
        $id = $this->postJson('/api/v1/billing/redeem', ['code' => strtolower($this->batch->code)])->assertOk()->json('batch.id');
        $this->postJson("/api/v1/college/{$id}", ['action' => 'agree'])->assertOk();

        return BatchStudent::query()->findOrFail($id);
    }

    public function test_a_student_joins_by_code_sees_what_lecturers_see_and_can_leave(): void
    {
        $this->assertMatchesRegularExpression('/^CLASS-[A-Z0-9]{4}-[A-Z0-9]{2}$/', $this->batch->code);
        $asha = $this->student('+919811111111', 'Asha Kumari');
        Sanctum::actingAs($asha, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => 'CLASS-ZZZZ-ZZ'])->assertJsonValidationErrors('code');
        $r = $this->postJson('/api/v1/billing/redeem', ['code' => strtolower($this->batch->code)])->assertOk();
        $r->assertJsonPath('batch.status', 'invited')->assertJsonPath('batch.college', 'Sri Vidya PU College')
            ->assertJsonPath('batch.lecturers.0.name', 'Prakash Physics')->assertJsonPath('batch.needs_parent', false);
        $this->assertSame(Batches::NEVER, $r->json('batch.never'));

        // Invited is not joined: the lecturer sees nobody until the student agrees.
        $this->assertSame([], $this->batch->activeStudentIds());
        $m = BatchStudent::query()->sole();
        $this->postJson("/api/v1/college/{$m->id}", ['action' => 'agree'])->assertOk()->assertJsonPath('classes.0.status', 'active');
        $this->assertSame([$asha->id], $this->batch->fresh()->activeStudentIds());

        // Another student cannot act on it; the student can leave at any time.
        Sanctum::actingAs($this->student('+919822222222', 'Ravi'), ['study']);
        $this->postJson("/api/v1/college/{$m->id}", ['action' => 'leave'])->assertNotFound();
        Sanctum::actingAs($asha, ['study']);
        $this->postJson("/api/v1/college/{$m->id}", ['action' => 'leave'])->assertOk()->assertJsonPath('classes', []);
        $this->assertSame([], $this->batch->fresh()->activeStudentIds());
    }

    public function test_numbers_added_by_the_college_become_invitations_and_under_18s_need_a_parent(): void
    {
        $ravi = $this->student('+919822222222', 'Ravi Teja', 2010);
        Consent::create(['student_id' => $ravi->id, 'given_by' => 'parent', 'parent_phone' => '+919833333333', 'parent_name' => 'Lakshmi', 'relation' => 'mother',
            'notice_version' => '1', 'purposes' => ['learning'], 'status' => 'granted', 'method' => 'whatsapp', 'granted_at' => now()]);
        $this->actingAs($this->owner)->post("/partner/batches/{$this->batch->id}/students", ['lines' => "9822222222\n9844444444\nhello"])
            ->assertSessionHas('success', fn ($s) => str_contains($s, '1 invited') && str_contains($s, '1 will be invited') && str_contains($s, 'hello'));

        // Under 18: agreeing waits for the parent, who answers on a signed link.
        Sanctum::actingAs($ravi, ['study']);
        $m = BatchStudent::query()->where('student_id', $ravi->id)->sole();
        $this->getJson('/api/v1/college')->assertJsonPath('classes.0.needs_parent', true);
        $this->postJson("/api/v1/college/{$m->id}", ['action' => 'agree'])->assertOk()->assertJsonPath('classes.0.status', 'waiting_parent');
        $msg = end($this->sent);
        $this->assertSame('mva_batch_consent', $msg['template']['name']);
        $this->assertSame('919833333333', ltrim($msg['to'], '+'));
        $this->assertSame([], $this->batch->activeStudentIds());
        $this->post("/batch-consent/{$m->id}", ['answer' => 'yes'])->assertForbidden(); // unsigned
        $link = URL::temporarySignedRoute('batch-consent.show', now()->addDays(7), ['member' => $m->id]);
        $this->get($link)->assertOk()->assertSee('Ravi')->assertSee('12 Science A')->assertSee('Never: anything about how you feel', false);
        $this->post(URL::temporarySignedRoute('batch-consent.answer', now()->addDays(7), ['member' => $m->id]), ['answer' => 'yes'])->assertRedirect();
        $this->assertSame('active', $m->fresh()->status);

        // The number not yet on MVA becomes an invitation once it signs in.
        $new = $this->student('+919844444444', 'Kavya');
        Sanctum::actingAs($new, ['study']);
        $this->getJson('/api/v1/college')->assertJsonPath('classes.0.status', 'invited')->assertJsonPath('classes.0.batch', '12 Science A');
        $this->assertSame(0, BatchStudent::query()->whereNull('student_id')->count());
    }

    public function test_a_seat_given_for_a_batch_invites_the_student_to_it(): void
    {
        $order = SeatOrder::create(['partner_id' => $this->partner->id, 'package_id' => Package::query()->where('slug', 'neet-12-months')->value('id'),
            'seats' => 1, 'list_price_inr' => 9999, 'discount_pct' => 10, 'amount_paise' => 899900, 'status' => 'paid', 'method' => 'bank', 'buyer' => ['name' => 'Trust'],
            'paid_at' => now(), 'expires_at' => now()->addYear()]);
        $seat = Seat::create(['partner_id' => $this->partner->id, 'seat_order_id' => $order->id, 'code' => 'SEAT-ABCD-EFGH', 'status' => 'available', 'batch_id' => $this->batch->id]);
        $asha = $this->student('+919811111111', 'Asha');
        Sanctum::actingAs($asha, ['study']);
        $this->postJson('/api/v1/billing/redeem', ['code' => $seat->code])->assertOk();
        $this->assertSame('invited', BatchStudent::query()->where('student_id', $asha->id)->value('status'));
        $this->assertSame('seat', BatchStudent::query()->where('student_id', $asha->id)->value('joined_via'));
    }

    public function test_only_the_colleges_own_lecturers_can_teach_a_batch_and_partner_staff_cannot_open_the_faculty_portal(): void
    {
        $other = Partner::create(['name' => 'Other', 'kind' => 'school', 'commission_pct' => 5, 'commission_months' => 12, 'active' => true]);
        $stranger = app(Partners::class)->person($other, 'Stranger', 'x@other.example', PortalRole::Faculty);
        $this->actingAs($this->owner)->put("/partner/batches/{$this->batch->id}", ['name' => '12 Science A', 'active' => true, 'faculty' => [['user_id' => $stranger->id]]])->assertStatus(422);
        $otherOwner = app(Partners::class)->person($other, 'O', 'o@other.example', PortalRole::PartnerOwner);
        app(Partners::class)->acceptTerms($other, $otherOwner, '127.0.0.1');
        $this->actingAs($otherOwner)->get("/partner/batches/{$this->batch->id}")->assertNotFound();

        $this->actingAs($this->owner)->get('/faculty')->assertForbidden();
        $stranger->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($stranger)->get("/faculty/batches/{$this->batch->id}")->assertNotFound();
        $this->actingAs($this->lecturer)->get('/dashboard')->assertRedirect('/faculty');
        $this->actingAs($this->lecturer)->get('/faculty')->assertRedirect("/faculty/batches/{$this->batch->id}");
        $this->actingAs($this->lecturer)->get('/hq/team')->assertForbidden();

        // Removing the lecturer from the college ends their batches too.
        app(Partners::class)->removePerson($this->lecturer);
        $this->assertSame(0, BatchFaculty::query()->count());
    }

    public function test_the_faculty_home_shows_the_batch_without_ranks_and_only_students_who_agreed(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $ravi = $this->student('+919822222222', 'Ravi');
        $quiet = $this->student('+919855555555', 'Kiran');
        foreach ([$asha, $ravi, $quiet] as $s) {
            $this->join($s);
        }
        $invitedOnly = $this->student('+919866666666', 'Not agreed');
        app(Batches::class)->invite($this->batch, $invitedOnly, 'added');

        // Two students fall for the same option; Ravi is stuck on Physics; Kiran has not studied.
        $phys = $this->units['Physics'];
        $q = Question::query()->where('stem', 'Physics Q0')->sole();
        $sessions = [];
        foreach ([$asha, $ravi] as $s) {
            $sessions[$s->id] = PracticeSession::create(['student_id' => $s->id, 'unit_id' => $phys->id, 'size' => 10]);
        }
        foreach ([$asha, $ravi] as $s) {
            PracticeAttempt::create(['practice_session_id' => $sessions[$s->id]->id, 'student_id' => $s->id, 'question_id' => $q->id, 'unit_id' => $phys->id, 'level' => 1, 'correct' => false, 'answer' => 'B', 'skipped' => false, 'seconds' => 30]);
        }
        for ($i = 1; $i < 9; $i++) {
            PracticeAttempt::create(['practice_session_id' => $sessions[$ravi->id]->id, 'student_id' => $ravi->id, 'question_id' => Question::query()->where('stem', "Physics Q{$i}")->value('id'), 'unit_id' => $phys->id,
                'level' => 1, 'correct' => $i === 1, 'answer' => 'B', 'skipped' => false, 'seconds' => 30]);
        }

        $page = $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}")->assertOk();
        $page->assertInertia(fn ($p) => $p->component('faculty/batch')
            ->where('home.students', 3)->where('home.active_week', 2)
            ->has('home.heatmap', 1)->where('home.heatmap.0.title', 'Physics 1') // only the lecturer's subject
            ->where('home.missed.0.stem', 'Physics Q0')->where('home.missed.0.tempting', 'tempting wrong')->where('home.missed.0.wrong', 2)
            ->etc());
        $nudge = collect($page->viewData('page')['props']['home']['nudge'])->keyBy('name');
        $this->assertContains('No study in the last 3 days', $nudge['Kiran']['why']);
        $this->assertContains('Stuck on Physics 1', $nudge['Ravi']['why']);
        $this->assertStringNotContainsString('Not agreed', json_encode($page->viewData('page')['props']));
        $this->assertStringNotContainsString('rank', strtolower(json_encode($page->viewData('page')['props']['home'])));

        // A student's page: their own learning only; someone not in the batch is not visible.
        $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}/students/{$ravi->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->where('student.name', 'Ravi')->where('student.chapters.0.title', 'Physics 1')->etc());
        $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}/students/{$invitedOnly->id}")->assertNotFound();

        // HQ can hide an item from lecturers: mistakes off means no most-missed list.
        AppSetting::put('college.hidden_items', ['mistakes']);
        Cache::flush();
        $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}")->assertInertia(fn ($p) => $p->where('home.missed', [])->etc());
    }

    public function test_focus_chapter_goes_into_plans_and_the_trap_comes_in_the_night_tip_once(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $this->join($asha);
        $this->actingAs($this->lecturer)->post("/faculty/batches/{$this->batch->id}/focus", ['unit_id' => $this->units['Biology']->id])->assertStatus(422); // not their subject
        $this->actingAs($this->lecturer)->post("/faculty/batches/{$this->batch->id}/focus", ['unit_id' => $this->units['Physics']->id])->assertSessionHasNoErrors();
        $this->assertTrue(PlanTask::query()->where('student_id', $asha->id)->where('unit_id', $this->units['Physics']->id)
            ->get()->contains(fn ($t) => str_contains((string) ($t->reason ?? json_encode($t->toArray())), 'Your lecturer suggests')));

        $q = Question::query()->where('stem', 'Physics Q3')->sole();
        $this->actingAs($this->lecturer)->post("/faculty/batches/{$this->batch->id}/trap", ['question_id' => $q->id, 'note' => 'Watch the sign of g'])->assertSessionHasNoErrors();
        $tips = app(Tips::class);
        $night = $tips->build($asha, 'night', CarbonImmutable::parse('2026-12-14', 'Asia/Kolkata'));
        $this->assertStringContainsString('Physics Q3', implode(' ', $night->lines));
        $this->assertStringContainsString('Watch the sign of g', implode(' ', $night->lines));
        $next = $tips->build($asha, 'night', CarbonImmutable::parse('2026-12-15', 'Asia/Kolkata'));
        $this->assertStringNotContainsString('Physics Q3', implode(' ', $next->lines));
    }

    public function test_a_class_test_opens_in_its_window_and_the_results_have_no_names(): void
    {
        $asha = $this->student('+919811111111', 'Asha');
        $this->join($asha);
        $this->actingAs($this->lecturer)->post("/faculty/batches/{$this->batch->id}/tests", ['kind' => 'chapter', 'exam_id' => $this->units['Biology']->subject->exam_id,
            'unit_id' => $this->units['Biology']->id, 'opens_at' => '2026-12-14T11:00', 'closes_at' => '2026-12-14T13:00'])->assertSessionHasErrors('unit_id');
        $this->actingAs($this->lecturer)->post("/faculty/batches/{$this->batch->id}/tests", ['kind' => 'chapter', 'exam_id' => $this->units['Physics']->subject->exam_id,
            'unit_id' => $this->units['Physics']->id, 'title' => '', 'opens_at' => '2026-12-14T11:00', 'closes_at' => '2026-12-14T13:00'])->assertSessionHasNoErrors();
        $t = BatchTest::query()->sole();
        $this->assertSame('Class test: Physics 1', $t->title);
        $this->assertSame('2026-12-14 05:30:00', $t->opens_at->utc()->format('Y-m-d H:i:s')); // entered in India time

        Sanctum::actingAs($asha, ['study']);
        $this->getJson('/api/v1/college/tests')->assertJsonPath('tests.0.state', 'upcoming');
        $this->postJson("/api/v1/college/tests/{$t->id}/start")->assertJsonValidationErrors('test');
        $this->travelTo(CarbonImmutable::parse('2026-12-14 12:30', 'Asia/Kolkata'));
        $paper = $this->postJson("/api/v1/college/tests/{$t->id}/start")->assertOk()->json('test');
        $attempt = TestAttempt::query()->findOrFail($paper['id']);
        $this->assertSame($t->id, $attempt->batch_test_id);
        $this->assertTrue($attempt->deadline_at->lte($t->closes_at), 'the paper ends when the window closes');
        $this->assertSame($paper['id'], $this->postJson("/api/v1/college/tests/{$t->id}/start")->json('test.id'));
        $first = collect($paper['sections'])->flatMap(fn ($s) => $s['questions'])->first();
        $this->putJson("/api/v1/tests/{$paper['id']}/responses", ['responses' => [['question_id' => $first['id'], 'answer' => 'A', 'visited' => true, 'seconds' => 30]]])->assertOk();
        $this->postJson("/api/v1/tests/{$paper['id']}/submit")->assertOk();
        $this->getJson('/api/v1/college/tests')->assertJsonPath('tests.0.done', true);

        // Not in the batch: cannot start it.
        Sanctum::actingAs($this->student('+919822222222', 'Ravi'), ['study']);
        $this->postJson("/api/v1/college/tests/{$t->id}/start")->assertNotFound();

        $r = $this->actingAs($this->lecturer)->get("/faculty/batches/{$this->batch->id}/tests/{$t->id}")->assertOk();
        $r->assertInertia(fn ($p) => $p->component('faculty/test')->where('results.taken', 1)->where('results.students', 1)->etc());
        $this->assertStringNotContainsString('Asha', json_encode($r->viewData('page')['props']['results']));
    }
}
