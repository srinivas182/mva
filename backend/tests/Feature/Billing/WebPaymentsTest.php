<?php

namespace Tests\Feature\Billing;

use App\Models\Consent;
use App\Models\Integration;
use App\Models\Package;
use App\Models\ParentContact;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Services\Billing\Access;
use App\Services\Billing\Billing;
use App\Services\Billing\PlanReminders;
use App\Services\Messaging\ParentBot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sprint 9A: students pay on the website only; reminders and the parent bot carry the pay link. */
class WebPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private const PARENT = '+919812345678';

    private Student $student;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Billing::save(['yearly_only' => false]); // these tests cover the shorter plans HQ can switch back on (Sprint 11D)
        Http::fake([
            'api.razorpay.com/v1/orders' => Http::response(['id' => 'order_W1']),
            'graph.facebook.com/*' => function (Request $r) {
                $this->sent[] = $r->data();

                return Http::response(['messages' => [['id' => 'wamid.X']]]);
            },
        ]);
        Integration::create(['kind' => Integration::KIND_PAYMENTS, 'provider' => 'razorpay', 'is_active' => true, 'last_check_ok' => true,
            'settings' => ['key_id' => 'rzp_test_ABCDEF123'], 'credentials' => ['api_key' => 'secret', 'webhook_secret' => 'wh']]);
        Integration::create(['kind' => Integration::KIND_WHATSAPP, 'provider' => 'meta', 'is_active' => true,
            'settings' => ['phone_number_id' => '1234567', 'language' => 'en'], 'credentials' => ['api_key' => 'token', 'app_secret' => 'app-secret', 'verify_token' => 'v']]);
        Billing::save(['seller' => ['legal_name' => 'MCSpoorthi IT Solutions Private Limited', 'trade_name' => 'Mayura Consultancy Services', 'address' => 'Chintamani, Karnataka', 'gstin' => '29ABCDE1234F1Z5', 'state' => 'Karnataka', 'email' => '']]);

        $this->student = Student::create(['phone' => '+919876543210', 'consent_state' => 'granted', 'name' => 'Ravi Kumar']);
        StudentProfile::create([
            'student_id' => $this->student->id, 'exam_choice' => 'neet', 'class_level' => 'class_12', 'exam_year' => 2027, 'daily_minutes' => 60,
            'tip_morning' => '06:30', 'tip_night' => '21:00', 'quiet_start' => '22:30', 'quiet_end' => '06:00', 'notifications_ok' => false, 'onboarded_at' => now(),
        ]);
        Consent::create(['student_id' => $this->student->id, 'given_by' => 'parent', 'parent_phone' => self::PARENT, 'parent_name' => 'Lakshmi', 'relation' => 'mother',
            'notice_version' => 'v1', 'purposes' => ['learning'], 'status' => 'granted', 'method' => 'whatsapp_link', 'granted_at' => now()]);
        app(ParentBot::class)->syncContacts();
        app(Access::class)->trial($this->student); // 7 free days from today
    }

    private function bodies(): string
    {
        return json_encode($this->sent, JSON_UNESCAPED_SLASHES);
    }

    public function test_the_signed_link_shows_one_time_plans_and_opens_checkout_without_signing_in(): void
    {
        $link = Billing::payLink($this->student);
        $this->get(route('pay.plans', ['student' => $this->student->id]))->assertForbidden(); // unsigned
        $page = $this->get($link)->assertOk()->assertSee('Keep Ravi learning')->assertSee('NEET · 6 months')->assertDontSee('NEET · monthly')->assertDontSee('Kumar');
        $page->assertSee('7 days left');

        $monthly = Package::query()->where('slug', 'neet-monthly')->sole();
        $this->post($link, ['package_id' => $monthly->id, 'state' => 'Karnataka'])->assertNotFound(); // autopay is off by default

        $six = Package::query()->where('slug', 'neet-6m')->first() ?? Package::query()->where('billing', '!=', 'monthly')->whereJsonContains('exams', 'neet')->orderBy('id')->firstOrFail();
        $go = $this->post($link, ['package_id' => $six->id, 'state' => 'Karnataka'])->assertRedirect();
        $payment = Payment::query()->sole();
        $this->assertStringContainsString('/pay/'.$payment->id, $go->headers->get('Location'));
        $this->assertStringContainsString(urlencode(route('pay.done')), $go->headers->get('Location'));
        $this->get($go->headers->get('Location'))->assertOk()->assertSee('Close')->assertDontSee('Back to the app')->assertSee("method: 'upi'", false);

        $this->get(route('pay.done', ['paid' => $payment->id]))->assertSee('Payment not finished');
        $payment->update(['status' => 'paid']);
        $this->get(route('pay.done', ['paid' => $payment->id]))->assertSee('Thank you');

        $this->student->update(['status' => 'deleted']);
        $this->get($link)->assertStatus(410);
    }

    public function test_reminders_go_once_to_student_and_parent_with_the_link_and_stop_when_more_time_is_bought(): void
    {
        $r = app(PlanReminders::class);
        $this->assertSame(0, $r->send(), 'more than 3 days left');

        $this->travel(5)->days(); // 2 days left
        $this->assertSame(1, $r->send());
        $this->assertCount(2, $this->sent);
        $this->assertSame(['919876543210', '919812345678'], array_column($this->sent, 'to'));
        $this->assertSame('mva_plan_soon', $this->sent[0]['template']['name']);
        $this->assertStringContainsString('/pay/s/'.$this->student->id, $this->bodies());
        $this->assertSame(0, $r->send(), 'never twice for the same plan end');

        $this->travel(3)->days(); // ended
        $this->assertSame(1, $r->send());
        $this->assertSame('mva_plan_ended', end($this->sent)['template']['name']);

        // A parent who replied STOP gets nothing; a student with time bought gets nothing.
        ParentContact::query()->update(['stopped_at' => now()]);
        app(Access::class)->extend($this->student, 'payment', null, months: 6);
        $this->travel(1)->days();
        $this->assertSame(0, $r->send());
    }

    public function test_reminders_wait_until_payments_are_open(): void
    {
        Integration::query()->where('kind', Integration::KIND_PAYMENTS)->delete();
        $this->travel(5)->days();
        $this->assertSame(0, app(PlanReminders::class)->send());
        $this->assertSame([], $this->sent);
    }

    public function test_a_parent_replies_pay_and_gets_the_link(): void
    {
        $body = json_encode(['entry' => [['changes' => [['value' => ['messages' => [['from' => ltrim(self::PARENT, '+'), 'type' => 'text', 'text' => ['body' => 'Pay']]]]]]]]]);
        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'app-secret')], $body)->assertOk();
        $text = end($this->sent)['text']['body'];
        $this->assertStringContainsString('Ravi has 7 days left', $text);
        $this->assertStringContainsString('/pay/s/'.$this->student->id.'?expires=', $text);
    }
}
