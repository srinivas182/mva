<?php

namespace App\Services\Media;

use App\Models\Integration;
use App\Models\User;
use App\Services\AiMediaClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * HQ choice of narration voice (Azure AI Speech or Google Cloud Text-to-Speech) and of the
 * HeyGen presenter. Only one voice provider is active at a time.
 */
class MediaSettings
{
    public const VOICE_PROVIDERS = ['azure' => 'Azure AI Speech', 'google' => 'Google Cloud Text-to-Speech'];

    public const DEFAULT_PRESENTER = "Kavya Ma'am";

    public const TEST_LINE = 'Hello! I am Kavya. Today we will see how a convex lens bends light to form an image.';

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
            $integration->fill([
                'credentials' => $credentials,
                'settings' => ['voice' => $data['voice'], 'rate' => (float) ($data['rate'] ?? 0.95)],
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
    public function testVoice(Integration $integration, ?string $text = null): array
    {
        try {
            $result = $this->ai->testVoice([
                'provider' => $integration->provider,
                'api_key' => $integration->credentials['api_key'] ?? '',
                'region' => $integration->credentials['region'] ?? null,
                'voice' => $integration->settings['voice'] ?? '',
                'rate' => $integration->settings['rate'] ?? 0.95,
                'text' => $text ?: self::TEST_LINE,
            ]);
            $this->recordCheck($integration, true, 'Voice works.');

            return ['ok' => true, 'audio' => $result['audio_base64']];
        } catch (Throwable $e) {
            $this->recordCheck($integration, false, $e->getMessage());

            return ['ok' => false, 'message' => $integration->last_check_message];
        }
    }

    public function saveAvatar(array $data, User $user): Integration
    {
        $integration = Integration::firstOrNew(['kind' => Integration::KIND_AVATAR, 'provider' => 'heygen']);
        $credentials = $integration->credentials ?? [];
        if (! empty($data['api_key'])) {
            $credentials['api_key'] = $data['api_key'];
        }
        if (empty($credentials['api_key'])) {
            throw ValidationException::withMessages(['api_key' => 'Enter the HeyGen API key.']);
        }
        $integration->fill([
            'credentials' => $credentials,
            'settings' => [
                'presenter_name' => ($data['presenter_name'] ?? null) ?: self::DEFAULT_PRESENTER,
                'avatar_id' => $data['avatar_id'] ?? null,
                'voice_id' => $data['voice_id'] ?? null,
                'use_for' => array_values($data['use_for'] ?? ['opening', 'summary', 'encouragement']),
            ],
            'is_active' => (bool) ($data['activate'] ?? true),
            'updated_by' => $user->id,
        ])->save();

        return $integration;
    }

    /** Connects to HeyGen, lists avatars and checks the chosen one exists. */
    public function testAvatar(Integration $integration): array
    {
        try {
            $result = $this->ai->testAvatar([
                'api_key' => $integration->credentials['api_key'] ?? '',
                'avatar_id' => $integration->settings['avatar_id'] ?? null,
            ]);
            $ok = $result['selected_found'] !== false;
            $this->recordCheck($integration, $ok, $ok
                ? "Connected — {$result['total']} avatars available."
                : 'Connected, but the chosen avatar was not found. Pick one from the list.');

            return ['ok' => $ok, 'avatars' => $result['avatars']];
        } catch (Throwable $e) {
            $this->recordCheck($integration, false, $e->getMessage());

            return ['ok' => false, 'avatars' => []];
        }
    }

    private function recordCheck(Integration $integration, bool $ok, string $message): void
    {
        $integration->forceFill([
            'last_checked_at' => now(), 'last_check_ok' => $ok, 'last_check_message' => mb_substr($message, 0, 500),
        ])->save();
    }
}
