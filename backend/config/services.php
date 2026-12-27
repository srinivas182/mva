<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ai_media' => [
        // Python AI and media service (services/ai-media). AI provider keys are configured there for
        // now and move to HQ → Integrations in Sprint 3.
        'url' => env('AI_MEDIA_URL', 'http://127.0.0.1:8001'),
        // How often to ask HeyGen whether a presenter clip is ready
        'avatar_poll_seconds' => (int) env('AVATAR_POLL_SECONDS', 10),
    ],

    'mva' => [
        // Shown in the privacy notice; set when the grievance officer is appointed.
        'privacy_contact' => env('MVA_PRIVACY_CONTACT'),
        // Sprint 25C (DPDP): the person who answers privacy questions and grievances (name, email, phone).
        'grievance_contact' => env('MVA_GRIEVANCE_CONTACT'),
    ],

    // App notifications (Sprint 7A). The access token is optional (Expo push security setting).
    'expo' => [
        'access_token' => env('EXPO_ACCESS_TOKEN'),
    ],

    // Sprint 26C: ClamAV scans every upload before it is stored (on in production).
    'clamav' => [
        'enabled' => (bool) env('CLAMAV_ENABLED', false),
        'host' => env('CLAMAV_HOST', 'clamav'),
        'port' => (int) env('CLAMAV_PORT', 3310),
        'timeout' => (float) env('CLAMAV_TIMEOUT', 5),
    ],

];
