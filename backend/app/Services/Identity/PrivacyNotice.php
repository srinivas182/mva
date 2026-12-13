<?php

namespace App\Services\Identity;

/**
 * The plain-English notice shown before consent. A new version needs fresh consent.
 * To be reviewed by a lawyer before public launch (DPDP Act and Rules, 2025).
 */
final class PrivacyNotice
{
    public const VERSION = '2026-12-v1';

    public const PURPOSES = [
        'learning' => 'Run your lessons, practice, tests and study plan, and adapt them to how you answer.',
        'progress' => 'Show your progress to you, and a weekly summary to your parent on WhatsApp.',
        'safety' => 'Keep your account safe: sign-in codes, one active phone, and records of sign-ins.',
        'support' => 'Answer your questions and fix problems you report.',
    ];

    public static function toArray(): array
    {
        return [
            'version' => self::VERSION,
            'title' => 'How Mayura Virtual Academy uses your information',
            'collected' => [
                'Your mobile number, name, and month and year of birth.',
                'Your parent or guardian\'s mobile number if you are under 18.',
                'What you study and how you answer questions, so lessons can adapt.',
                'Your phone model, to keep one active phone per account.',
            ],
            'purposes' => self::PURPOSES,
            'promises' => [
                'We never sell your information or show you advertising.',
                'Wellbeing and counselling conversations are never shown to lecturers, partners or parents, except in a safety emergency.',
                'Your data is stored in India.',
                'You or your parent can withdraw consent at any time. We then stop using your information and delete it, except what the law asks us to keep.',
            ],
            'contact' => config('services.mva.privacy_contact') ?: 'Use Help in the app to reach MVA support.',
        ];
    }
}
