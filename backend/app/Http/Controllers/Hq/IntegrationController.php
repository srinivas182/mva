<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Integration;
use App\Services\AiMediaClient;
use App\Services\Billing\Razorpay;
use App\Services\Billing\RazorpayX;
use App\Services\Costs\VideoCosts;
use App\Services\Identity\Phone;
use App\Services\Integrations\Catalogue;
use App\Services\Messaging\Messenger;
use App\Services\Ops\Sentry;
use App\Services\Security\BotCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** HQ → Integrations: connect each outside service, test it, and see what it unlocks. */
class IntegrationController extends Controller
{
    public function index(VideoCosts $videoCosts): Response
    {
        $rows = Integration::query()->get();
        $health = fn (?Integration $i) => $i ? [
            'id' => $i->id, 'is_active' => $i->is_active, 'key' => $i->maskedKey(), 'checked_at' => $i->last_checked_at?->toDateTimeString(),
            'ok' => $i->last_check_ok, 'message' => $i->last_check_message,
        ] : null;

        return Inertia::render('hq/integrations/index', [
            'forms' => collect(Catalogue::FORMS)->map(function ($f, $key) use ($rows, $health) {
                $i = $rows->first(fn ($r) => $r->kind === $f['kind'] && $r->provider === $f['provider']);

                return [
                    'key' => $key, 'title' => $f['title'], 'about' => $f['about'],
                    'fields' => collect($f['fields'])->map(fn ($field) => $field + ['value' => empty($field['secret']) ? ($i?->settings[$field['name']] ?? '') : '', 'saved' => ! empty($field['secret']) && ! empty($i?->credentials[$field['name']])])->all(),
                    'health' => $health($i), 'test_needs_phone' => $f['kind'] === Integration::KIND_SMS || $f['kind'] === Integration::KIND_WHATSAPP,
                ];
            })->values(),
            'linked' => collect(Catalogue::LINKED)->map(fn ($l) => $l + [
                'services' => $rows->whereIn('kind', $l['kinds'])->map(fn ($i) => ['provider' => $i->provider, 'active' => $i->is_active, 'ok' => $i->last_check_ok])->values(),
            ]),
            'later' => Catalogue::LATER,
            'features' => Catalogue::features(),
            'sampleMode' => Catalogue::sampleMode(),
            'videoPlan' => $videoCosts->vdocipherPlan(),
            'lowBalance' => $videoCosts->lowBalanceInr(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $key = $request->validate(['service' => ['required', Rule::in(array_keys(Catalogue::FORMS))]])['service'];
        $form = Catalogue::FORMS[$key];
        $rules = [];
        foreach ($form['fields'] as $f) {
            $rules[$f['name']] = ['nullable', 'string', 'max:'.($f['max'] ?? 500)]; // Sprint 26A: a service-account JSON is longer
            if (isset($f['pattern'])) {
                $rules[$f['name']][] = 'regex:/'.$f['pattern'].'/';
            }
            if (isset($f['options'])) {
                $rules[$f['name']][] = Rule::in(array_keys($f['options']));
            }
        }
        $data = $request->validate($rules);
        $integration = Integration::firstOrNew(['kind' => $form['kind'], 'provider' => $form['provider']]);
        $credentials = $integration->credentials ?? [];
        $settings = $integration->settings ?? [];
        foreach ($form['fields'] as $f) {
            $value = trim((string) ($data[$f['name']] ?? ''));
            if (! empty($f['secret'])) {
                if ($value !== '') {
                    $credentials[$f['name']] = $value;
                }
            } else {
                $settings[$f['name']] = $value !== '' ? $value : null;
            }
        }
        if (empty($credentials['api_key'])) {
            throw ValidationException::withMessages(['api_key' => 'Enter the key.']);
        }
        $integration->fill(['credentials' => $credentials, 'settings' => $settings, 'is_active' => $integration->exists ? $integration->is_active : true, 'updated_by' => $request->user()->id])->save();
        $result = in_array($form['kind'], [Integration::KIND_SMS, Integration::KIND_WHATSAPP], true)
            ? ['ok' => null, 'message' => 'Saved. Send a test code to your own number to check it.']
            : $this->check($integration, null);

        return back()->with($result['ok'] === false ? 'error' : 'success', $form['title'].': '.$result['message']);
    }

    public function test(Request $request, Integration $integration): JsonResponse
    {
        $phone = $request->filled('phone') ? Phone::normalise($request->input('phone')) : null;
        if (in_array($integration->kind, [Integration::KIND_SMS, Integration::KIND_WHATSAPP], true) && ! $phone) {
            throw ValidationException::withMessages(['phone' => 'Enter your own 10-digit mobile number to receive a test code.']);
        }

        return response()->json($this->check($integration, $phone));
    }

    public function toggle(Integration $integration): RedirectResponse
    {
        $integration->update(['is_active' => ! $integration->is_active]);

        return back()->with('success', $integration->is_active ? 'Switched on.' : 'Switched off. Features that need it fall back or lock.');
    }

    public function sampleMode(Request $request): RedirectResponse
    {
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        AppSetting::put('content.sample_mode', (bool) $on);

        return back()->with('success', $on ? 'Sample mode on: missing services fall back to sample content.' : 'Sample mode off: AI content and narrated videos now need their services connected.');
    }

    public function videoPlan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bundle_gb' => ['nullable', 'numeric', 'min:1', 'max:10000000'], 'price_usd' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'started_on' => ['nullable', 'date'], 'low_balance_inr' => ['required', 'integer', 'min:0', 'max:10000000'],
        ]);
        AppSetting::put('vdocipher.plan', ['bundle_gb' => $data['bundle_gb'] ?? null, 'price_usd' => $data['price_usd'] ?? null, 'started_on' => $data['started_on'] ?? null]);
        AppSetting::put('video.low_balance_inr', (int) $data['low_balance_inr']);

        return back()->with('success', 'Video plan details saved.');
    }

