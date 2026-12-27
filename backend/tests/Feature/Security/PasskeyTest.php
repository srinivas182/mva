<?php

namespace Tests\Feature\Security;

use App\Enums\PortalRole;
use App\Models\AppSetting;
use App\Models\StaffPasskey;
use App\Models\User;
use App\Services\Security\Passkeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sprint 26B: passkeys. The test plays the browser and authenticator: it makes a P-256 key, answers the
 * registration with a "none" attestation and signs sign-in challenges, exactly as WebAuthn does.
 */
class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    private \OpenSSLAsymmetricKey $key;

    private string $credId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->credId = random_bytes(32);
    }

    private static function cbor(mixed $v): string
    {
        $head = function (int $major, int $n): string {
            if ($n < 24) {
                return chr(($major << 5) | $n);
            }
            if ($n < 256) {
                return chr(($major << 5) | 24).chr($n);
            }

            return chr(($major << 5) | 25).pack('n', $n);
        };
        if (is_int($v)) {
            return $v >= 0 ? $head(0, $v) : $head(1, -1 - $v);
        }
        if (is_array($v) && isset($v['__bytes'])) {
            return $head(2, strlen($v['__bytes'])).$v['__bytes'];
        }
        if (is_string($v)) {
            return $head(3, strlen($v)).$v;
        }
        $out = $head(5, count($v));
        foreach ($v as $k => $item) {
            $out .= self::cbor($k).self::cbor($item);
        }

        return $out;
    }

    private function rpHash(): string
    {
        return hash('sha256', 'localhost', true);
    }

    private function register(): array
    {
        $options = $this->postJson('/settings/passkeys/options', ['password' => 'password'])->assertOk()->json('publicKey');
        $d = openssl_pkey_get_details($this->key)['ec'];
        $cose = self::cbor([1 => 2, 3 => -7, -1 => 1, -2 => ['__bytes' => $d['x']], -3 => ['__bytes' => $d['y']]]);
        $authData = $this->rpHash().chr(0x45).pack('N', 0).str_repeat("\0", 16).pack('n', strlen($this->credId)).$this->credId.$cose;
        $att = self::cbor(['fmt' => 'none', 'attStmt' => [], 'authData' => ['__bytes' => $authData]]);
        $client = json_encode(['type' => 'webauthn.create', 'challenge' => $options['challenge'], 'origin' => 'http://localhost']);

        return ['name' => 'Office laptop', 'clientDataJSON' => Passkeys::b64($client), 'attestationObject' => Passkeys::b64($att)];
    }

    private function assertion(int $counter = 1, string $origin = 'http://localhost'): array
    {
        $options = $this->postJson('/passkey/options')->assertOk()->json('publicKey');
        $authData = $this->rpHash().chr(0x05).pack('N', $counter);
        $client = json_encode(['type' => 'webauthn.get', 'challenge' => $options['challenge'], 'origin' => $origin]);
        openssl_sign($authData.hash('sha256', $client, true), $sig, $this->key, OPENSSL_ALGO_SHA256);

        return ['id' => Passkeys::b64($this->credId), 'clientDataJSON' => Passkeys::b64($client), 'authenticatorData' => Passkeys::b64($authData), 'signature' => Passkeys::b64($sig)];
    }

    public function test_staff_add_a_passkey_and_sign_in_with_it_without_password_or_code(): void
    {
        $user = User::factory()->create(['role' => PortalRole::HqAdmin]);
        $this->actingAs($user)->postJson('/settings/passkeys/options', ['password' => 'wrong'])->assertStatus(422);
        $this->post('/settings/passkeys', $this->register())->assertSessionHas('success');
        $key = StaffPasskey::sole();
        $this->assertSame('Office laptop', $key->name);
        $this->assertStringContainsString('BEGIN PUBLIC KEY', $key->public_key);
        $this->get('/settings/passkeys')->assertInertia(fn ($p) => $p->component('settings/passkeys')->has('passkeys', 1));

        $this->post('/logout');
        $this->postJson('/passkey/login', $this->assertion(1))->assertOk()->assertJsonPath('redirect', url('/dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(session('two_factor.passed'));
        $this->assertSame(1, $key->fresh()->sign_count);
    }

    public function test_a_fake_site_a_copied_key_or_a_replayed_answer_cannot_sign_in(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/settings/passkeys', $this->register());
        $this->post('/logout');

        $this->postJson('/passkey/login', $this->assertion(1, 'https://mva-login.example'))->assertStatus(422); // a look-alike site
        $this->postJson('/passkey/login', $this->assertion(5))->assertOk(); // genuine
        $this->post('/logout');
        $this->postJson('/passkey/login', $this->assertion(3))->assertStatus(422); // counter went back: a cloned authenticator
        $this->assertGuest();

        $replay = $this->assertion(9);
        $this->postJson('/passkey/login', $replay)->assertOk();
        $this->post('/logout');
        $this->postJson('/passkey/login', $replay)->assertStatus(422); // the challenge works once
    }

    public function test_once_a_passkey_is_required_the_password_alone_is_refused(): void
    {
        $user = User::factory()->create(['role' => PortalRole::HqAdmin, 'email' => 'asha@mva.test']);
        $this->actingAs($user)->post('/settings/passkeys', $this->register());
        $this->post('/logout');

        // No authenticator app on this account: the passkey is its second step, so a password alone never works.
        $this->post('/login', ['email' => 'asha@mva.test', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'This account signs in with its passkey. Choose "Sign in with a passkey".']);
        $this->assertGuest();

        // With an authenticator app the password route stays, until HQ requires passkeys for HQ admins.
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->post('/login', ['email' => 'asha@mva.test', 'password' => 'password'])->assertRedirect(route('two-factor.challenge'));
        AppSetting::put('security.passkeys_required_hq', true);
        $this->post('/login', ['email' => 'asha@mva.test', 'password' => 'password'])->assertSessionHasErrors('email');
    }
}
