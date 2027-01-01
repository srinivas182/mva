<?php

namespace App\Http\Controllers\Media;

use App\Enums\ContentType;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\Integration;
use App\Services\AiMediaClient;
use App\Services\Costs\Rates;
use App\Services\Media\MediaSettings;
use App\Services\Media\VideoBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ: narration voice. Sprint 27: Sarvam first, Azure and Google as alternatives; no presenter. */
class MediaSettingsController extends Controller
{
    public function show(AiMediaClient $ai): Response
    {
        $voices = Integration::query()->where('kind', Integration::KIND_VOICE)->get()->keyBy('provider');
        $describe = fn (?Integration $i) => $i ? [
            'id' => $i->id, 'provider' => $i->provider, 'is_active' => $i->is_active, 'key' => $i->maskedKey(),
            'region' => $i->credentials['region'] ?? null, 'settings' => $i->settings,
            'last_checked_at' => $i->last_checked_at?->toDateTimeString(), 'last_check_ok' => $i->last_check_ok,
            'last_check_message' => $i->last_check_message,
        ] : null;

        return Inertia::render('hq/media/settings', [
            'providers' => MediaSettings::VOICE_PROVIDERS,
            'voiceOptions' => $ai->voices() ?: ['sarvam' => ['shubh', 'shreya', 'manan', 'ishita'], 'azure' => ['en-IN-NeerjaNeural', 'kn-IN-SapnaNeural'], 'google' => ['en-IN-Neural2-A', 'kn-IN-Standard-A']],
            'voices' => collect(array_keys(MediaSettings::VOICE_PROVIDERS))->mapWithKeys(fn ($p) => [$p => $describe($voices->get($p))]),
            'sarvamModels' => MediaSettings::SARVAM_MODELS,
            'kannadaDefaults' => VideoBuilder::KANNADA_VOICES,
            'testLine' => MediaSettings::TEST_LINE,
            'kannada' => self::kannada(),
        ]);
    }

    /**
     * Sprint 24E: Kannada narration costs money per character. HQ sees the price per minute and for
     * every lesson that has Kannada narration, and Kannada videos stay off until switched on.
     */
    public static function kannada(): array
    {
        $rates = app(Rates::class)->all();
        $active = Integration::active(Integration::KIND_VOICE);
        // Until HQ enters its invoice rate: Sarvam's published price, or about $16 per million characters for Azure/Google.
        // With no voice connected yet, show the recommended service (Sarvam Bulbul v3), not Azure's price (Sprint 27B walkthrough).
        $perMillion = $rates['voice_per_million_chars'] ?? Rates::voiceListPrice($active?->provider ?? 'sarvam', $active?->settings['model'] ?? null, (float) $rates['usd_inr']);
        $chars = ContentItem::query()->where('type', ContentType::LessonScript)->get(['body'])
            ->sum(fn ($i) => collect($i->body['scenes'] ?? [])->sum(fn ($sc) => mb_strlen((string) ($sc['narration_kn'] ?? ''))));

        return [
            'on' => VideoBuilder::kannadaOn(),
            'voice' => $active?->settings['voice_kn'] ?? ($active ? VideoBuilder::KANNADA_VOICES[$active->provider] ?? null : null),
            'per_minute' => round(VideoBuilder::CHARS_PER_MINUTE / 1e6 * $perMillion, 2),
            'list_price' => $rates['voice_per_million_chars'] === null,
            'minutes' => (int) round($chars / VideoBuilder::CHARS_PER_MINUTE),
            'total' => (int) round($chars / 1e6 * $perMillion),
        ];
    }

    public function saveKannada(Request $request): RedirectResponse
    {
        $data = $request->validate(['on' => ['boolean'], 'voice' => ['nullable', 'string', 'max:80', 'regex:/^(kn-IN-[A-Za-z0-9-]+|[a-z][a-z0-9_]{1,40})$/']]); // Sprint 27: Sarvam voice names too
        AppSetting::put('video.kannada_on', (bool) ($data['on'] ?? false));
        if (! empty($data['voice']) && ($active = Integration::active(Integration::KIND_VOICE))) {
            $active->update(['settings' => array_merge($active->settings ?? [], ['voice_kn' => $data['voice']])]);
        }
        AuditLog::record('video.kannada', null, ['on' => (bool) ($data['on'] ?? false), 'voice' => $data['voice'] ?? null], 'user', $request->user()->id);

        return back()->with('success', ($data['on'] ?? false) ? 'Kannada videos are on. Each build is costed in HQ → Costs.' : 'Kannada videos are off.');
    }

    public function saveVoice(Request $request, MediaSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(MediaSettings::VOICE_PROVIDERS))],
            'api_key' => ['nullable', 'string', 'max:500'],
            'region' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9]+$/'],
            'voice' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/'],
            'voice_kn' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/'],
            'model' => ['nullable', Rule::in(array_keys(MediaSettings::SARVAM_MODELS))],
            'rate' => ['nullable', 'numeric', 'between:0.5,1.5'],
            'activate' => ['boolean'],
        ]);
        $integration = $settings->saveVoice($data, $request->user());

        return back()->with('success', MediaSettings::VOICE_PROVIDERS[$integration->provider].($integration->is_active ? ' saved and in use for narration.' : ' saved.'));
    }

    public function testVoice(Request $request, Integration $integration, MediaSettings $settings): JsonResponse
    {
        abort_unless($integration->kind === Integration::KIND_VOICE, 404);
        $d = $request->validate(['text' => ['nullable', 'string', 'max:400'], 'lang' => ['nullable', Rule::in(['en', 'kn'])]]);

        return response()->json($settings->testVoice($integration, $d['text'] ?? null, $d['lang'] ?? 'en'));
    }
}
