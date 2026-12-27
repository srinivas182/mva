<?php

namespace App\Services\Security;

use App\Models\AppSetting;
use App\Models\Integration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Sprint 26A: proves a request comes from a person (Cloudflare Turnstile, on the web) or from the
 * genuine MVA app installed from Google Play (Play Integrity, standard request).
 *
 * Each check returns 'passed', 'failed', 'skipped' (not set up in HQ → Integrations) or 'unavailable'
 * (the provider could not be reached). Device integrity is not required: rooted and older phones
 * keep working (decided in Sprint 8C); only "is this our app from Play" is checked.
 */
class BotCheck
{
    public const KIND_TURNSTILE = 'bot_check';

    public const KIND_INTEGRITY = 'app_integrity';

    private const SITEVERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Public settings the app and website need (never the secrets). */
    public function publicConfig(): array
    {
        $t = Integration::active(self::KIND_TURNSTILE);
        $g = $this->integrityOn() ? Integration::active(self::KIND_INTEGRITY) : null;

        return [
            'turnstile_site_key' => $t?->settings['site_key'] ?? null,
            'integrity' => $g ? ['cloud_project_number' => (string) ($g->settings['cloud_project_number'] ?? '')] : null,
        ];
    }

    public function turnstileOn(): bool
    {
        return Integration::active(self::KIND_TURNSTILE) !== null;
    }

    /** The app check is enforced only when connected and switched on in HQ → Security. */
    public function integrityOn(): bool
    {
        return (bool) AppSetting::get('security.integrity_enforced', false) && Integration::active(self::KIND_INTEGRITY) !== null;
    }

    public function web(?string $token, ?string $ip): string
    {
        $i = Integration::active(self::KIND_TURNSTILE);
        if (! $i) {
            return 'skipped';
        }
        if (! $token || strlen($token) > 2048) {
            return 'failed';
        }
        try {
            $r = Http::asForm()->timeout(5)->post(self::SITEVERIFY, [
                'secret' => (string) ($i->credentials['api_key'] ?? ''), 'response' => $token, 'remoteip' => $ip,
            ]);
        } catch (\Throwable) {
            return 'unavailable';
        }
        if (! $r->successful()) {
            return 'unavailable';
        }

        return $r->json('success') === true ? 'passed' : 'failed';
    }

    /**
     * Website and portal forms (staff sign-in, password reset, partner applications). Refuses the form
     * when the check fails; lets it through when Turnstile is not set up or cannot be reached.
     */
    public function form(Request $request, string $field = 'email'): void
    {
        $result = $this->web($request->input('cf-turnstile-response'), $request->ip());
        if ($result === 'failed') {
            app(SecurityEvents::class)->record('form.bot_failed', 'warn', $request->ip(), $request->path());
            throw ValidationException::withMessages([$field => 'Please complete the check that you are a person, then try again.']);
        }
    }

    /** The hash the app puts in its integrity request, so a token cannot be reused for another number. */
    public static function requestHash(string $phone, string $deviceUid): string
    {
        return hash('sha256', $phone.'|'.$deviceUid);
    }

    public function app(?string $token, string $phone, string $deviceUid): string
    {
        $i = Integration::active(self::KIND_INTEGRITY);
        if (! $i || ! $this->integrityOn()) {
            return 'skipped';
        }
        if (! $token || strlen($token) > 8192) {
            return 'failed';
        }
        $package = (string) ($i->settings['package_name'] ?? 'com.mayura.virtualacademy');
        try {
            $r = Http::withToken($this->googleToken($i))->acceptJson()->timeout(6)
                ->post("https://playintegrity.googleapis.com/v1/{$package}:decodeIntegrityToken", ['integrity_token' => $token]);
        } catch (\Throwable) {
            return 'unavailable';
        }
        if ($r->status() === 400) {
            return 'failed'; // a malformed or forged token
        }
        if (! $r->successful()) {
            return 'unavailable';
        }

        return self::verdictOk((array) $r->json('tokenPayloadExternal'), $package, self::requestHash($phone, $deviceUid)) ? 'passed' : 'failed';
    }

    /** Checks the decoded verdict: our package, recognised by Play, this request, made in the last 2 minutes. */
    public static function verdictOk(array $p, string $package, string $hash, ?int $nowMs = null): bool
    {
        $nowMs ??= (int) round(microtime(true) * 1000);
        $d = $p['requestDetails'] ?? [];
        $a = $p['appIntegrity'] ?? [];

        return ($d['requestPackageName'] ?? null) === $package
            && hash_equals($hash, (string) ($d['requestHash'] ?? ''))
            && abs($nowMs - (int) ($d['timestampMillis'] ?? 0)) <= 120_000
            && ($a['appRecognitionVerdict'] ?? null) === 'PLAY_RECOGNIZED'
            && ($a['packageName'] ?? null) === $package;
    }

    /** A Google access token from the service account in HQ → Integrations (cached 50 minutes). */
    private function googleToken(Integration $i): string
    {
        return Cache::remember('security.google_token.'.$i->id.'.'.$i->updated_at?->timestamp, now()->addMinutes(50), function () use ($i) {
            $sa = json_decode((string) ($i->credentials['api_key'] ?? ''), true);
            if (! is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
                throw new RuntimeException('The service account JSON is not valid.');
            }
            $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $now = time();
            $head = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $b64(json_encode([
                'iss' => $sa['client_email'], 'scope' => 'https://www.googleapis.com/auth/playintegrity',
                'aud' => $sa['token_uri'] ?? 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600,
            ]));
            $sig = '';
            if (! openssl_sign("{$head}.{$claims}", $sig, $sa['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Could not sign with the service account key.');
            }
            $r = Http::asForm()->timeout(6)->post($sa['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => "{$head}.{$claims}.".$b64($sig),
            ]);
            if (! $r->successful() || ! $r->json('access_token')) {
                throw new RuntimeException('Google refused the service account: '.($r->json('error_description') ?? $r->status()));
            }

            return (string) $r->json('access_token');
        });
    }

    /** HQ → Integrations "Test": a dummy token tells a valid secret from a wrong one. */
    public function testTurnstile(Integration $i): array
    {
        $r = Http::asForm()->timeout(8)->post(self::SITEVERIFY, ['secret' => (string) ($i->credentials['api_key'] ?? ''), 'response' => 'test']);
        $codes = (array) $r->json('error-codes');
        if (in_array('invalid-input-secret', $codes, true) || in_array('missing-input-secret', $codes, true)) {
            return ['ok' => false, 'message' => 'Cloudflare does not recognise this secret key.'];
        }

        return ['ok' => true, 'message' => 'Secret key accepted by Cloudflare. Sign-in pages and website forms now ask for the human check.'];
    }

    public function testIntegrity(Integration $i): array
    {
        $this->googleToken($i);

        return ['ok' => true, 'message' => 'Google accepted the service account. Switch the app check on in HQ → Security when the Play build with it is live.'];
    }
}
