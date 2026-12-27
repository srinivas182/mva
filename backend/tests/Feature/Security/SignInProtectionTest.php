<?php

namespace Tests\Feature\Security;

use App\Enums\PortalRole;
use App\Models\AppSetting;
use App\Models\Integration;
use App\Models\OtpChallenge;
use App\Models\SecurityEvent;
use App\Models\StaffDevice;
use App\Models\Student;
use App\Models\User;
use App\Services\Security\BotCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sprint 26A: OTP pumping limits, the human and genuine-app checks, staff lockout and new-device alerts. */
class SignInProtectionTest extends TestCase
{
    use RefreshDatabase;

    private array $web = ['uid' => 'install-wwwwwwww', 'platform' => 'web'];

    private array $android = ['uid' => 'install-aaaaaaaa', 'platform' => 'android'];

    private function assertMailCount(int $n): void
    {
        $this->assertSame($n, app('mailer')->getSymfonyTransport()->messages()->count());
    }

    private function used(string $phone, int $sends, string $ip = '127.0.0.1'): void
    {
        OtpChallenge::create(['phone' => $phone, 'purpose' => 'login', 'code_hash' => 'x', 'channel' => 'sms', 'sends' => $sends, 'ip' => $ip, 'last_sent_at' => now(), 'expires_at' => now()->addMinutes(5)]);
    }

    public function test_one_network_cannot_ask_for_unlimited_codes_but_a_college_lab_is_not_blocked_early(): void
    {
        $this->used('+919000000001', 59);
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210', 'device' => $this->web])->assertOk();
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543211', 'device' => $this->web])
            ->assertStatus(422)->assertJsonPath('errors.phone.0', 'Too many sign-in codes from this network. Please try again in an hour.');
        $this->assertTrue(SecurityEvent::where('type', 'otp.ip_limit')->exists());

        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543212', 'device' => $this->web], ['REMOTE_ADDR' => '10.0.0.9'])->assertOk();
    }

    public function test_above_the_national_ceiling_only_registered_numbers_get_codes_and_hq_is_alerted(): void
    {
        User::factory()->create(['role' => PortalRole::HqAdmin, 'email' => 'hq@mva.test']);
        AppSetting::put('security.sign_in', ['national_day' => 100]);
        $this->used('+919000000001', 50, '10.1.1.1');
        $this->used('+919000000002', 50, '10.1.1.2');
        Student::create(['phone' => '+919876500001', 'consent_state' => 'granted']);

        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210', 'device' => $this->web])
            ->assertStatus(503)->assertJsonPath('code', 'signups_paused');
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876500001', 'device' => $this->web])->assertOk();
        $this->assertTrue(SecurityEvent::where('type', 'otp.national_hard')->where('severity', 'alert')->exists());
        $this->assertMailCount(1); // one email an hour per kind of alert
    }

    public function test_web_sign_in_needs_the_human_check_once_turnstile_is_connected(): void
    {
        Integration::create(['kind' => BotCheck::KIND_TURNSTILE, 'provider' => 'turnstile', 'credentials' => ['api_key' => 'secret'], 'settings' => ['site_key' => '0x4AAAAAAA-site'], 'is_active' => true]);
        $this->getJson('/api/v1/auth/security-config')->assertOk()->assertJson(['turnstile_site_key' => '0x4AAAAAAA-site', 'integrity' => null]);

        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210', 'device' => $this->web])->assertStatus(422); // no token at all
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210', 'device' => $this->web, 'bot_token' => 'bad'])
            ->assertStatus(422)->assertJsonPath('errors.phone.0', 'Please complete the check that you are a person, then try again.');
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210', 'device' => $this->web, 'bot_token' => 'good'])->assertOk();
        $this->assertSame(2, SecurityEvent::where('type', 'otp.bot_failed')->count());
    }

    public function test_an_outage_at_cloudflare_never_locks_students_out(): void
    {
        Integration::create(['kind' => BotCheck::KIND_TURNSTILE, 'provider' => 'turnstile', 'credentials' => ['api_key' => 'secret'], 'settings' => ['site_key' => 'k'], 'is_active' => true]);
        Http::fake(fn () => throw new ConnectionException('down'));
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210', 'device' => $this->web, 'bot_token' => 'any'])->assertOk();
        $this->assertTrue(SecurityEvent::where('type', 'otp.check_unavailable')->exists());
    }

