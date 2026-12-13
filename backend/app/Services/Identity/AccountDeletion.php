<?php

namespace App\Services\Identity;

use App\Models\AuditLog;
use App\Models\Doubt;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Deleting an account (Sprint 8E; Google Play requires it in the app and on the web). Everything
 * about the student's learning is deleted: plans, answers, tests, notebook, doubts and their photos,
 * tips, devices, parent links and invites. What the law asks MVA to keep stays, without anything
 * that identifies the student beyond it: payments and GST invoices (kept 8 years under GST rules),
 * the fact that consent was given (without the parent's number) and the security log.
 */
class AccountDeletion
{
    /** Deleted in this order (children before parents). */
    private const TABLES = [
        'practice_attempts', 'practice_sessions', 'flashcard_reviews', 'mistakes', 'lesson_progress', 'test_attempts', 'diagnostics',
        'plan_tasks', 'tips', 'push_tokens', 'parent_contacts', 'code_redemptions', 'referrals', 'referral_codes', 'subscriptions', 'student_devices', 'student_profiles',
    ];

    public function delete(Student $student, string $by): void
    {
        $phone = $student->phone;
        $photos = Doubt::query()->where('student_id', $student->id)->whereNotNull('photo_path')->pluck('photo_path')->all();

        DB::transaction(function () use ($student, $by, $phone) {
            Doubt::query()->where('student_id', $student->id)->delete();
            foreach (self::TABLES as $table) {
                if (Schema::hasColumn($table, 'student_id')) {
                    DB::table($table)->where('student_id', $student->id)->delete();
                }
            }
            DB::table('content_reports')->where('student_id', $student->id)->update(['student_id' => null]);
            DB::table('usage_events')->where('student_id', $student->id)->update(['student_id' => null]);
            DB::table('otp_challenges')->where('phone', $phone)->delete();
            DB::table('consents')->where('student_id', $student->id)->update(['parent_phone' => null, 'parent_name' => null, 'evidence' => null, 'token_hash' => null, 'status' => 'withdrawn', 'withdrawn_at' => DB::raw('coalesce(withdrawn_at, CURRENT_TIMESTAMP)')]);
            $student->tokens()->delete();
            $student->forceFill([
                'phone' => 'deleted-'.$student->id, 'name' => null, 'birth_year' => null, 'birth_month' => null,
                'status' => 'deleted', 'consent_state' => 'withdrawn', 'last_seen_at' => null,
            ])->save();
            AuditLog::record('student.deleted', $student, ['by' => $by], $by, $by === 'student' ? $student->id : null);
        });
        foreach ($photos as $path) {
            Storage::disk('local')->delete($path);
        }
        Storage::disk('local')->deleteDirectory('doubt-photos/'.$student->id);
    }
}
