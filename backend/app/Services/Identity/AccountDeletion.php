<?php

namespace App\Services\Identity;

use App\Models\AuditLog;
use App\Models\Doubt;
use App\Models\Student;
use Illuminate\Database\QueryException;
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
    /**
     * Sprint 25C (DPDP review): the fixed list above covered 17 of the 71 tables that hold a
     * student's rows; every feature since Sprint 9 was missed. Now every table with a student_id
     * column is found at run time, so a new feature can never be forgotten. These are kept by law
     * (money, consent evidence) and handled apart:
     */
    public const KEEP = ['payments', 'invoices', 'consents', 'students'];

    /** Records kept for others (content quality, money owed to partners, sponsor reports) lose the link to the student. */
    public const ANONYMISE = ['content_reports', 'usage_events', 'content_checks', 'seats', 'partner_shares', 'college_sessions', 'sponsor_thanks'];

    /** @return list<string> */
    public static function studentTables(): array
    {
        return collect(Schema::getTables())->pluck('name')
            ->filter(fn ($t) => ! in_array($t, self::KEEP, true) && Schema::hasColumn($t, 'student_id'))->values()->all();
    }

    /** Sprint 25C (DPDP right to a summary): what MVA holds about the student, by kind, with counts. */
    public function summary(Student $student): array
    {
        $student->loadMissing('profile');
        $counts = collect(self::studentTables())->mapWithKeys(fn ($t) => [$t => DB::table($t)->where('student_id', $student->id)->count()])->filter()->all();

        return [
            'account' => ['phone' => Phone::mask($student->phone), 'name' => $student->name, 'born' => $student->birth_year ? sprintf('%02d/%d', $student->birth_month, $student->birth_year) : null,
                'created' => $student->created_at?->toDateString(), 'consent' => $student->consent_state],
            'profile' => $student->profile ? collect($student->profile->only(['exam_choice', 'class_level', 'exam_year', 'state', 'district', 'language', 'daily_minutes', 'tip_morning', 'tip_night', 'notifications_ok', 'whatsapp_ok', 'shoutout_ok']))->filter(fn ($v) => $v !== null)->all() : [],
            'records' => $counts,
            'kept_by_law' => ['payments' => DB::table('payments')->where('student_id', $student->id)->count(), 'invoices' => DB::table('invoices')->where('student_id', $student->id)->count()],
            'consents' => DB::table('consents')->where('student_id', $student->id)->orderBy('id')->get(['given_by', 'status', 'notice_version', 'created_at', 'withdrawn_at'])->all(),
        ];
    }

    public function delete(Student $student, string $by): void
    {
        $phone = $student->phone;
        $photos = Doubt::query()->where('student_id', $student->id)->whereNotNull('photo_path')->pluck('photo_path')->all();

        DB::transaction(function () use ($student, $by, $phone) {
            Doubt::query()->where('student_id', $student->id)->delete();
            foreach (self::ANONYMISE as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'student_id')) {
                    try {
                        DB::transaction(fn () => DB::table($table)->where('student_id', $student->id)->update(['student_id' => null])); // a savepoint, so a refusal does not end the whole deletion
                    } catch (\Throwable) {
                        // A link that cannot be empty: the row goes with the rest.
                    }
                }
            }
            // Children before parents: a table whose rows are still needed by another is tried again on the next pass.
            $left = self::studentTables();
            for ($pass = 0; $left !== [] && $pass < 6; $pass++) {
                $retry = [];
                foreach ($left as $table) {
                    try {
                        DB::transaction(fn () => DB::table($table)->where('student_id', $student->id)->delete());
                    } catch (QueryException) {
                        $retry[] = $table;
                    }
                }
                $left = $retry;
            }
            if ($left !== []) {
                throw new \RuntimeException('Could not delete from: '.implode(', ', $left));
            }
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
