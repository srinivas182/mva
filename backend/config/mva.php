<?php

return [
    // The student web app (the same app as Android and iPhone). Set per environment.
    'app_url' => env('MVA_APP_URL', '/app/'),
    // Sprint 8C: HQ and expert accounts must use two-step sign-in. On in production unless turned off on purpose.
    'require_two_factor' => (bool) env('REQUIRE_TWO_FACTOR', env('APP_ENV') === 'production'),
    // Sprint 8C: staff join only when HQ adds them (HQ → Team); open sign-up only for local development.
    'open_registration' => (bool) env('OPEN_REGISTRATION', env('APP_ENV') === 'local'),
    // Sprint 8E: the app-store reviewers' sign-in (a dedicated number and fixed code). Off unless both are set.
    'store_review' => ['phone' => env('STORE_REVIEW_PHONE', ''), 'code' => env('STORE_REVIEW_CODE', '')],
    'contact_email' => env('MVA_CONTACT_EMAIL', 'hello@mayuravirtualacademy.in'),
];