    public function test_android_codes_need_a_play_integrity_verdict_for_this_number_once_switched_on(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        Integration::create(['kind' => BotCheck::KIND_INTEGRITY, 'provider' => 'google', 'is_active' => true,
            'credentials' => ['api_key' => json_encode(['client_email' => 'mva@p.iam.gserviceaccount.com', 'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token'])],
            'settings' => ['package_name' => 'com.mayura.virtualacademy', 'cloud_project_number' => '123456789']]);

        // Connected but not switched on: nothing is required yet (older app builds keep working).
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210', 'device' => $this->android])->assertOk();

        AppSetting::put('security.integrity_enforced', true);
        $this->getJson('/api/v1/auth/security-config')->assertJsonPath('integrity.cloud_project_number', '123456789');
        $hash = BotCheck::requestHash('+919876543211', 'install-aaaaaaaa');
        $this->assertSame(hash('sha256', '+919876543211|install-aaaaaaaa'), $hash, 'the app hashes the same text (signInProof.ts)');
        $verdict = fn (string $h, string $app = 'PLAY_RECOGNIZED') => ['tokenPayloadExternal' => [
            'requestDetails' => ['requestPackageName' => 'com.mayura.virtualacademy', 'requestHash' => $h, 'timestampMillis' => (string) (time() * 1000)],
            'appIntegrity' => ['appRecognitionVerdict' => $app, 'packageName' => 'com.mayura.virtualacademy'],
        ]];
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'g-token']),
            'playintegrity.googleapis.com/*' => Http::sequence()
                ->push($verdict($hash, 'UNRECOGNIZED_VERSION'))
                ->push($verdict(BotCheck::requestHash('+910000000000', 'x')))
                ->push($verdict($hash)),
        ]);
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543211', 'device' => $this->android])->assertStatus(422); // no token
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543211', 'device' => $this->android], ['X-Integrity-Token' => 'sideloaded'])
            ->assertStatus(422)->assertJsonPath('errors.phone.0', 'Please install MVA from Google Play to sign in.');
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543211', 'device' => $this->android], ['X-Integrity-Token' => 'replayed'])->assertStatus(422);
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543211', 'device' => $this->android], ['X-Integrity-Token' => 'genuine'])->assertOk();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'com.mayura.virtualacademy:decodeIntegrityToken') && $r->hasHeader('Authorization', 'Bearer g-token'));
    }

    public function test_an_old_verdict_is_refused(): void
    {
        $p = ['requestDetails' => ['requestPackageName' => 'p', 'requestHash' => 'h', 'timestampMillis' => 1_000_000],
            'appIntegrity' => ['appRecognitionVerdict' => 'PLAY_RECOGNIZED', 'packageName' => 'p']];
        $this->assertTrue(BotCheck::verdictOk($p, 'p', 'h', 1_000_000 + 60_000));
        $this->assertFalse(BotCheck::verdictOk($p, 'p', 'h', 1_000_000 + 180_000));
    }

    public function test_guessing_from_many_networks_locks_the_staff_account_and_tells_its_owner_and_hq(): void
    {
        $user = User::factory()->create(['role' => PortalRole::HqAdmin, 'email' => 'asha@mva.test']);
        for ($i = 1; $i <= 10; $i++) {
            $this->post('/login', ['email' => 'asha@mva.test', 'password' => 'wrong-'.$i], ['REMOTE_ADDR' => "10.9.0.{$i}"]);
        }
        $this->assertNotNull($user->fresh()->locked_until);
        $this->post('/login', ['email' => 'asha@mva.test', 'password' => 'password'], ['REMOTE_ADDR' => '10.9.1.1'])
            ->assertSessionHasErrors(['email' => 'Too many wrong passwords for this account. Please try again in 15 minutes.']);
        $this->assertGuest();
        $this->assertTrue(SecurityEvent::where('type', 'staff.locked')->where('severity', 'alert')->exists());
        $this->assertMailCount(2); // the owner, and HQ (the same person here, as the only HQ admin)

        $this->travel(16)->minutes();
        $this->post('/login', ['email' => 'asha@mva.test', 'password' => 'password'], ['REMOTE_ADDR' => '10.9.1.1']);
        $this->assertAuthenticated();
    }

    public function test_a_sign_in_from_a_new_browser_is_emailed_to_the_person(): void
    {
        $user = User::factory()->create(['role' => PortalRole::SubjectExpert, 'email' => 'ravi@mva.test']);
        $first = $this->post('/login', ['email' => 'ravi@mva.test', 'password' => 'password']);
        $cookie = collect($first->headers->getCookies())->first(fn ($c) => $c->getName() === 'mva_sd');
        $this->assertNotNull($cookie);
        $this->post('/logout');
        $this->assertMailCount(0); // the first browser is simply remembered

        $this->withUnencryptedCookie('mva_sd', $cookie->getValue())->post('/login', ['email' => 'ravi@mva.test', 'password' => 'password']);
        $this->post('/logout');
        $this->assertMailCount(0);

        $this->unencryptedCookies = [];
        $this->withHeader('User-Agent', 'Other browser')->post('/login', ['email' => 'ravi@mva.test', 'password' => 'password']);
        $this->assertSame(2, StaffDevice::where('user_id', $user->id)->count());
        $this->assertMailCount(1);
        $this->assertTrue(SecurityEvent::where('type', 'staff.new_device')->where('severity', 'info')->exists());
    }

    public function test_hq_sees_the_security_page_and_can_change_the_limits(): void
    {
        $hq = User::factory()->create(['role' => PortalRole::HqAdmin]);
        $this->actingAs($hq)->get('/hq/security')->assertOk()
            ->assertInertia(fn ($p) => $p->component('hq/security/index')->where('settings.ip_hour', 60)->has('protections', 9));
        $this->actingAs($hq)->post('/hq/security', ['ip_hour' => 80, 'ip_day' => 400, 'national_day' => 30000, 'ios_unattested' => true, 'integrity_enforced' => false])
            ->assertSessionHas('success');
        $this->assertSame(80, AppSetting::get('security.sign_in')['ip_hour']);
        $this->actingAs(User::factory()->create(['role' => PortalRole::SubjectExpert]))->get('/hq/security')->assertForbidden();
    }

    public function test_website_and_portal_forms_ask_for_the_human_check_when_connected(): void
    {
        Integration::create(['kind' => BotCheck::KIND_TURNSTILE, 'provider' => 'turnstile', 'credentials' => ['api_key' => 'secret'], 'settings' => ['site_key' => 'k'], 'is_active' => true]);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);
        User::factory()->create(['email' => 'asha@mva.test']);

        $this->post('/forgot-password', ['email' => 'asha@mva.test'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'asha@mva.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/partners/apply', ['organisation' => 'Kolar PU College'])->assertSessionHasErrors('organisation');
        $this->assertSame(3, SecurityEvent::where('type', 'form.bot_failed')->count());
        $this->get('/login')->assertInertia(fn ($p) => $p->where('turnstileSiteKey', 'k'));
    }
}
