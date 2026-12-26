<?php

namespace Tests\Feature\Admission;

use App\Models\CertificateReminder;
use App\Models\Consent;
use App\Models\Integration;
use App\Models\ParentContact;
use App\Models\ParentMessage;
use App\Models\PushToken;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Admission\Certificates;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 22A: certificates ready early — the checklist, statuses only, and reminders to student and parent. */
class CertificatesTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*' => function (Request $r) {
                $this->sent[] = $r->data();

                return Http::response(['messages' => [['id' => 'wamid.X']]]);
            },
            'exp.host/*' => Http::response(['data' => [['status' => 'ok']]]),
        ]);
        Integration::create(['kind' => Integration::KIND_WHATSAPP, 'provider' => 'meta', 'is_active' => true,
            'settings' => ['phone_number_id' => '1234567', 'language' => 'kn'],
            'credentials' => ['api_key' => 'token', 'app_secret' => 'app-secret', 'verify_token' => 'verify-me']]);
        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi Kumar']);
        StudentProfile::create([
            'student_id' => $this->student->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => true, 'onboarded_at' => now()->subDays(10),
        ]);
        Consent::create(['student_id' => $this->student->id, 'given_by' => 'parent', 'parent_phone' => '+919812345678', 'parent_name' => 'Lakshmi', 'relation' => 'mother',
            'notice_version' => 'v1', 'purposes' => ['learning'], 'status' => 'granted', 'method' => 'whatsapp_link', 'granted_at' => now()->subDays(10)]);
        ParentContact::create(['student_id' => $this->student->id, 'phone' => '+919812345678', 'name' => 'Lakshmi']);
        Sanctum::actingAs($this->student);
    }

    private function answer(array $a): array
    {
        return $this->putJson('/api/v1/admission/certificates/answers', $a)->assertOk()->json();
    }

    public function test_a_rural_kannada_medium_sc_student_from_kalyana_karnataka_gets_their_own_list(): void
    {
        $this->getJson('/api/v1/admission/certificates')->assertOk()->assertJsonPath('answered', false)->assertJsonCount(7, 'questions');

        $list = $this->answer(['state' => 'karnataka', 'category' => 'sc', 'rural' => 'yes', 'kannada' => 'yes', 'kk' => 'yes', 'income' => 'below_2_5', 'pwd' => 'no']);
        $keys = collect($list['items'])->pluck('key');

        $this->assertTrue($list['answered']);
        $this->assertSame(['kea', 'mcc'], $list['counsellings']);
        foreach (['study_karnataka', 'caste_d', 'caste_central', 'rural', 'kannada_medium', 'kk_371j', 'income', 'marks_10', 'aadhaar'] as $k) {
            $this->assertContains($k, $keys, $k);
        }
        foreach (['caste_e', 'caste_income_f', 'obc_ncl_central', 'ews', 'pwd'] as $k) {
            $this->assertNotContains($k, $keys, $k);
        }
        $caste = collect($list['items'])->firstWhere('key', 'caste_d');
        $this->assertSame('Form D', $caste['form']);
        $this->assertStringContainsString('RD number', $caste['why']);
        $this->assertSame('https://nadakacheri.karnataka.gov.in', $caste['link']);
        // The after-results items are listed but not counted.
        $this->assertSame($keys->count() - 2, $list['total']);
        $this->assertStringContainsString('Rural study certificate (Class 1–10). Offices usually take about 30 days', (string) $list['next']); // longest wait first
    }

    public function test_a_general_merit_jee_student_from_another_state_with_higher_income_needs_little(): void
    {
        $this->student->profile->update(['exam_choice' => 'jee']);
        $list = $this->answer(['state' => 'other', 'category' => 'gm', 'rural' => 'no', 'kannada' => 'no', 'kk' => 'no', 'income' => 'above_10', 'pwd' => 'no']);

        $this->assertSame(['josaa'], $list['counsellings']);
        $this->assertSame(['marks_10', 'aadhaar', 'photos', 'marks_12', 'scorecard'], collect($list['items'])->pluck('key')->all());
    }

    public function test_only_the_status_is_stored_and_unknown_items_or_statuses_are_refused(): void
    {
        $this->answer(['state' => 'karnataka', 'category' => '2a', 'rural' => 'no', 'kannada' => 'no', 'kk' => 'no', 'income' => '2_5_to_8', 'pwd' => 'no']);

        $list = $this->putJson('/api/v1/admission/certificates/caste_income_f', ['status' => 'applied', 'rd_number' => 'RD0123456789'])->assertOk()->json();
        $this->assertSame('applied', collect($list['items'])->firstWhere('key', 'caste_income_f')['status']);
        $row = StudentCertificate::query()->first();
        $this->assertSame(['id', 'student_id', 'item', 'status', 'applied_on', 'created_at', 'updated_at'], array_keys($row->getAttributes()));
        $this->assertStringNotContainsString('RD0123', json_encode($row->toArray()));

        $this->putJson('/api/v1/admission/certificates/caste_income_f', ['status' => 'lost'])->assertUnprocessable();
        $this->putJson('/api/v1/admission/certificates/caste_d', ['status' => 'ready'])->assertNotFound(); // not on a 2A student's list
        $this->putJson('/api/v1/admission/certificates/answers', ['category' => 'xyz'])->assertUnprocessable();
    }

    public function test_reminders_go_monthly_in_class_12_to_the_student_and_in_kannada_to_the_parent(): void
    {
        $this->answer(['state' => 'karnataka', 'category' => 'cat1', 'rural' => 'yes', 'kannada' => 'no', 'kk' => 'no', 'income' => 'below_2_5', 'pwd' => 'no']);
        PushToken::create(['student_id' => $this->student->id, 'token' => 'ExponentPushToken[abc]', 'platform' => 'android']);
        $svc = app(Certificates::class);

        // Class 11 time of year (before June 2026): nothing.
        $this->assertSame(0, $svc->remind(CarbonImmutable::create(2026, 3, 10, 19, 0, 0, 'Asia/Kolkata')));
        // July 2026, after the 5th, evening: one push and one Kannada WhatsApp to the parent.
        $july = CarbonImmutable::create(2026, 7, 6, 19, 0, 0, 'Asia/Kolkata');
        $this->assertSame(2, $svc->remind($july));
        $this->assertSame(0, $svc->remind($july->addDays(3))); // not twice in a month
        $this->assertSame(2, CertificateReminder::query()->where('period', '2026-07')->count());

        $msg = ParentMessage::query()->where('kind', 'certificates')->firstOrFail();
        $this->assertSame('kn', $msg->data['locale']);
        $body = json_encode($this->sent, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('mva_parent_certificates_kn', $body);
        $this->assertStringContainsString('ಗ್ರಾಮೀಣ ವ್ಯಾಸಂಗ ಪ್ರಮಾಣಪತ್ರ', $body);
        $this->assertStringContainsString('ಪಡಿತರ ಚೀಟಿ', $body);

        // Weekly in the final months before results.
        $this->assertSame(2, $svc->remind(CarbonImmutable::create(2027, 4, 20, 19, 0, 0, 'Asia/Kolkata')));
        $this->assertSame(2, $svc->remind(CarbonImmutable::create(2027, 4, 27, 19, 0, 0, 'Asia/Kolkata')));

        // Everything ready: no more reminders.
        foreach (StudentCertificate::query()->get() as $c) {
            $c->delete();
        }
        foreach (app(Certificates::class)->checklist($this->student->fresh())['items'] as $i) {
            if (! $i['after_results']) {
                StudentCertificate::create(['student_id' => $this->student->id, 'item' => $i['key'], 'status' => 'ready']);
            }
        }
        $this->assertSame(0, $svc->remind(CarbonImmutable::create(2027, 5, 4, 19, 0, 0, 'Asia/Kolkata')));
    }

    public function test_a_parent_who_stopped_or_withdrew_consent_gets_nothing_and_the_student_can_send_the_list(): void
    {
        $this->answer(['state' => 'karnataka', 'category' => 'gm', 'rural' => 'no', 'kannada' => 'yes', 'kk' => 'no', 'income' => '2_5_to_8', 'pwd' => 'no']);
        $this->postJson('/api/v1/admission/certificates/parent')->assertOk()->assertJsonPath('sent', 1);
        $this->assertStringContainsString('ಇಡಬ್ಲ್ಯೂಎಸ್', json_encode($this->sent, JSON_UNESCAPED_UNICODE)); // EWS below ₹8 lakh

        ParentContact::query()->update(['stopped_at' => now()]);
        $this->postJson('/api/v1/admission/certificates/parent')->assertOk()->assertJsonPath('sent', 0);
        $this->getJson('/api/v1/admission/certificates')->assertJsonPath('parent', false);
    }

    public function test_hq_sees_counts_only_and_can_override_with_official_links(): void
    {
        $this->answer(['state' => 'karnataka', 'category' => 'sc', 'rural' => 'no', 'kannada' => 'no', 'kk' => 'no', 'income' => 'below_2_5', 'pwd' => 'no']);
        $this->putJson('/api/v1/admission/certificates/caste_d', ['status' => 'ready'])->assertOk();
        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->get('/hq/admission')->assertOk()
            ->assertInertia(fn ($p) => $p->component('hq/admission/index')->where('certificates.students_answered', 1));
        $this->actingAs($hq)->post('/hq/admission/certificates/caste_d', ['days' => 30, 'link' => 'https://example.com/x'])->assertSessionHasErrors('link');
        $this->actingAs($hq)->post('/hq/admission/certificates/caste_d', ['days' => 30, 'link' => 'https://sevasindhu.karnataka.gov.in'])->assertSessionHasNoErrors();
        Sanctum::actingAs($this->student);
        $item = collect($this->getJson('/api/v1/admission/certificates')->json('items'))->firstWhere('key', 'caste_d');
        $this->assertSame(30, $item['usual_days']);
        $this->assertSame('https://sevasindhu.karnataka.gov.in', $item['link']);
    }
}
