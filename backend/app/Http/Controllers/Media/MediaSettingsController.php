<?php

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Services\AiMediaClient;
use App\Services\Media\MediaSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ: narration voice (Azure or Google) and HeyGen presenter. */
class MediaSettingsController extends Controller
{
    public function show(AiMediaClient $ai): Response
    {
        $voices = Integration::query()->where('kind', Integration::KIND_VOICE)->get()->keyBy('provider');
        $avatar = Integration::query()->where('kind', Integration::KIND_AVATAR)->where('provider', 'heygen')->first();
        $describe = fn (?Integration $i) => $i ? [
            'id' => $i->id, 'provider' => $i->provider, 'is_active' => $i->is_active, 'key' => $i->maskedKey(),
            'region' => $i->credentials['region'] ?? null, 'settings' => $i->settings,
            'last_checked_at' => $i->last_checked_at?->toDateTimeString(), 'last_check_ok' => $i->last_check_ok,
            'last_check_message' => $i->last_check_message,
        ] : null;

        return Inertia::render('hq/media/settings', [
            'providers' => MediaSettings::VOICE_PROVIDERS,
            'voiceOptions' => $ai->voices() ?: ['azure' => ['en-IN-NeerjaNeural'], 'google' => ['en-IN-Neural2-A']],
            'voices' => collect(array_keys(MediaSettings::VOICE_PROVIDERS))->mapWithKeys(fn ($p) => [$p => $describe($voices->get($p))]),
            'avatar' => $describe($avatar),
            'defaultPresenter' => MediaSettings::DEFAULT_PRESENTER,
            'testLine' => MediaSettings::TEST_LINE,
        ]);
    }

    public function saveVoice(Request $request, MediaSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(MediaSettings::VOICE_PROVIDERS))],
            'api_key' => ['nullable', 'string', 'max:500'],
            'region' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9]+$/'],
            'voice' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9-]+$/'],
            'rate' => ['nullable', 'numeric', 'between:0.5,1.5'],
            'activate' => ['boolean'],
        ]);
        $integration = $settings->saveVoice($data, $request->user());

        return back()->with('success', MediaSettings::VOICE_PROVIDERS[$integration->provider].($integration->is_active ? ' saved and in use for narration.' : ' saved.'));
    }

    public function testVoice(Request $request, Integration $integration, MediaSettings $settings): JsonResponse
    {
        abort_unless($integration->kind === Integration::KIND_VOICE, 404);
        $text = $request->validate(['text' => ['nullable', 'string', 'max:400']])['text'] ?? null;

        return response()->json($settings->testVoice($integration, $text));
    }

    public function saveAvatar(Request $request, MediaSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'api_key' => ['nullable', 'string', 'max:500'],
            'presenter_name' => ['nullable', 'string', 'max:60'],
            'avatar_id' => ['nullable', 'string', 'max:120'],
            'voice_id' => ['nullable', 'string', 'max:120'],
            'use_for' => ['nullable', 'array'],
            'use_for.*' => [Rule::in(['opening', 'summary', 'encouragement'])],
            'activate' => ['boolean'],
        ]);
        $settings->saveAvatar($data, $request->user());

        return back()->with('success', 'Presenter saved.');
    }

    public function testAvatar(Integration $integration, MediaSettings $settings): JsonResponse
    {
        abort_unless($integration->kind === Integration::KIND_AVATAR, 404);

        return response()->json($settings->testAvatar($integration) + ['message' => $integration->fresh()->last_check_message]);
    }
}
