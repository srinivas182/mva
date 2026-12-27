<?php

namespace App\Services\Security;

use App\Enums\PortalRole;
use App\Models\AppSetting;
use App\Models\StaffPasskey;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use lbuchs\WebAuthn\WebAuthnException;

/**
 * Sprint 26B: passkeys (WebAuthn) for staff sign-in.
 *
 * A passkey is tied to MVA's own domain by the browser, so a look-alike site cannot ask for it or relay
 * it: this is what makes it phishing-proof, unlike a password plus a 6-digit code. Signing in with a
 * passkey needs the device and the person's fingerprint, face or PIN, so it counts as two-step sign-in.
 */
class Passkeys
{
    private const SESSION = 'passkey.challenge';

    public static function has(User $user): bool
    {
        return StaffPasskey::query()->where('user_id', $user->id)->exists();
    }

    /** HQ admins who have a passkey must use it (HQ → Security switch). */
    public static function requiredFor(User $user): bool
    {
        if (! self::has($user)) {
            return false;
        }
        if (! $user->two_factor_confirmed_at) {
            return true; // no authenticator app: the password alone is never enough
        }

        return $user->role === PortalRole::HqAdmin && (bool) AppSetting::get('security.passkeys_required_hq', false);
    }

    private function webauthn(): WebAuthn
    {
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';

        return new WebAuthn('Mayura Virtual Academy', $host, null, true);
    }

    public function registerOptions(Request $request, User $user): object
    {
        $exclude = StaffPasskey::query()->where('user_id', $user->id)->pluck('credential_id')->map(fn ($id) => self::bin($id))->all();
        $args = $this->webauthn()->getCreateArgs(
            (string) $user->id, (string) $user->email, (string) $user->name, 120, true, true, null, $exclude,
        );
        $request->session()->put(self::SESSION, ['purpose' => 'register', 'user' => $user->id, 'challenge' => bin2hex($this->webauthnChallenge($args)), 'at' => time()]);

        return $args;
    }

    public function register(Request $request, User $user, array $d, string $name): StaffPasskey
    {
        $c = $this->challenge($request, 'register', $user->id);
        try {
            $data = $this->webauthn()->processCreate(
                self::bin($d['clientDataJSON']), self::bin($d['attestationObject']), new ByteBuffer(hex2bin($c)), true, true, false, false,
            );
        } catch (WebAuthnException $e) {
            throw ValidationException::withMessages(['passkey' => 'That passkey could not be added: '.$e->getMessage()]);
        }

        return StaffPasskey::create([
            'user_id' => $user->id, 'name' => mb_substr(trim($name) ?: 'Passkey', 0, 80),
            'credential_id' => self::b64($data->credentialId), 'public_key' => $data->credentialPublicKey, 'sign_count' => (int) $data->signatureCounter,
        ]);
    }

    public function loginOptions(Request $request): object
    {
        $args = $this->webauthn()->getGetArgs([], 120, true, true, true, true, true, true);
        $request->session()->put(self::SESSION, ['purpose' => 'login', 'user' => null, 'challenge' => bin2hex($this->webauthnChallenge($args)), 'at' => time()]);

        return $args;
    }

    /** The staff member the passkey belongs to, after checking the signature. */
    public function login(Request $request, array $d): User
    {
        $c = $this->challenge($request, 'login', null);
        $key = StaffPasskey::query()->where('credential_id', self::b64(self::bin($d['id'])))->first();
        if (! $key) {
            throw ValidationException::withMessages(['passkey' => 'This passkey is not linked to an MVA account. Sign in with your password and add it in Settings → Passkeys.']);
        }
        $w = $this->webauthn();
        try {
            $w->processGet(self::bin($d['clientDataJSON']), self::bin($d['authenticatorData']), self::bin($d['signature']), $key->public_key,
                new ByteBuffer(hex2bin($c)), $key->sign_count ?: null, true, true);
        } catch (WebAuthnException $e) {
            throw ValidationException::withMessages(['passkey' => 'That passkey did not work. Try again, or sign in with your password.']);
        }
        $key->update(['sign_count' => (int) ($w->getSignatureCounter() ?? $key->sign_count), 'last_used_at' => now()]);

        return $key->user;
    }

    private function challenge(Request $request, string $purpose, ?int $user): string
    {
        $c = $request->session()->pull(self::SESSION);
        if (! is_array($c) || $c['purpose'] !== $purpose || $c['user'] !== $user || time() - (int) $c['at'] > 180) {
            throw ValidationException::withMessages(['passkey' => 'That took too long. Please try again.']);
        }

        return (string) $c['challenge'];
    }

    private function webauthnChallenge(object $args): string
    {
        $ch = $args->publicKey->challenge;

        return $ch instanceof ByteBuffer ? $ch->getBinaryString() : (string) $ch;
    }

    public static function bin(string $b64url): string
    {
        return (string) base64_decode(strtr($b64url, '-_', '+/').str_repeat('=', (4 - strlen($b64url) % 4) % 4), true);
    }

    public static function b64(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }
}
