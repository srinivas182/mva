<?php

namespace App\Services\Media;

use App\Models\Integration;
use App\Models\User;
use App\Services\AiMediaClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * HQ choice of narration voice. Sprint 27: Sarvam (Bulbul, native Indian English and Kannada
 * voices) is the first choice; Azure AI Speech and Google Cloud Text-to-Speech stay as
 * alternatives. Only one voice provider is active at a time. There is no avatar presenter:
 * opening and closing cards show the AI teacher's name badge (HeyGen removed in Sprint 27).
 */
class MediaSettings
{
    public const VOICE_PROVIDERS = ['sarvam' => 'Sarvam (Bulbul)', 'azure' => 'Azure AI Speech', 'google' => 'Google Cloud Text-to-Speech'];

    /** Sprint 27: Sarvam models; v3 sounds most natural, v4 Flash costs a third less. */
    public const SARVAM_MODELS = ['bulbul:v3' => 'Bulbul v3 (₹30 per 10,000 characters)', 'bulbul:v4-flash' => 'Bulbul v4 Flash (₹20 per 10,000 characters)'];

    /** Sarvam's published price in rupees per million characters, used until HQ enters its invoice rate. */
    public const SARVAM_INR_PER_MILLION = ['bulbul:v3' => 3000, 'bulbul:v4-flash' => 2000];

    /** The name on opening and closing cards when a video has no subject teacher. */
    public const DEFAULT_PRESENTER = 'Gargi, AI coach';

    public const TEST_LINE = 'Hello! I am Kanad, your AI Physics teacher. Today we will see how a convex lens bends light to form an image.';

    public const TEST_LINE_KN = 'ನಮಸ್ಕಾರ! ನಾನು ಕಣಾದ, ನಿಮ್ಮ AI ಭೌತಶಾಸ್ತ್ರ ಶಿಕ್ಷಕ. ಇಂದು ಪೀನ ಮಸೂರವು ಬೆಳಕನ್ನು ಹೇಗೆ ಬಾಗಿಸುತ್ತದೆ ಎಂದು ನೋಡೋಣ.';

    public function __construct(private readonly AiMediaClient $ai) {}

    /** Saves a voice provider; a blank key keeps the stored one. Activating it switches the others off. */
    public function saveVoice(array $data, User $user): Integration
    {
        return DB::transaction(function () use ($data, $user) {
            $integration = Integration::firstOrNew(['kind' => Integration::KIND_VOICE, 'provider' => $data['provider']]);
            $credentials = $integration->credentials ?? [];
            if (! empty($data['api_key'])) {
                $credentials['api_key'] = $data['api_key'];
            }
            if (empty($credentials['api_key'])) {
                throw ValidationException::withMessages(['api_key' => 'Enter the API key.']);
            }
            if ($data['provider'] === 'azure') {
                $credentials['region'] = $data['region'] ?? null;
                if (empty($credentials['region'])) {
                    throw ValidationException::withMessages(['region' => 'Enter the Azure region, for example centralindia.']);
                }
            }
            $settings = ['voice' => $data['voice'], 'rate' => (float) ($data['rate'] ?? 0.95)];
            if ($data['provider'] === 'sarvam') { // Sprint 27
                $settings['model'] = array_key_exists($data['model'] ?? '', self::SARVAM_MODELS) ? $data['model'] : 'bulbul:v3';
            }
            if (! empty($data['voice_kn'])) {
                $settings['voice_kn'] = $data['voice_kn'];
            } elseif (! empty($integration->settings['voice_kn'])) {
                $settings['voice_kn'] = $integration->settings['voice_kn'];
            }
            $integration->fill([
                'credentials' => $credentials,
                'settings' => $settings,
                'is_active' => (bool) ($data['activate'] ?? true),
                'updated_by' => $user->id,
            ])->save();
            if ($integration->is_active) {
                Integration::query()->where('kind', Integration::KIND_VOICE)->whereKeyNot($integration->id)->update(['is_active' => false]);
            }

            return $integration;
        });
    }

    /** Speaks a test line with the provider; stores the result. Returns base64 MP3 on success. */
    public function testVoice(Integration $integration, ?string $text = null, string $lang = 'en'): array
    {
        $kn = $lang === 'kn'; // Sprint 27: hear the Kannada voice too
        try {
            $result = $this->ai->testVoice([
                'provider' => $integration->provider,
                'api_key' => $integration->credentials['api_key'] ?? '',
                'region' => $integration->credentials['region'] ?? null,
                'model' => $integration->settings['model'] ?? null,
                'voice' => $kn ? ($integration->settings['voice_kn'] ?? VideoBuilder::KANNADA_VOICES[$integration->provider] ?? '') : ($integration->settings['voice'] ?? ''),
                'rate' => $integration->settings['rate'] ?? 0.95,
                'language' => $kn ? 'kn-IN' : 'en-IN',
                'text' => $text ?: ($kn ? self::TEST_LINE_KN : self::TEST_LINE),
            ]);
            $this->recordCheck($integration, true, 'Voice works.');

            return ['ok' => true, 'audio' => $result['audio_base64']];
        } catch (Throwable $e) {
            $this->recordCheck($integration, false, $e->getMessage());

            return ['ok' => false, 'message' => $integration->last_check_message];
        }
    }

    private function recordCheck(Integration $integration, bool $ok, string $message): void
    {
        $integration->forceFill([
            'last_checked_at' => now(), 'last_check_ok' => $ok, 'last_check_message' => mb_substr($message, 0, 500),
        ])->save();
    }
}