    private function check(Integration $i, ?string $phone): array
    {
        try {
            $result = match ($i->kind) {
                Integration::KIND_AI => app(AiMediaClient::class)->testAi(),
                Integration::KIND_VIDEO_ACCOUNT => app(VideoCosts::class)->test($i),
                Integration::KIND_WHATSAPP => $this->testWhatsapp($i, $phone),
                Integration::KIND_SMS => $this->sendTestCode($i, $phone, 'sms'),
                Integration::KIND_PAYMENTS => app(Razorpay::class)->test($i),
                Integration::KIND_PAYOUTS => app(RazorpayX::class)->test($i),
                Integration::KIND_MONITORING => app(Sentry::class)->test($i),
                BotCheck::KIND_TURNSTILE => app(BotCheck::class)->testTurnstile($i), // Sprint 26A
                BotCheck::KIND_INTEGRITY => app(BotCheck::class)->testIntegrity($i),
                default => ['ok' => null, 'message' => 'Test it on its own page.'],
            };
        } catch (Throwable $e) {
            $result = ['ok' => false, 'message' => mb_strimwidth($e->getMessage(), 0, 250, '…')];
        }
        if ($result['ok'] !== null) {
            $i->update(['last_checked_at' => now(), 'last_check_ok' => (bool) $result['ok'], 'last_check_message' => $result['message']]);
        }

        return $result;
    }

    private function testWhatsapp(Integration $i, ?string $phone): array
    {
        $r = Http::withToken((string) ($i->credentials['api_key'] ?? ''))->acceptJson()->timeout(15)
            ->get(Messenger::GRAPH.'/'.($i->settings['phone_number_id'] ?? ''), ['fields' => 'display_phone_number,verified_name']);
        if (! $r->successful()) {
            return ['ok' => false, 'message' => 'Meta refused: '.($r->json('error.message') ?? $r->status())];
        }

        return $this->sendTestCode($i, $phone, 'whatsapp', ' from '.$r->json('verified_name').' ('.$r->json('display_phone_number').')');
    }

    private function sendTestCode(Integration $i, ?string $phone, string $channel, string $from = ''): array
    {
        if (! $i->is_active) {
            return ['ok' => false, 'message' => 'Switch it on first.'];
        }
        app(Messenger::class)->sendOtp($phone, (string) random_int(100000, 999999), $channel);

        return ['ok' => true, 'message' => 'Test code sent to '.Phone::mask($phone).$from.'. Check it arrived.'];
    }
}
