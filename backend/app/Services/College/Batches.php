<?php

namespace App\Services\College;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\BatchFaculty;
use App\Models\BatchStudent;
use App\Models\Consent;
use App\Models\Partner;
use App\Models\Student;
use App\Models\User;
use App\Services\Identity\Phone;
use App\Services\Messaging\Messenger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 10A: batches at a college. Students join with the batch code, through a seat the college
 * gave with the batch, or when the college adds their number; in every case the student sees exactly
 * what lecturers will see and agrees first (and a parent, for under-18s). Leaving is one tap.
 * Lecturers never see wellbeing, counselling, Ask Mayura questions or anything private.
 */
class Batches
{
    /** What lecturers and mentors of a batch see; HQ can switch items off (Sprint 10F). Wellbeing is never one of them. */
    public const SEES = [
        'practice' => 'Practice results by chapter',
        'tests' => 'Test results, including batch tests',
        'weak' => 'Chapters you find hard',
        'mistakes' => 'Your mistakes, by type',
        'study_days' => 'How many days you studied',
    ];

    public const NEVER = 'Never: anything about how you feel, counselling, your questions to Ask Mayura, your notes, or a comparison with classmates.';

    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly Messenger $messenger) {}

    /** @return array<string, string> the items switched on in HQ (Sprint 10F) */
    public static function sees(): array
    {
        $off = (array) AppSetting::get('college.hidden_items', []);

        return array_diff_key(self::SEES, array_flip($off));
    }

    public static function looksLikeBatch(string $code): bool
    {
        return str_starts_with(self::normalise($code), 'CLASS-');
    }

    public static function normalise(string $code): string
    {
        $c = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');

        return str_starts_with($c, 'CLASS') && strlen($c) === 11 ? 'CLASS-'.substr($c, 5, 4).'-'.substr($c, 9) : $c;
    }

    public function create(Partner $partner, array $d, User $by): Batch
    {
        $batch = Batch::query()->create(['partner_id' => $partner->id, 'name' => $d['name'], 'exam_choice' => $d['exam_choice'], 'exam_year' => $d['exam_year'],
            'code' => $this->newCode(), 'active' => true, 'created_by' => $by->id]);
        AuditLog::record('batch.created', $batch, [], 'user', $by->id);

        return $batch;
    }

    /** @param  list<array{user_id: int, subject_id: int|null}>  $rows */
    public function setFaculty(Batch $batch, array $rows): void
    {
        $allowed = User::query()->where('partner_id', $batch->partner_id)->where('role', 'faculty')->pluck('id')->flip();
        DB::transaction(function () use ($batch, $rows, $allowed) {
            BatchFaculty::query()->where('batch_id', $batch->id)->delete();
            foreach (collect($rows)->unique(fn ($r) => $r['user_id'].'-'.($r['subject_id'] ?? '')) as $r) {
                abort_unless(isset($allowed[$r['user_id']]), 422);
                BatchFaculty::query()->create(['batch_id' => $batch->id, 'user_id' => $r['user_id'], 'subject_id' => $r['subject_id'] ?? null]);
            }
        });
    }

    /** The student typed a batch code: an invitation they still have to agree to. */
    public function join(Student $student, string $input, ?string $collegeId = null): BatchStudent
    {
        $batch = Batch::query()->with('partner')->where('code', self::normalise($input))->first();
        if (! $batch || ! $batch->active || ! $batch->partner?->active) {
            throw ValidationException::withMessages(['code' => 'That class code is not right, or the class is closed. Ask your college for it again.']);
        }
        // Sprint 17D: the college ID (roll number). One ID, one account in a college, so seats are not shared.
        $collegeId = $collegeId !== null ? strtoupper(preg_replace('/\s+/', '', $collegeId)) : null;
        if ($batch->partner->require_college_id && ! $collegeId) {
            throw ValidationException::withMessages(['college_id' => 'Enter your college ID number (on your college ID card).']);
        }
        if ($collegeId && BatchStudent::query()->where('partner_id', $batch->partner_id)->where('college_id', $collegeId)->where('student_id', '!=', $student->id)->exists()) {
            throw ValidationException::withMessages(['college_id' => 'This college ID is already linked to another account. Ask your college to help.']);
        }
        $m = $this->invite($batch, $student, 'code');
        if ($collegeId) {
            $m->forceFill(['partner_id' => $batch->partner_id, 'college_id' => $collegeId])->save();
        }

        return $m;
    }

    public function invite(Batch $batch, Student $student, string $via): BatchStudent
    {
        $m = BatchStudent::query()->firstOrNew(['batch_id' => $batch->id, 'student_id' => $student->id]);
        if ($m->exists && in_array($m->status, ['active', 'waiting_parent'], true)) {
            return $m;
        }
        $m->fill(['status' => 'invited', 'joined_via' => $m->joined_via ?? $via, 'left_at' => null, 'phone' => null])->save();

        return $m;
    }

    /**
     * The college adds students by mobile number. Students who already use MVA get an invitation in
     * the app; numbers not yet signed up are kept and become invitations when that number signs in.
     *
     * @return array{invited: int, waiting: int, skipped: list<string>}
     */
    public function addNumbers(Batch $batch, array $lines): array
    {
        $r = ['invited' => 0, 'waiting' => 0, 'skipped' => []];
        foreach ($lines as $line) {
            $phone = Phone::normalise(trim((string) $line));
            if (! $phone) {
                $r['skipped'][] = trim((string) $line);

                continue;
            }
            $student = Student::query()->where('phone', $phone)->where('status', '!=', 'deleted')->first();
            if ($student) {
                $this->invite($batch, $student, 'added');
                $r['invited']++;
            } elseif (! BatchStudent::query()->where('batch_id', $batch->id)->where('phone', $phone)->exists()) {
                BatchStudent::query()->create(['batch_id' => $batch->id, 'phone' => $phone, 'status' => 'invited', 'joined_via' => 'added']);
                $r['waiting']++;
            }
        }

        return $r;
    }

    /** Invitations kept by number become the student's once that number signs in. */
    public function claim(Student $student): void
    {
        BatchStudent::query()->whereNull('student_id')->where('phone', $student->phone)->get()->each(function (BatchStudent $m) use ($student) {
            if (BatchStudent::query()->where('batch_id', $m->batch_id)->where('student_id', $student->id)->exists()) {
                $m->delete();
            } else {
                $m->update(['student_id' => $student->id, 'phone' => null]);
            }
        });
    }

    public static function needsParent(Student $student): bool
    {
        return $student->isMinor() === true
            || Consent::query()->where('student_id', $student->id)->where('given_by', 'parent')->where('status', 'granted')->exists();
    }

    /** The student agrees to what lecturers will see; under-18s wait for a parent's yes on WhatsApp. */
    public function agree(Student $student, BatchStudent $m): BatchStudent
    {
        abort_unless($m->student_id === $student->id && in_array($m->status, ['invited', 'declined', 'left', 'parent_declined'], true), 409);
        if (! self::needsParent($student)) {
            $m->update(['status' => 'active', 'agreed_at' => now(), 'left_at' => null]);
        } else {
            $parent = Consent::query()->where('student_id', $student->id)->where('given_by', 'parent')->where('status', 'granted')->latest('id')->first();
            if (! $parent?->parent_phone) {
                throw ValidationException::withMessages(['batch' => 'We need your parent\'s consent first.']);
            }
            $m->update(['status' => 'waiting_parent', 'agreed_at' => now(), 'parent_answered_at' => null, 'left_at' => null]);
            $link = URL::temporarySignedRoute('batch-consent.show', now()->addDays(7), ['member' => $m->id]);
            $first = trim(strtok((string) $student->name, ' ') ?: '') ?: 'Your child';
            $this->messenger->whatsappTemplate($parent->parent_phone, 'batch_consent_template', 'mva_batch_consent',
                [$first, $m->batch->name, $m->batch->partner->name, $link], 'batch_consent', 'parent');
        }
        AuditLog::record('student.batch_agreed', $student, ['batch_id' => $m->batch_id, 'status' => $m->status], 'student', $student->id);

        return $m->fresh();
    }

    public function decline(Student $student, BatchStudent $m): void
    {
        abort_unless($m->student_id === $student->id && $m->status === 'invited', 409);
        $m->update(['status' => 'declined']);
    }

    public function leave(Student $student, BatchStudent $m): void
    {
        abort_unless($m->student_id === $student->id && in_array($m->status, ['active', 'waiting_parent'], true), 409);
        $m->update(['status' => 'left', 'left_at' => now()]);
        AuditLog::record('student.batch_left', $student, ['batch_id' => $m->batch_id], 'student', $student->id);
    }

    public function parentAnswer(BatchStudent $m, bool $yes): void
    {
        abort_unless($m->status === 'waiting_parent', 410);
        $m->update(['status' => $yes ? 'active' : 'parent_declined', 'parent_answered_at' => now()]);
        AuditLog::record('parent.batch_consent', $m->student, ['batch_id' => $m->batch_id, 'yes' => $yes], 'parent');
    }

    /** What the student sees: invitations and classes, with who teaches and what they see. */
    public function forStudent(Student $student): array
    {
        $this->claim($student);

        return BatchStudent::query()->with('batch.partner', 'batch.faculty.user', 'batch.faculty.subject')->where('student_id', $student->id)
            ->whereIn('status', ['invited', 'waiting_parent', 'active', 'parent_declined'])->orderByDesc('id')->get()
            ->filter(fn (BatchStudent $m) => $m->batch->active)
            ->map(fn (BatchStudent $m) => [
                'id' => $m->id, 'status' => $m->status, 'batch' => $m->batch->name, 'college' => $m->batch->partner->name,
                'lecturers' => $m->batch->faculty->map(fn (BatchFaculty $f) => ['name' => $f->user->name, 'subject' => $f->subject?->name])->values()->all(),
                'sees' => array_values(self::sees()), 'never' => self::NEVER, 'needs_parent' => self::needsParent($student),
            ])->values()->all();
    }

    /** @return list<int> active students in the batches this lecturer teaches */
    public static function studentIdsFor(User $faculty, ?Batch $batch = null): array
    {
        $batchIds = BatchFaculty::query()->where('user_id', $faculty->id)->when($batch, fn ($q) => $q->where('batch_id', $batch->id))->pluck('batch_id');

        return BatchStudent::query()->whereIn('batch_id', $batchIds)->where('status', 'active')->whereNotNull('student_id')->pluck('student_id')->unique()->values()->all();
    }

    public static function teaches(User $faculty, Batch $batch): bool
    {
        return BatchFaculty::query()->where('user_id', $faculty->id)->where('batch_id', $batch->id)->exists();
    }

    private function newCode(): string
    {
        do {
            $c = 'CLASS-';
            for ($i = 0; $i < 6; $i++) {
                $c .= ($i === 4 ? '-' : '').self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Batch::query()->where('code', $c)->exists());

        return $c;
    }
}
