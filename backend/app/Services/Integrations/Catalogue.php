<?php

namespace App\Services\Integrations;

use App\Models\AppSetting;
use App\Models\Integration;

/**
 * Every outside service MVA uses, how HQ connects it, and which features it unlocks (ADR 0005).
 * Services with their own detailed pages (voice, presenter, video hosts) are linked from here.
 */
class Catalogue
{
    /** Services configured on the Integrations page itself. Secret fields are never sent back. */
    public const FORMS = [
        'ai:anthropic' => [
            'kind' => Integration::KIND_AI, 'provider' => 'anthropic', 'title' => 'AI (Claude)',
            'about' => 'Writes topic packs, questions, scene drafts and checks. Without it, clearly marked sample content is used.',
            'fields' => [
                ['name' => 'api_key', 'label' => 'API key', 'secret' => true],
                ['name' => 'model', 'label' => 'Model', 'options' => ['claude-sonnet-5-5' => 'Claude Sonnet 5.5 (best quality)', 'claude-haiku-5-5' => 'Claude Haiku 5.5 (lowest cost)']],
            ],
        ],
        'whatsapp:meta' => [
            'kind' => Integration::KIND_WHATSAPP, 'provider' => 'meta', 'title' => 'WhatsApp (Meta Cloud API)',
            'about' => 'Sign-in codes, parent consent links, the Sunday parent summary and its replies (PLAN, HELP, STOP), and tips if HQ switches them on. Templates must be approved in WhatsApp Manager; the template texts are on HQ → Parents on WhatsApp. For replies, add the webhook URL shown there in your Meta app, with the verify token and app secret below.',
            'fields' => [
                ['name' => 'api_key', 'label' => 'Access token (system user)', 'secret' => true],
                ['name' => 'phone_number_id', 'label' => 'Phone number ID', 'pattern' => '^[0-9]{6,20}$'],
                ['name' => 'otp_template', 'label' => 'Sign-in code template (authentication)', 'placeholder' => 'mva_otp'],
                ['name' => 'consent_template', 'label' => 'Parent consent template (utility, URL button)', 'placeholder' => 'mva_parent_consent'],
                ['name' => 'parent_weekly_template', 'label' => 'Sunday parent summary template (utility, 6 values)', 'placeholder' => 'mva_parent_weekly'],
                ['name' => 'tip_template', 'label' => 'Tip template (utility, 2 values; only if tips on WhatsApp are switched on)', 'placeholder' => 'mva_daily_tip'],
                ['name' => 'app_secret', 'label' => 'App secret (checks replies really come from Meta)', 'secret' => true],
                ['name' => 'verify_token', 'label' => 'Webhook verify token (any long random text you choose)', 'secret' => true],
                ['name' => 'language', 'label' => 'Template language code', 'placeholder' => 'en'],
            ],
        ],
        'sms:msg91' => [
            'kind' => Integration::KIND_SMS, 'provider' => 'msg91', 'title' => 'SMS (MSG91)',
            'about' => 'Backup for sign-in codes and consent links. Needs DLT registration: entity, sender ID and templates.',
            'fields' => [
                ['name' => 'api_key', 'label' => 'Auth key', 'secret' => true],
                ['name' => 'otp_template_id', 'label' => 'Sign-in code template ID (with ##otp##)'],
                ['name' => 'consent_template_id', 'label' => 'Parent consent template ID (with ##name## and ##link##)'],
            ],
        ],
        'payments:razorpay' => [
            'kind' => Integration::KIND_PAYMENTS, 'provider' => 'razorpay', 'title' => 'Payments (Razorpay)',
            'about' => 'UPI AutoPay monthly plans, cards, net banking and one-time payments. In Razorpay: Settings → API keys, and Settings → Webhooks (URL shown on HQ → Payments and packages; events payment.captured, payment.failed, payment_link.paid, subscription.charged, subscription.halted, subscription.cancelled, refund.processed). Access locks after the free trial only once this is connected.',
            'fields' => [
                ['name' => 'key_id', 'label' => 'Key ID', 'pattern' => '^rzp_(test|live)_[A-Za-z0-9]{6,40}$', 'placeholder' => 'rzp_live_…'],
                ['name' => 'api_key', 'label' => 'Key secret', 'secret' => true],
                ['name' => 'webhook_secret', 'label' => 'Webhook secret', 'secret' => true],
            ],
        ],
        'payouts:razorpayx' => [
            'kind' => Integration::KIND_PAYOUTS, 'provider' => 'razorpayx', 'title' => 'Partner payouts (RazorpayX)',
            'about' => 'Optional. Webhook URL: /api/v1/webhooks/razorpayx. Checks partners\' bank accounts with a ₹1 penny drop and pays partners straight from the RazorpayX current account. Without it, HQ checks a cancelled cheque and pays by bank transfer, typing the UTR. In RazorpayX: Settings → API keys, your current account number, and Settings → Webhooks (events payout.processed, payout.reversed, payout.failed, fund_account.validation.completed).',
            'fields' => [
                ['name' => 'key_id', 'label' => 'Key ID', 'pattern' => '^rzp_(test|live)_[A-Za-z0-9]{6,40}$', 'placeholder' => 'rzp_live_…'],
                ['name' => 'api_key', 'label' => 'Key secret', 'secret' => true],
                ['name' => 'account_number', 'label' => 'RazorpayX account number', 'pattern' => '^[0-9]{8,20}$'],
                ['name' => 'webhook_secret', 'label' => 'Webhook secret', 'secret' => true],
            ],
        ],
        'calls:exotel' => [
            'kind' => Integration::KIND_CALLS, 'provider' => 'exotel', 'title' => 'Counsellor calls (Exotel)',
            'about' => 'Optional. Connects a counsellor and a student through an ExoPhone so neither sees the other\'s number; works on any phone. In Exotel: Settings → API (API key, API token, account SID, subdomain) and an ExoPhone number. Without it, counsellors see the student\'s number when they choose to call, and every view is logged.',
            'fields' => [
                ['name' => 'account_sid', 'label' => 'Account SID'],
                ['name' => 'api_key', 'label' => 'API key', 'secret' => true],
                ['name' => 'api_token', 'label' => 'API token', 'secret' => true],
                ['name' => 'subdomain', 'label' => 'Subdomain', 'placeholder' => 'api.exotel.com'],
                ['name' => 'caller_id', 'label' => 'ExoPhone (caller ID)', 'pattern' => '^0?[0-9]{10,12}$'],
            ],
        ],
        'monitoring:sentry' => [
            'kind' => Integration::KIND_MONITORING, 'provider' => 'sentry', 'title' => 'Error tracking (Sentry)',
            'about' => 'Optional. Server errors, app crashes and failed offline syncs are always listed on HQ → System health; with Sentry connected they also go to your Sentry project, with alerts by email. The free Developer plan covers one user and a monthly error quota, so each problem is sent when first seen and then at most once an hour. Personal details are removed before sending. In Sentry: Project → Settings → Client Keys (DSN).',
            'fields' => [
                ['name' => 'api_key', 'label' => 'DSN', 'secret' => true],
                ['name' => 'environment', 'label' => 'Environment name', 'placeholder' => 'production'],
            ],
        ],
        // Sprint 26A: stops bots from asking for sign-in codes (OTP pumping) and spamming website forms.
        'bot_check:turnstile' => [
            'kind' => 'bot_check', 'provider' => 'turnstile', 'title' => 'Human check (Cloudflare Turnstile)',
            'about' => 'Free. Before a sign-in code is sent on the web, and before website and partner forms are accepted, Cloudflare checks quietly that a person is there (most people never see a puzzle). In Cloudflare: Turnstile → Add widget → your domains → Managed. Copy the site key and the secret key.',
            'fields' => [
                ['name' => 'site_key', 'label' => 'Site key', 'pattern' => '^[0-9A-Za-z_-]{10,80}$'],
                ['name' => 'api_key', 'label' => 'Secret key', 'secret' => true],
            ],
        ],
        'app_integrity:google' => [
            'kind' => 'app_integrity', 'provider' => 'google', 'title' => 'Genuine app check (Google Play Integrity)',
            'about' => 'Free up to 10,000 checks a day. Before a sign-in code is sent to the Android app, Google confirms the request comes from the MVA app installed from Google Play, not a script. Rooted and older phones still work. In Google Cloud: enable the Play Integrity API, create a service account and a JSON key; in Play Console: App integrity → link the Cloud project. Switch the check on in HQ → Security once the Play build with it is live.',
            'fields' => [
                ['name' => 'package_name', 'label' => 'Android package', 'pattern' => '^[a-z][a-z0-9_.]{2,100}$', 'placeholder' => 'com.mayura.virtualacademy'],
                ['name' => 'cloud_project_number', 'label' => 'Google Cloud project number', 'pattern' => '^[0-9]{6,20}$'],
                ['name' => 'api_key', 'label' => 'Service account key (JSON)', 'secret' => true, 'max' => 6000],
            ],
        ],
        'video_account:bunny' => [
            'kind' => Integration::KIND_VIDEO_ACCOUNT, 'provider' => 'bunny', 'title' => 'Bunny account (billing)',
            'about' => 'Account API key, used only to read this month\'s charges, balance and data delivered for the cost card.',
            'fields' => [['name' => 'api_key', 'label' => 'Account API key', 'secret' => true]],
        ],
    ];

