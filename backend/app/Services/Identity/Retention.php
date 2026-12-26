<?php

namespace App\Services\Identity;

use App\Models\AuditLog;
use App\Models\Student;
use App\Services\Messaging\Messenger;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 25C (DPDP review): data is not kept longer than it serves the student.
 * - An account unused for 3 years gets a notice (WhatsApp) and is deleted 48 hours later unless the
 *   student signs in (DPDP Rules 2025, rule 8: inform at least 48 hours before erasure).
 * - Sign-in codes are removed after 30 days.
 * - The security log is kept for at least 1 year (rule 6) and removed after 2 years.
 */
class Retention
{
    public const INACTIVE_YEARS = 3;

    public const NOTICE_HOURS = 48;

    public function __construct(private Messenger $messenger, private AccountDeletion $deletion) {}

    /** @return array{noticed: int, deleted: int, codes: int, logs: int} */
    public function run(): array
    {
        $cutoff = now()->subYears(self::INACTIVE_YEARS)->utc();
        $stale = fn () => Student::query()->whereNotIn('status', ['deleted'])->where(fn ($q) => $q->where('last_seen_at', '<', $cutoff)->orWhere(fn ($w) => $w->whereNull('last_seen_at')->where('created_at', '<', $cutoff)));

        $noticed = 0;
        foreach ($stale()->whereNull('retention_notice_at')->limit(500)->get() as $s) {
            $this->messenger->whatsappTemplate($s->phone, 'template_retention', 'mva_account_retention', [$s->name ?: 'Student', self::NOTICE_HOURS], 'retention');
            $s->forceFill(['retention_notice_at' => now()])->saveQuietly();
            AuditLog::record('retention.notice', $s, [], 'system', null);
            $noticed++;
        }

        $deleted = 0;
        foreach ($stale()->whereNotNull('retention_notice_at')->where('retention_notice_at', '<', now()->subHours(self::NOTICE_HOURS)->utc())->limit(500)->get() as $s) {
            $this->deletion->delete($s, 'system');
            $deleted++;
        }

        $codes = DB::table('otp_challenges')->where('created_at', '<', now()->subDays(30)->utc())->delete();
        $logs = DB::table('audit_logs')->where('created_at', '<', now()->subYears(2)->utc())->delete();

        return compact('noticed', 'deleted', 'codes', 'logs');
    }
}
