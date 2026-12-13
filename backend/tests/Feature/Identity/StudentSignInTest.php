<?php

namespace Tests\Feature\Identity;

use App\Models\AuditLog;
use App\Models\Integration;
use App\Models\OtpChallenge;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StudentSignInTest extends TestCase
{
    use RefreshDatabase;

    private array $phone1 = ['uid' => 'install-aaaaaaaa', 'platform' => 'android', 'model' => 'Redmi 12C', 'app_version' => '1.0.0'];

    private array $phone2 = ['uid' => 'install-bbbbbbbb', 'platform' => 'android', 'model' => 'Samsung A05'];

    private function signIn(array $device, string $number = '98765 43210', array $extra = []): TestResponse
    {
        $this->travel(13)->minutes(); // stay under 5 codes an hour per number
        $c = $this->postJson('/api/v1/auth/otp', ['phone' => $number, 'device' => $device])->assertOk()->json();
        $code = Cache::get('dev-otp:+919876543210');

        return $this->postJson('/api/v1/auth/verify', array_merge(['challenge_id' => $c['challenge_id'], 'code' => $code, 'device' => $device], $extra));
    }

    public function test_a_new_student_signs_in_with_an_otp_and_is_asked_for_consent(): void
    {
        $c = $this->postJson('/api/v1/auth/otp', ['phone' => '+91 98765-43210', 'device' => $this->phone1])->assertOk();
        $c->assertJson(['phone' => '+9198•••••210', 'channel' => 'whatsapp', 'other_channel' => 'sms', 'resend_in' => 30]);
        $challenge = OtpChallenge::first();
        $code = Cache::get('dev-otp:+919876543210');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertNotSame($code, $challenge->code_hash, 'only a hash is stored');

        $this->postJson('/api/v1/auth/verify', ['challenge_id' => $challenge->id, 'code' => $code === '000000' ? '111111' : '000000', 'device' => $this->phone1])
            ->assertJsonValidationErrors(['code' => '4 tries left']);
        $res = $this->postJson('/api/v1/auth/verify', ['challenge_id' => $challenge->id, 'code' => $code, 'device' => $this->phone1])->assertOk();
        $res->assertJson(['student' => ['next' => 'consent', 'consent_state' => 'needed'], 'device' => ['kind' => 'phone', 'can_download' => true]]);
        $this->assertSame(1, Student::count());

        $this->withToken($res->json('token'))->getJson('/api/v1/me')->assertOk()->assertJson(['switches_left' => 2, 'device' => ['model' => 'Redmi 12C']]);
        // The code cannot be used twice.
        $this->postJson('/api/v1/auth/verify', ['challenge_id' => $challenge->id, 'code' => $code, 'device' => $this->phone1])->assertJsonValidationErrors('code');
    }

    public function test_bad_numbers_wrong_device_and_too_many_tries_are_refused(): void
    {
        $this->postJson('/api/v1/auth/otp', ['phone' => '12345', 'device' => $this->phone1])->assertJsonValidationErrors('phone');
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210'])->assertJsonValidationErrors('device');
        $c = $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210', 'device' => $this->phone1])->json();
        $code = Cache::get('dev-otp:+919876543210');
        // Another device cannot use this challenge.
        $this->postJson('/api/v1/auth/verify', ['challenge_id' => $c['challenge_id'], 'code' => $code, 'device' => $this->phone2])->assertJsonValidationErrors('code');
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/verify', ['challenge_id' => $c['challenge_id'], 'code' => $code === '999999' ? '888888' : '999999', 'device' => $this->phone1]);
        }
        $this->postJson('/api/v1/auth/verify', ['challenge_id' => $c['challenge_id'], 'code' => $code, 'device' => $this->phone1])
            ->assertJsonValidationErrors(['code' => 'Too many wrong tries']);
    }

    public function test_resend_waits_30_seconds_switches_channel_and_limits_volume(): void
    {
        $c = $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210', 'device' => $this->phone1])->json();
        $first = Cache::get('dev-otp:+919876543210');
        $this->postJson("/api/v1/auth/otp/{$c['challenge_id']}/resend", ['channel' => 'sms', 'device' => $this->phone1])->assertJsonValidationErrors(['code' => 'Please wait']);
        $this->travel(31)->seconds();
        $this->postJson("/api/v1/auth/otp/{$c['challenge_id']}/resend", ['channel' => 'sms', 'device' => $this->phone1])->assertOk()->assertJson(['channel' => 'sms']);
        $second = Cache::get('dev-otp:+919876543210');
        if ($first !== $second) {
            $this->postJson('/api/v1/auth/verify', ['challenge_id' => $c['challenge_id'], 'code' => $first, 'device' => $this->phone1])->assertJsonValidationErrors('code');
        }
        // 5 codes an hour per number.
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210', 'device' => $this->phone1])->assertOk();
        }
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210', 'device' => $this->phone1])->assertJsonValidationErrors(['phone' => 'Too many codes']);
    }

    public function test_one_active_phone_with_two_self_service_moves_a_month_then_hq_unlocks(): void
    {
        $t1 = $this->signIn($this->phone1)->assertOk()->json('token');

        // Second phone: asked to confirm the move.
        $this->signIn($this->phone2)->assertStatus(409)->assertJson(['code' => 'device_switch_needed', 'current_device' => 'Redmi 12C', 'switches_left' => 2]);
        $t2 = $this->signIn($this->phone2, extra: ['switch_device' => true])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();
        $this->withToken($t1)->getJson('/api/v1/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($t2)->getJson('/api/v1/me')->assertOk()->assertJson(['switches_left' => 1]);

        // Web is a second screen for study, and does not need a move.
        $this->app['auth']->forgetGuards();
        $web = $this->signIn(['uid' => 'browser-cccccccc', 'platform' => 'web'])->assertOk()->assertJson(['device' => ['kind' => 'web', 'can_download' => false]]);
        $student = Student::first();
        $this->assertSame(['study'], $student->tokens()->where('name', 'like', 'device:%')->latest('id')->first()->abilities);

        $this->travel(1)->minutes();
        $this->signIn($this->phone1, extra: ['switch_device' => true])->assertOk();
        $this->travel(1)->minutes();
        $this->signIn($this->phone2, extra: ['switch_device' => true])->assertStatus(423)->assertJson(['code' => 'device_locked']);

        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->post("/hq/students/{$student->id}/unlock-phone")->assertSessionHas('success');
        auth('web')->logout();
        $this->app['auth']->forgetGuards();
        $this->signIn($this->phone2)->assertOk();
        $this->assertTrue(AuditLog::where('action', 'device.hq_unlocked')->exists());

        // After 30 days the allowance is back.
        $this->travel(31)->days();
        $this->signIn($this->phone1)->assertStatus(409)->assertJson(['switches_left' => 2]);
    }

    public function test_hq_can_pause_and_resume_and_sign_out_everywhere(): void
    {
        $token = $this->signIn($this->phone1)->json('token');
        $student = Student::first();
        $admin = User::factory()->hqAdmin()->create();
        $expert = User::factory()->expert(['Physics'])->create();
        $this->actingAs($expert)->get('/hq/students')->assertForbidden();
        $this->actingAs($admin)->get('/hq/students?q=3210')->assertOk()->assertInertia(fn ($p) => $p->component('hq/students/index')->has('students.data', 1)->where('students.data.0.phone', '+9198•••••210'));
        $this->actingAs($admin)->get("/hq/students/{$student->id}")->assertOk()->assertInertia(fn ($p) => $p->has('devices', 1)->has('audit'));

        $this->actingAs($admin)->post("/hq/students/{$student->id}/suspend", ['pause' => true])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/hq/students/{$student->id}/suspend", ['pause' => true, 'reason' => 'Sharing account'])->assertSessionHas('success');
        auth('web')->logout();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $fresh = $this->signIn($this->phone1)->json('token');
        $this->app['auth']->forgetGuards();
        $this->withToken($fresh)->getJson('/api/v1/me')->assertForbidden()->assertJson(['code' => 'suspended']);
    }

    public function test_whatsapp_otp_uses_the_meta_template_and_falls_back_to_sms(): void
    {
        Integration::create(['kind' => 'whatsapp', 'provider' => 'meta', 'credentials' => ['api_key' => 'wa-token'], 'settings' => ['phone_number_id' => '1001', 'otp_template' => 'mva_login'], 'is_active' => true]);
        Integration::create(['kind' => 'sms', 'provider' => 'msg91', 'credentials' => ['api_key' => 'msg-key'], 'settings' => ['otp_template_id' => 'tpl-1'], 'is_active' => true]);
        Http::fake([
            'graph.facebook.com/*' => Http::sequence()->push(['messages' => [['id' => 'wamid']]])->push(['error' => ['message' => 'Recipient not on WhatsApp']], 400),
            'control.msg91.com/*' => Http::response(['type' => 'success']),
        ]);

        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210', 'device' => $this->phone1])->assertOk()->assertJson(['channel' => 'whatsapp']);
        Http::assertSent(function (Request $r) {
            return $r->url() === 'https://graph.facebook.com/v21.0/1001/messages' && $r->hasHeader('Authorization', 'Bearer wa-token')
                && $r['to'] === '919876543210' && $r['template']['name'] === 'mva_login'
                && preg_match('/^\d{6}$/', $r['template']['components'][0]['parameters'][0]['text']);
        });

        // WhatsApp fails for the next number → the same code goes by SMS.
        $this->postJson('/api/v1/auth/otp', ['phone' => '9123456780', 'device' => $this->phone2])->assertOk()->assertJson(['channel' => 'sms']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'msg91') && $r['template_id'] === 'tpl-1' && $r['recipients'][0]['mobiles'] === '919123456780');
    }
}
