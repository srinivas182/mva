<?php

namespace App\Services\Identity;

/**
 * The plain-English notice shown before consent. A new version needs fresh consent.
 * To be reviewed by a lawyer before public launch (DPDP Act and Rules, 2025).
 */
final class PrivacyNotice
{
    /** v2 (Sprint 8E): adds Ask Mayura photos and voice, payments and invoices, invites, tip notifications and account deletion. */
    public const VERSION = '2026-12-v2';

    public const PURPOSES = [
        'learning' => 'Run your lessons, practice, tests and study plan, and adapt them to how you answer.',
        'progress' => 'Show your progress to you, and a weekly summary to your parent on WhatsApp.',
        'safety' => 'Keep your account safe: sign-in codes, one active phone, and records of sign-ins.',
        'support' => 'Answer your questions and fix problems you report.',
        'payments' => 'Take payments for plans, issue GST invoices, and give invite rewards.',
    ];

    public static function toArray(): array
    {
        return [
            'version' => self::VERSION,
            'title' => 'How Mayura Virtual Academy uses your information',
            'collected' => [
                'Your mobile number, name, and month and year of birth.',
                'Your parent or guardian\'s name and mobile number if you are under 18.',
                'What you study and how you answer questions, so lessons can adapt.',
                'Questions you ask the AI teachers, including photos of questions you choose to send. Speaking is turned into text on your phone; your voice is never recorded or sent.',
                'If you pay: your state (for the GST invoice) and a record of each payment. Card and UPI details are handled by Razorpay and never reach MVA.',
                'Your phone model and a random number for this app on your phone, to keep one active phone per account, and a notification address if you allow tips.',
            ],
            'purposes' => self::PURPOSES,
            'promises' => [
                'We never sell your information or show you advertising.',
                'Wellbeing and counselling conversations are never shown to lecturers, partners or parents, except in a safety emergency.',
                'Your data is stored in India. To answer your questions, the question (and any photo) is sent to our AI provider, which does not use it to train its models.',
                'You or your parent can withdraw consent at any time, and you can delete your account in the app (Me → Delete my account). We then delete your information, except what the law asks us to keep, such as GST invoices.',
            ],
            'contact' => config('services.mva.privacy_contact') ?: 'Use Help in the app to reach MVA support.',
        ];
    }
}
