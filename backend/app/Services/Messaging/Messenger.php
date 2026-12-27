<?php

namespace App\Services\Messaging;

use App\Models\Integration;
use App\Services\Costs\Usage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Sends OTPs and parent-consent links on WhatsApp (Meta Cloud API, approved templates) or
 * SMS (MSG91, DLT-registered templates). Which accounts and templates to use is set by HQ on
 * the Integrations page. With nothing connected, local and test environments write the
 * message to the log instead (and keep the last code in the cache for developers).
 */
class Messenger
{
    public const GRAPH = 'https://graph.facebook.com/v21.0';

    public const MSG91 = 'https://control.msg91.com/api/v5/flow';

    public function channels(): array
    {
        $out = [];
        foreach (['whatsapp', 'sms'] as $c) {
            if ($this->integration($c) || $this->devMode()) {
                $out[] = $c;
            }
        }

        return $out;
    }

    public function available(string $channel): bool
    {
        return in_array($channel, $this->channels(), true);
    }

    public function sendOtp(string $phone, string $code, string $channel): void
    {
        $i = $this->integration($channel);
        if (! $i) {
            $this->devLog($phone, "{$code} is your MVA sign-in code. MVA never asks for this code: do not share it with anyone. Valid 5 minutes.", $channel, $code); // Sprint 26B: the same words as the registered templates

            return;
        }
        if ($channel === 'whatsapp') {
            $this->whatsapp($i, $phone, $i->settings['otp_template'] ?? 'mva_otp', [
                ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
                ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]],
            ]);
            Usage::add('message', 'student', 'meta', 'whatsapp_auth', 1, 'otp');
        } else {
            $this->sms($i, $phone, $i->settings['otp_template_id'] ?? '', ['otp' => $code]);
            Usage::add('message', 'student', 'msg91', 'sms', 1, 'otp');
        }
    }

    public function sendConsentLink(string $phone, string $studentName, string $url, string $token, string $channel): void
    {
        $i = $this->integration($channel);
        if (! $i) {
            $this->devLog($phone, "Parent consent for {$studentName}: {$url}", $channel);

            return;
        }
        if ($channel === 'whatsapp') {
            // Utility template: "{{1}} has joined Mayura Virtual Academy and needs your consent…" + URL button ending in the token.
            $this->whatsapp($i, $phone, $i->settings['consent_template'] ?? 'mva_parent_consent', [
                ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $studentName]]],
                ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $token]]],
            ]);
            Usage::add('message', 'student', 'meta', 'whatsapp_utility', 1, 'consent');
        } else {
            $this->sms($i, $phone, $i->settings['consent_template_id'] ?? '', ['name' => $studentName, 'link' => $url]);
            Usage::add('message', 'student', 'msg91', 'sms', 1, 'consent');
        }
    }

    /**
     * A WhatsApp utility template (parent summaries, tips). Returns sent, failed, or logged when
     * WhatsApp is not connected (local and testing only log; elsewhere nothing is sent).
     */
    public function whatsappTemplate(string $phone, string $settingKey, string $default, array $params, string $purpose, string $usagePurpose = 'student'): string
    {
        $i = $this->integration('whatsapp');
        if (! $i) {
            if ($this->devMode()) {
                Log::info("[dev whatsapp] to {$phone}: {$default} ".json_encode($params));

                return 'logged';
            }

            return 'failed';
        }
        try {
            $this->whatsapp($i, $phone, $i->settings[$settingKey] ?? $default, [
                ['type' => 'body', 'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => self::param((string) $p)], array_values($params))],
            ]);
            Usage::add('message', $usagePurpose, 'meta', 'whatsapp_utility', 1, $purpose);

            return 'sent';
        } catch (\Throwable $e) {
            Log::warning('WhatsApp template failed', ['purpose' => $purpose, 'error' => $e->getMessage()]);

            return 'failed';
        }
    }

    /** An SMS from a DLT-registered MSG91 template (HQ → Integrations → SMS). Returns sent, failed or logged. */
    public function smsTemplate(string $phone, string $settingKey, array $vars, string $purpose): string
    {
        $i = $this->integration('sms');
        if (! $i) {
            if ($this->devMode()) {
                Log::info("[dev sms] to {$phone}: {$settingKey} ".json_encode($vars));

                return 'logged';
            }

            return 'failed';
        }
        if (empty($i->settings[$settingKey])) {
            return 'failed'; // the template is not registered yet
        }
        try {
            $this->sms($i, $phone, (string) $i->settings[$settingKey], $vars);
            Usage::add('message', 'student', 'msg91', 'sms', 1, $purpose);

            return 'sent';
        } catch (\Throwable $e) {
            Log::warning('SMS template failed', ['purpose' => $purpose, 'error' => $e->getMessage()]);

            return 'failed';
        }
    }

    /** A free-form reply inside the 24 hours after the person wrote to us (free under WhatsApp's rules). */
    public function whatsappText(string $phone, string $text): string
    {
        $i = $this->integration('whatsapp');
        if (! $i) {
            if ($this->devMode()) {
                Log::info("[dev whatsapp] to {$phone}: {$text}");

                return 'logged';
            }

            return 'failed';
        }
        $r = Http::withToken((string) ($i->credentials['api_key'] ?? ''))->acceptJson()->timeout(15)
            ->post(self::GRAPH.'/'.($i->settings['phone_number_id'] ?? '').'/messages', [
                'messaging_product' => 'whatsapp', 'to' => ltrim($phone, '+'), 'type' => 'text', 'text' => ['body' => mb_substr($text, 0, 4000)],
            ]);

        return $r->successful() ? 'sent' : 'failed';
    }

    /** WhatsApp template values cannot hold new lines, tabs or more than four spaces in a row. */
    public static function param(string $s): string
    {
        return mb_substr(trim(preg_replace('/\s+/', ' ', $s) ?? ''), 0, 900);
    }

    private function whatsapp(Integration $i, string $phone, string $template, array $components): void
    {
        $r = Http::withToken((string) ($i->credentials['api_key'] ?? ''))->acceptJson()->timeout(15)
            ->post(self::GRAPH.'/'.($i->settings['phone_number_id'] ?? '').'/messages', [
                'messaging_product' => 'whatsapp', 'to' => ltrim($phone, '+'), 'type' => 'template',
                'template' => ['name' => $template, 'language' => ['code' => $i->settings['language'] ?? 'en'], 'components' => $components],
            ]);
        if (! $r->successful()) {
            throw new RuntimeException('WhatsApp could not send the message ('.($r->json('error.message') ?? $r->status()).').');
        }
    }

    private function sms(Integration $i, string $phone, string $templateId, array $vars): void
    {
        $r = Http::withHeaders(['authkey' => (string) ($i->credentials['api_key'] ?? '')])->acceptJson()->timeout(15)
            ->post(self::MSG91, ['template_id' => $templateId, 'short_url' => '0', 'recipients' => [array_merge(['mobiles' => ltrim($phone, '+')], $vars)]]);
        if (! $r->successful() || $r->json('type') === 'error') {
            throw new RuntimeException('SMS could not be sent ('.($r->json('message') ?? $r->status()).').');
        }
    }

    private function integration(string $channel): ?Integration
    {
        return Integration::query()->where('kind', $channel)->where('is_active', true)->first();
    }

    private function devMode(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    private function devLog(string $phone, string $text, string $channel, ?string $code = null): void
    {
        if (! $this->devMode()) {
            throw new RuntimeException(strtoupper($channel === 'sms' ? 'SMS' : 'WhatsApp').' is not connected yet.');
        }
        Log::info("[dev {$channel}] to {$phone}: {$text}");
        if ($code) {
            Cache::put("dev-otp:{$phone}", $code, 600);
        }
    }
}
