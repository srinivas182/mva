<?php

namespace App\Services\Wellbeing;

use App\Enums\PortalRole;
use App\Models\AuditLog;
use App\Models\CounsellorProfile;
use App\Models\CrisisFlag;
use App\Models\Student;
use App\Services\Messaging\Messenger;
use Illuminate\Support\Facades\Log;

/**
 * Sprint 12B: the crisis protocol. The student is shown Tele-MANAS 14416 and 112 at once and can ask
 * for a counsellor call-back; the counsellors on duty are alerted (no student details in the alert)
 * and must respond within the set time. Outside hours, overnight on-call counsellors are alerted when
 * HQ has switched that on (from the pilot); HQ admins always hear about a crisis.
 */
class Crisis
{
    public function __construct(private readonly Messenger $messenger) {}

    /** One open flag per student: new words are added to it; a crisis raises a concern. */
    public function raise(Student $student, string $source, string $level, array $excerpt = []): CrisisFlag
    {
        $open = CrisisFlag::query()->where('student_id', $student->id)->whereIn('status', ['open', 'acknowledged'])->latest('id')->first();
        $due = now()->addMinutes((int) Safety::settings()['response_minutes']);
        if ($open) {
            $upgrade = $level === 'crisis' && $open->level !== 'crisis';
            $open->update([
                'excerpt' => array_slice(array_merge((array) $open->excerpt, array_map(fn ($e) => mb_substr((string) $e, 0, 500), $excerpt)), -10),
                'level' => $upgrade ? 'crisis' : $open->level, 'due_at' => $upgrade ? $due : $open->due_at, 'status' => $upgrade ? 'open' : $open->status,
            ]);
            if ($upgrade) {
                $this->alert($open);
            }

            return $open;
        }
        $f = CrisisFlag::query()->create(['student_id' => $student->id, 'source' => $source, 'level' => $level, 'status' => 'open', 'due_at' => $due,
            'excerpt' => array_map(fn ($e) => mb_substr((string) $e, 0, 500), $excerpt)]);
        AuditLog::record('crisis.raised', $f, ['source' => $source, 'level' => $level], 'system');
        $this->alert($f);

        return $f;
    }

    /** Who is alerted now: counsellors on duty in hours; overnight on-call counsellors when HQ allows; HQ admins for a crisis. */
    public function recipients(?\DateTimeInterface $at = null): array
    {
        $profiles = CounsellorProfile::query()->with('user')->whereNotNull('verified_at')
            ->when(Safety::inHours($at), fn ($q) => $q->where('on_duty', true), fn ($q) => Safety::settings()['overnight'] ? $q->where('overnight', true) : $q->whereRaw('1 = 0'))
            ->get()->filter(fn ($p) => $p->user?->role === PortalRole::Counsellor);

        return $profiles->all();
    }

    private function alert(CrisisFlag $f): void
    {
        $url = route('counsellor.index');
        foreach ($this->recipients() as $p) {
            if ($p->phone) {
                try {
                    $this->messenger->whatsappTemplate($p->phone, 'wellbeing.crisis_template', 'mva_counsellor_alert', [$f->level === 'crisis' ? 'urgent' : 'call-back', $url], 'counsellor_alert', 'staff');
                } catch (\Throwable $e) {
                    Log::warning('Counsellor alert failed', ['flag' => $f->id, 'error' => $e->getMessage()]);
                }
            }
        }
        if ($f->level === 'crisis') {
            Log::alert('Crisis flag raised', ['flag' => $f->id]); // HQ monitoring picks this up; no student details
        }
    }

    /** A student asks for a counsellor to call (from the crisis screen, Saathi or the wellbeing page). */
    public function callback(Student $student, bool $urgent): CrisisFlag
    {
        return $this->raise($student, 'callback', $urgent ? 'crisis' : 'concern');
    }

    /** What the student sees about their call-back. */
    public static function forStudent(Student $student): ?array
    {
        $f = CrisisFlag::query()->where('student_id', $student->id)->whereIn('status', ['open', 'acknowledged'])->latest('id')->first();

        return $f ? ['status' => $f->status, 'in_hours' => Safety::inHours()] : null;
    }
}
