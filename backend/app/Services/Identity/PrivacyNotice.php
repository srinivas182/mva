<?php

namespace App\Services\Identity;

/**
 * The notice shown before consent, in English and Kannada (DPDP Rules 2025, rule 3: standalone,
 * clear, in English or a language of the Eighth Schedule). A new version needs fresh consent.
 * To be reviewed by a lawyer before public launch.
 */
final class PrivacyNotice
{
    /**
     * v2 (Sprint 8E): Ask Mayura photos and voice, payments and invoices, invites, tip notifications, deletion.
     * v3 (Sprint 25C, DPDP review): colleges and lecturers, mentors and alumni, wellbeing and counselling,
     * WhatsApp practice, shared tablets and labs, talent search checks, how long data is kept, rights,
     * breach notice and the grievance contact; Kannada text.
     */
    public const VERSION = '2026-12-v3';

    public const PURPOSES = [
        'learning' => 'Run your lessons, practice, tests and study plan, and adapt them to how you answer.',
        'progress' => 'Show your progress to you, a weekly summary to your parent on WhatsApp, and your learning (never wellbeing) to the lecturers and mentor you join.',
        'safety' => 'Keep your account safe: sign-in codes, your devices, records of sign-ins, and fair checks in talent searches.',
        'support' => 'Answer your questions, connect you to a counsellor when you ask, and fix problems you report.',
        'payments' => 'Take payments for plans, issue GST invoices, and give invite rewards.',
    ];

    private const KN_PURPOSES = [
        'learning' => 'ನಿಮ್ಮ ಪಾಠ, ಅಭ್ಯಾಸ, ಪರೀಕ್ಷೆ ಮತ್ತು ಓದಿನ ಯೋಜನೆಯನ್ನು ನಡೆಸಲು, ನೀವು ಉತ್ತರಿಸುವ ರೀತಿಗೆ ತಕ್ಕಂತೆ ಬದಲಿಸಲು.',
        'progress' => 'ನಿಮ್ಮ ಪ್ರಗತಿಯನ್ನು ನಿಮಗೆ, ವಾರದ ಸಾರಾಂಶವನ್ನು WhatsApp‌ನಲ್ಲಿ ನಿಮ್ಮ ಪೋಷಕರಿಗೆ, ಮತ್ತು ನಿಮ್ಮ ಕಲಿಕೆಯನ್ನು (ಮನಸ್ಸಿನ ಕ್ಷೇಮ ಎಂದೂ ಅಲ್ಲ) ನೀವು ಸೇರುವ ಉಪನ್ಯಾಸಕರು ಮತ್ತು ಮಾರ್ಗದರ್ಶಕರಿಗೆ ತೋರಿಸಲು.',
        'safety' => 'ನಿಮ್ಮ ಖಾತೆಯನ್ನು ಸುರಕ್ಷಿತವಾಗಿಡಲು: ಸೈನ್ ಇನ್ ಕೋಡ್, ನಿಮ್ಮ ಸಾಧನಗಳು, ಸೈನ್ ಇನ್ ದಾಖಲೆಗಳು, ಮತ್ತು ಪ್ರತಿಭಾ ಪರೀಕ್ಷೆಯಲ್ಲಿ ನ್ಯಾಯಯುತ ಪರಿಶೀಲನೆ.',
        'support' => 'ನಿಮ್ಮ ಪ್ರಶ್ನೆಗಳಿಗೆ ಉತ್ತರಿಸಲು, ನೀವು ಕೇಳಿದಾಗ ಸಲಹೆಗಾರರನ್ನು ಸಂಪರ್ಕಿಸಲು, ಮತ್ತು ನೀವು ತಿಳಿಸುವ ತೊಂದರೆಗಳನ್ನು ಸರಿಪಡಿಸಲು.',
        'payments' => 'ಯೋಜನೆಗಳ ಪಾವತಿ ಪಡೆಯಲು, GST ಬಿಲ್ ನೀಡಲು, ಮತ್ತು ಆಹ್ವಾನ ಬಹುಮಾನ ನೀಡಲು.',
    ];