    /** Services with their own pages. */
    public const LINKED = [
        ['kinds' => [Integration::KIND_VOICE], 'title' => 'Narration voice (Azure or Google)', 'href' => '/hq/media'],
        ['kinds' => [Integration::KIND_AVATAR], 'title' => 'Presenter (HeyGen)', 'href' => '/hq/media'],
        ['kinds' => [Integration::KIND_VIDEO_HOST], 'title' => 'Video hosting (Bunny Stream, VdoCipher)', 'href' => '/hq/video-test'],
    ];

    public const LATER = [
        ['title' => 'Cloud storage (Cloudflare R2, AWS S3 Mumbai)', 'sprint' => 'Sprint 4', 'about' => '3D models, offline packs and personal uploads move off the server.'],
        ['title' => 'Push notifications (Expo / FCM / APNs)', 'sprint' => 'Sprint 7', 'about' => 'Tips are built and sent through Expo; the Android and iPhone builds need their EAS project ID after deployment.'],
    ];

    public static function connected(string $kind): bool
    {
        return Integration::query()->where('kind', $kind)->where('is_active', true)->where(fn ($q) => $q->whereNull('last_check_ok')->orWhere('last_check_ok', true))->exists();
    }

    public static function sampleMode(): bool
    {
        return (bool) AppSetting::get('content.sample_mode', true);
    }

