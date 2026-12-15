<?php

namespace App\Services\Wellbeing;

use App\Models\SaathiMessage;
use App\Models\Student;
use App\Services\AiMediaClient;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sprint 12B: Saathi, an AI companion for feelings (always labelled AI). It listens, reflects back,
 * suggests a tool and offers a human. It never diagnoses or advises on medicines. Every message is
 * checked for risk on our side as well as by the AI; a crisis shows help at once and alerts the
 * counsellor on duty. Conversations are private, deleted after 30 days; flagged words are kept 90
 * days for the counsellor's follow-up.
 */
class Saathi
{
    public function __construct(private readonly AiMediaClient $ai, private readonly Crisis $crisis) {}

    public static function on(): bool
    {
        return (bool) Safety::settings()['saathi_on'];
    }

    public function history(Student $student): array
    {
        return SaathiMessage::query()->where('student_id', $student->id)->where('created_at', '>=', now()->subDays((int) Safety::settings()['keep_days']))
            ->orderBy('id')->limit(200)->get()->map(fn (SaathiMessage $m) => ['id' => $m->id, 'role' => $m->role, 'text' => $m->text, 'tool' => $m->tool, 'risk' => $m->risk])->all();
    }

    public function send(Student $student, string $text): array
    {
        abort_unless(self::on(), 404);
        $text = trim($text);
        $limit = (int) Safety::settings()['saathi_daily_limit'];
        if (SaathiMessage::query()->where('student_id', $student->id)->where('role', 'student')->where('created_at', '>=', now()->startOfDay())->count() >= $limit) {
            throw ValidationException::withMessages(['text' => 'Saathi needs a rest for today. If you need someone now, call Tele-MANAS on 14416 (free, any time).']);
        }
        $risk = Safety::assess($text);
        $mine = SaathiMessage::query()->create(['student_id' => $student->id, 'role' => 'student', 'text' => $text, 'risk' => $risk, 'flagged' => $risk === 'crisis']);

        $reply = null;
        $tool = null;
        if ($risk !== 'crisis') {
            try {
                $recent = SaathiMessage::query()->where('student_id', $student->id)->where('created_at', '>=', now()->subHours(12))->orderByDesc('id')->limit(12)->get()->reverse()
                    ->map(fn (SaathiMessage $m) => ['role' => $m->role, 'text' => mb_substr($m->text, 0, 1200)])->values()->all();
                $out = $this->ai->forStudent($student->id)->saathi(['name' => trim(strtok((string) $student->name, ' ') ?: ''), 'messages' => $recent]);
                $reply = (string) ($out['reply'] ?? '');
                $tool = in_array($out['tool'] ?? null, Wellbeing::TOOLS, true) ? $out['tool'] : null;
                $ai = in_array($out['risk'] ?? 'none', ['none', 'concern', 'crisis'], true) ? $out['risk'] : 'none';
                $risk = ['none' => 0, 'concern' => 1, 'crisis' => 2][$ai] > ['none' => 0, 'concern' => 1, 'crisis' => 2][$risk] ? $ai : $risk;
            } catch (Throwable $e) {
                report($e);
                $reply = __('saathi.offline');
            }
        }
        if ($risk === 'crisis') {
            $mine->update(['risk' => 'crisis', 'flagged' => true]);
            $this->crisis->raise($student, 'saathi', 'crisis', [$text]);
            $reply = __('saathi.crisis');
            $tool = null;
        } elseif ($risk === 'concern' && $mine->risk !== 'concern') {
            $mine->update(['risk' => 'concern']);
        }
        $theirs = SaathiMessage::query()->create(['student_id' => $student->id, 'role' => 'saathi', 'text' => $reply ?: __('saathi.offline'), 'risk' => $risk, 'tool' => $tool, 'flagged' => $risk === 'crisis']);

        return [
            'reply' => ['id' => $theirs->id, 'role' => 'saathi', 'text' => $theirs->text, 'tool' => $tool, 'risk' => $risk],
            'crisis' => $risk === 'crisis',
            'offer_counsellor' => $risk !== 'none',
            'helplines' => Wellbeing::HELPLINES,
        ];
    }

    /** Daily: conversations go after 30 days; flagged messages after 90 days. */
    public static function prune(): int
    {
        $s = Safety::settings();

        return SaathiMessage::query()->where('flagged', false)->where('created_at', '<', now()->subDays((int) $s['keep_days']))->delete()
            + SaathiMessage::query()->where('flagged', true)->where('created_at', '<', now()->subDays((int) $s['keep_flagged_days']))->delete();
    }

    /** The student can delete their own conversation at any time (flagged words stay for the counsellor's follow-up). */
    public static function clear(Student $student): void
    {
        SaathiMessage::query()->where('student_id', $student->id)->where('flagged', false)->delete();
    }
}