    public static function toArray(?string $lang = null): array
    {
        $lang ??= app()->getLocale();
        $kn = $lang === 'kn';
        $contact = config('services.mva.grievance_contact') ?: config('services.mva.privacy_contact');

        return [
            'version' => self::VERSION,
            'language' => $kn ? 'kn' : 'en',
            'title' => $kn ? 'ಮಯೂರ ವರ್ಚುವಲ್ ಅಕಾಡೆಮಿ ನಿಮ್ಮ ಮಾಹಿತಿಯನ್ನು ಹೇಗೆ ಬಳಸುತ್ತದೆ' : 'How Mayura Virtual Academy uses your information',
            'collected' => $kn ? [
                'ನಿಮ್ಮ ಮೊಬೈಲ್ ಸಂಖ್ಯೆ, ಹೆಸರು, ಹುಟ್ಟಿದ ತಿಂಗಳು ಮತ್ತು ವರ್ಷ, ಮತ್ತು ನೀವು ಆರಿಸಿದ ಭಾಷೆ.',
                'ನಿಮಗೆ 18 ವರ್ಷಕ್ಕಿಂತ ಕಡಿಮೆ ಇದ್ದರೆ ನಿಮ್ಮ ಪೋಷಕರ ಹೆಸರು ಮತ್ತು ಮೊಬೈಲ್ ಸಂಖ್ಯೆ.',
                'ನೀವು ಏನು ಓದುತ್ತೀರಿ ಮತ್ತು ಹೇಗೆ ಉತ್ತರಿಸುತ್ತೀರಿ, ಪಾಠಗಳು ನಿಮಗೆ ತಕ್ಕಂತೆ ಬದಲಾಗಲು.',
                'AI ಶಿಕ್ಷಕರಿಗೆ ನೀವು ಕೇಳುವ ಪ್ರಶ್ನೆಗಳು ಮತ್ತು ನೀವು ಕಳುಹಿಸುವ ಪ್ರಶ್ನೆಯ ಫೋಟೋಗಳು. ಮಾತನ್ನು ನಿಮ್ಮ ಫೋನಿನಲ್ಲೇ ಪಠ್ಯವಾಗಿಸಲಾಗುತ್ತದೆ; ನಿಮ್ಮ ಧ್ವನಿಯನ್ನು ಎಂದೂ ರೆಕಾರ್ಡ್ ಮಾಡುವುದಿಲ್ಲ.',
                'ನೀವು ಆರಿಸಿದರೆ: ಮನಸ್ಸಿನ ಕ್ಷೇಮದ ದಾಖಲೆಗಳು ಮತ್ತು ಸಲಹೆಗಾರರೊಂದಿಗಿನ ಸಂಭಾಷಣೆ, WhatsApp ಅಭ್ಯಾಸ, ಪ್ರವೇಶ ಪ್ರಮಾಣಪತ್ರಗಳ ಸ್ಥಿತಿ (ಪ್ರಮಾಣಪತ್ರಗಳಲ್ಲ), ಜಿಲ್ಲೆ.',
                'ಪ್ರತಿಭಾ ಪರೀಕ್ಷೆಯಲ್ಲಿ: ನೀವು ಪರದೆ ಬಿಟ್ಟ ಬಾರಿಗಳು ಮತ್ತು ಉತ್ತರಿಸಿದ ಸಮಯ. ಕ್ಯಾಮೆರಾ ಬಳಸುವುದಿಲ್ಲ.',
                'ನೀವು ಪಾವತಿಸಿದರೆ: ರಾಜ್ಯ (GST ಬಿಲ್‌ಗಾಗಿ) ಮತ್ತು ಪಾವತಿಯ ದಾಖಲೆ. ಕಾರ್ಡ್ ಮತ್ತು UPI ವಿವರಗಳು Razorpay ಬಳಿಯೇ ಇರುತ್ತವೆ.',
                'ನಿಮ್ಮ ಫೋನ್ ಮಾದರಿ ಮತ್ತು ಈ ಆ್ಯಪ್‌ಗೆ ಒಂದು ಯಾದೃಚ್ಛಿಕ ಸಂಖ್ಯೆ, ಮತ್ತು ನೀವು ಒಪ್ಪಿದರೆ ನೋಟಿಫಿಕೇಶನ್ ವಿಳಾಸ.',
            ] : [
                'Your mobile number, name, month and year of birth, and the language you choose.',
                'Your parent or guardian\'s name and mobile number if you are under 18.',
                'What you study and how you answer questions, so lessons can adapt.',
                'Questions you ask the AI teachers, including photos of questions you choose to send. Speaking is turned into text on your phone; your voice is never recorded or sent.',
                'If you choose them: wellbeing check-ins and counselling conversations, WhatsApp practice, the status (never copies) of your admission certificates, and your district.',
                'In a talent search: how many times you left the screen and how long you took to answer. No camera is used.',
                'If you pay: your state (for the GST invoice) and a record of each payment. Card and UPI details are handled by Razorpay and never reach MVA.',
                'Your phone model and a random number for this app on your phone, and a notification address if you allow tips.',
            ],
            'purposes' => $kn ? self::KN_PURPOSES : self::PURPOSES,
            'promises' => $kn ? [
                'ನಾವು ನಿಮ್ಮ ಮಾಹಿತಿಯನ್ನು ಎಂದೂ ಮಾರುವುದಿಲ್ಲ, ಜಾಹೀರಾತು ತೋರಿಸುವುದಿಲ್ಲ, ಮತ್ತು 18 ವರ್ಷದೊಳಗಿನವರ ವರ್ತನೆಯನ್ನು ಜಾಹೀರಾತಿಗಾಗಿ ಹಿಂಬಾಲಿಸುವುದಿಲ್ಲ.',
                'ಮನಸ್ಸಿನ ಕ್ಷೇಮ ಮತ್ತು ಸಲಹೆಯ ಸಂಭಾಷಣೆಗಳನ್ನು ಉಪನ್ಯಾಸಕರು, ಪಾಲುದಾರರು ಅಥವಾ ಪೋಷಕರಿಗೆ ಎಂದೂ ತೋರಿಸುವುದಿಲ್ಲ, ಸುರಕ್ಷತೆಯ ತುರ್ತು ಸಂದರ್ಭ ಹೊರತುಪಡಿಸಿ.',
                'ನಿಮ್ಮ ಮಾಹಿತಿ ಭಾರತದಲ್ಲೇ ಸಂಗ್ರಹವಾಗುತ್ತದೆ. ಉತ್ತರಿಸಲು ನಿಮ್ಮ ಪ್ರಶ್ನೆಯನ್ನು ನಮ್ಮ AI ಸೇವಾದಾರರಿಗೆ ಕಳುಹಿಸಲಾಗುತ್ತದೆ; ಅವರು ಅದರಿಂದ ಮಾದರಿಗಳಿಗೆ ತರಬೇತಿ ನೀಡುವುದಿಲ್ಲ.',
                'ಮಾಹಿತಿ ಸೋರಿಕೆಯಾದರೆ ತಕ್ಷಣ ನಿಮಗೆ ಮತ್ತು ನಿಮ್ಮ ಪೋಷಕರಿಗೆ ತಿಳಿಸುತ್ತೇವೆ, ಮತ್ತು 72 ಗಂಟೆಗಳಲ್ಲಿ ದತ್ತಾಂಶ ಸಂರಕ್ಷಣಾ ಮಂಡಳಿಗೆ ವರದಿ ಮಾಡುತ್ತೇವೆ.',
            ] : [
                'We never sell your information, show you advertising, or track the behaviour of anyone under 18 for advertising.',
                'Wellbeing and counselling conversations are never shown to lecturers, partners or parents, except in a safety emergency.',
                'Your data is stored in India. To answer your questions, the question (and any photo) is sent to our AI provider, which does not use it to train its models.',
                'If your data is ever exposed, we tell you and your parent without delay, and report it to the Data Protection Board within 72 hours.',
            ],
            'rights' => $kn ? [
                'ಆ್ಯಪ್‌ನಲ್ಲಿ ನಿಮ್ಮ ಮಾಹಿತಿಯ ಸಾರಾಂಶ ನೋಡಿ (ನಾನು → ನನ್ನ ಮಾಹಿತಿ).',
                'ತಪ್ಪಾದ ವಿವರಗಳನ್ನು ಸರಿಪಡಿಸಲು ಕೇಳಿ, ಮತ್ತು ಯಾವಾಗ ಬೇಕಾದರೂ ಒಪ್ಪಿಗೆ ಹಿಂಪಡೆಯಿರಿ (ನೀವು ಅಥವಾ ನಿಮ್ಮ ಪೋಷಕರು).',
                'ಆ್ಯಪ್‌ನಲ್ಲಿ ನಿಮ್ಮ ಖಾತೆ ಅಳಿಸಿ (ನಾನು → ನನ್ನ ಖಾತೆ ಅಳಿಸಿ).',
                'ನಿಮ್ಮ ಪರವಾಗಿ ಈ ಹಕ್ಕುಗಳನ್ನು ಬಳಸಲು ಒಬ್ಬರನ್ನು ನೇಮಿಸಿ. ನಮ್ಮ ಉತ್ತರ ನಿಮಗೆ ತೃಪ್ತಿ ನೀಡದಿದ್ದರೆ ದತ್ತಾಂಶ ಸಂರಕ್ಷಣಾ ಮಂಡಳಿಗೆ ದೂರು ನೀಡಬಹುದು.',
            ] : [
                'See a summary of your information in the app (Me → My data).',
                'Ask us to correct anything wrong, and withdraw consent at any time (you or your parent).',
                'Delete your account in the app (Me → Delete my account).',
                'Name someone to use these rights for you. If our answer does not satisfy you, you can complain to the Data Protection Board of India.',
            ],
            'retention' => $kn ? [
                'ನೀವು ಖಾತೆ ಅಳಿಸಿದರೆ ಅಥವಾ ಒಪ್ಪಿಗೆ ಹಿಂಪಡೆದರೆ ನಿಮ್ಮ ಮಾಹಿತಿಯನ್ನು ಅಳಿಸುತ್ತೇವೆ, ಕಾನೂನು ಕೇಳುವುದನ್ನು ಹೊರತುಪಡಿಸಿ (GST ಬಿಲ್‌ಗಳು 8 ವರ್ಷ).',
                '3 ವರ್ಷ ಬಳಸದ ಖಾತೆಗಳನ್ನು ಅಳಿಸುತ್ತೇವೆ, 48 ಗಂಟೆ ಮೊದಲು ತಿಳಿಸಿ.',
                'ಸುರಕ್ಷತೆಗಾಗಿ ಸೈನ್ ಇನ್ ದಾಖಲೆಗಳನ್ನು ಕನಿಷ್ಠ 1 ವರ್ಷ ಇಡುತ್ತೇವೆ.',
            ] : [
                'We delete your information when you delete your account or withdraw consent, except what the law asks us to keep (GST invoices: 8 years).',
                'Accounts not used for 3 years are deleted, after a notice 48 hours before.',
                'Sign-in and security records are kept for at least 1 year, as the law requires.',
            ],
            'contact' => $contact
                ? ($kn ? "ದೂರು ಮತ್ತು ಗೌಪ್ಯತೆ ಸಂಪರ್ಕ: {$contact}" : "Grievance and privacy contact: {$contact}")
                : ($kn ? 'ಆ್ಯಪ್‌ನ ಸಹಾಯ ಬಳಸಿ MVA ಸಹಾಯವನ್ನು ಸಂಪರ್ಕಿಸಿ.' : 'Use Help in the app to reach MVA support.'),
        ];
    }
}
