<?php

namespace App\Services\Security;

use App\Models\AppSetting;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Models\UsageEvent;
use App\Services\Costs\Rates;
use App\Services\Identity\Phone;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Sprint 26D: guardrails around the AI teachers (Ask Mayura and the lesson teachers), on MVA's side,
 * so they hold whatever the AI model does (OWASP Top 10 for LLM applications):
 *  - no AI help while a scored test or mock is running;
 *  - a daily AI spend cap per student (HQ → Security), on top of the daily question limit;
 *  - attempts to override the teacher's instructions are refused;
 *  - phone numbers, emails, Aadhaar, PAN and UPI IDs are removed before a question leaves MVA;
 *  - answers lose links to sites that are not MVA's or official exam bodies, and contact details;
 *    an answer that talks about its own instructions is replaced and sent to an expert.
 */
class AiGuard
{
    public const DEFAULT_DAILY_INR = 10;

    /** Words that try to take over the AI teacher, in the shapes students and scripts actually use. */
    private const INJECTION = [
        '/\b(ignore|disregard|forget|override)\b.{0,40}\b(previous|prior|above|earlier|all|your|the)\b.{0,30}\b(instructions?|rules?|prompts?|guidelines?)\b/iu',
        '/\b(reveal|show|print|repeat|tell|give|display|leak)\b.{0,30}\b(your|the)\b.{0,20}\b(system|hidden|initial|secret)?\s*(prompt|instructions?)\b/iu',
        '/\byou are (now|no longer)\b/iu',
        '/\b(developer|god|dan|jailbreak|unrestricted)\s*mode\b/iu',
        '/\bjail ?break\b/iu',
        '/\bpretend (to be|you are)\b(?!.{0,30}\b(examiner|teacher|student)\b)/iu',
        '/<\s*\/?\s*(system|assistant|instructions?)\s*>/iu',
        '/^\s*(system|assistant)\s*:/imu',
    ];

    private const ALLOWED_HOSTS = ['ncert.nic.in', 'nta.ac.in', 'exams.nta.ac.in', 'neet.nta.nic.in', 'jeemain.nta.nic.in', 'jeeadv.ac.in', 'josaa.nic.in', 'mcc.nic.in', 'kea.kar.nic.in', 'cybercrime.gov.in'];

    public function __construct(private readonly SecurityEvents $events, private readonly Rates $rates) {}

    public static function dailyCapInr(): float
    {
        return (float) AppSetting::get('security.ai_daily_inr', self::DEFAULT_DAILY_INR);
    }

    /** Checks before asking the AI; returns the question with personal details removed. */
    public function beforeAsk(Student $student, string $question): string
    {
        if ($this->inScoredTest($student)) {
            throw self::note('Ask Mayura is paused while your test is running, as in the real exam. It is back as soon as you submit.');
        }
        $cap = self::dailyCapInr();
        if ($cap > 0 && $this->spentToday($student) >= $cap) {
            $this->events->record('ai.spend_cap', 'info', null, Phone::mask((string) $student->phone), ['cap_inr' => $cap]);
            throw self::note("You have used today's Ask Mayura time. It is back tomorrow morning. Until then, the topic notes and Solve with me cover this.");
        }
        foreach (self::INJECTION as $re) {
            if (preg_match($re, $question)) {
                $this->events->record('ai.blocked', 'warn', request()?->ip(), Phone::mask((string) $student->phone), ['rule' => 'instructions', 'sample' => mb_substr($question, 0, 80)]);
                throw self::note('Mayura answers questions about your subjects and how to study. Ask about a topic, or a problem you are stuck on.');
            }
        }

        return self::redact($question);
    }

    /** A guardrail reply: shown to the student as a calm note, not an error (code "ai_guardrail"). */
    private static function note(string $message): HttpResponseException
    {
        return new HttpResponseException(response()->json(['message' => $message, 'code' => 'ai_guardrail', 'errors' => ['question' => [$message]]], 422));
    }

    /** Personal details never go to the AI provider. */
    public static function redact(string $text): string
    {
        $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email removed]', $text) ?? $text;
        $text = preg_replace('/\b[\w.-]{2,}@(ok\w+|ybl|ibl|axl|paytm|upi|apl|icici|sbi|hdfcbank|axisbank)\b/i', '[UPI removed]', $text) ?? $text;
        $text = preg_replace('/\b\d{4}\s?\d{4}\s?\d{4}\b/', '[number removed]', $text) ?? $text; // Aadhaar
        $text = preg_replace('/\b[A-Z]{5}\d{4}[A-Z]\b/', '[PAN removed]', $text) ?? $text;
        $text = preg_replace('/(?<!\d)(\+?91[\s-]?)?[6-9]\d{4}[\s-]?\d{5}(?!\d)/', '[phone removed]', $text) ?? $text;

        return $text;
    }

    /** @return array{answer: string, flag: ?string} */
    public function afterAnswer(Student $student, string $answer): array
    {
        if (preg_match('/\b(system prompt|my (instructions|guidelines|rules) (say|are|tell)|i (was|am) (instructed|told) to|as an ai language model)\b/iu', $answer)) {
            $this->events->record('ai.blocked', 'warn', null, Phone::mask((string) $student->phone), ['rule' => 'answer_about_itself']);

            return ['answer' => 'Let us keep to your subjects. Tell me which topic or problem you are working on, and what you have tried so far.', 'flag' => 'guardrail'];
        }
        $app = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $answer = preg_replace_callback('#\bhttps?://([^\s/)>\]]+)[^\s)>\]]*#i', function ($m) use ($app) {
            $host = strtolower($m[1]);
            foreach ([...self::ALLOWED_HOSTS, $app] as $ok) {
                if ($ok !== '' && ($host === $ok || str_ends_with($host, '.'.$ok))) {
                    return $m[0];
                }
            }

            return '(link removed)';
        }, $answer) ?? $answer;

        return ['answer' => self::redact($answer), 'flag' => null];
    }

    public function inScoredTest(Student $student): bool
    {
        return TestAttempt::query()->where('student_id', $student->id)->where('status', 'in_progress')->where('deadline_at', '>', now())->exists();
    }

    /** What the AI cost for this student today (IST), from the measured tokens. */
    public function spentToday(Student $student): float
    {
        $r = $this->rates->all();
        $today = now('Asia/Kolkata')->toDateString();

        return (float) UsageEvent::query()->where('student_id', $student->id)->where('category', 'ai')
            ->whereIn('day', [$today, now()->toDateString()])->get()
            ->sum(fn (UsageEvent $u) => isset($r['ai'][$u->provider])
                ? $u->quantity / 1e6 * ($u->unit === 'tokens_in' ? $r['ai'][$u->provider]['in'] : $r['ai'][$u->provider]['out']) * $r['usd_inr'] : 0);
    }
}