    /**
     * What each feature needs. "locked" features are blocked; features that fall back to
     * sample content are only blocked when HQ turns sample mode off.
     */
    public static function features(): array
    {
        $messaging = self::connected(Integration::KIND_WHATSAPP) || self::connected(Integration::KIND_SMS);
        $sample = self::sampleMode();
        $row = fn (string $key, string $title, array $needs, bool $ok, ?string $fallback = null) => [
            'key' => $key, 'title' => $title, 'needs' => $needs, 'ok' => $ok,
            'state' => $ok ? 'on' : ($fallback && $sample ? 'sample' : 'locked'), 'fallback' => $fallback,
        ];

        return [
            $row('student_sign_in', 'Student sign-in and parent consent', ['WhatsApp or SMS'], $messaging || app()->environment(['local', 'testing'])),
            $row('content_ai', 'AI content: topic packs, questions, scene drafts, paper tagging', ['AI'], self::connected(Integration::KIND_AI), 'Sample content, clearly marked'),
            $row('narration', 'Narrated lesson videos', ['Narration voice'], self::connected(Integration::KIND_VOICE), 'Silent sample videos with captions'),
            $row('presenter', 'Presenter clips (Kavya Ma\'am)', ['Presenter'], self::connected(Integration::KIND_AVATAR), 'Title cards'),
            $row('video_hosting', 'Copy lessons to the video provider', ['Video hosting'], self::connected(Integration::KIND_VIDEO_HOST)),
            $row('video_costs', 'Video cost card', ['Bunny account key or VdoCipher'], self::connected(Integration::KIND_VIDEO_ACCOUNT) || self::connected(Integration::KIND_VIDEO_HOST)),
        ];
    }

    /** Whether an action may run now; returns the reason when it may not. */
    public static function blockedReason(string $feature): ?string
    {
        $f = collect(self::features())->firstWhere('key', $feature);
        if (! $f || $f['state'] !== 'locked') {
            return null;
        }

        return 'Connect '.implode(' and ', $f['needs']).' on HQ → Integrations first'.($f['fallback'] ? ', or turn sample mode back on' : '').'.';
    }
}
