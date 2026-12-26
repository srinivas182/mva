<?php

namespace App\Services\College;

use App\Models\AlumniProfile;
use App\Models\AlumniRequest;
use App\Models\MentorAssignment;
use App\Models\Student;
use App\Models\User;
use App\Services\Messaging\Push;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 23E: alumni mentors from the same districts. Past MVA students volunteer; HQ checks who
 * they are before anyone sees them. A student sees checked alumni from their own district first
 * (then their state), for their exam, and asks one. When the alumnus accepts, mentoring runs in
 * MVA's mentor system: screened notes (no phone numbers or links), cheers, goals and check-ins.
 */
class Alumni
{
    public function __construct(private readonly Mentors $mentors, private readonly Push $push) {}

    private static function shortName(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];

        return trim(($parts[0] ?? '').(isset($parts[1]) ? ' '.mb_substr($parts[1], 0, 1).'.' : ''));
    }

    private function load(int $mentorId): int
    {
        return MentorAssignment::query()->where('mentor_id', $mentorId)->whereNull('ended_at')->count();
    }

    public function forStudent(Student $student): array
    {
        $p = $student->profile;
        $tracks = $p?->tracks() ?? ['neet'];
        $district = $p?->district;
        $current = MentorAssignment::query()->where('student_id', $student->id)->whereNull('ended_at')->with('mentor:id,name')->first();
        $requests = AlumniRequest::query()->where('student_id', $student->id)->latest('id')->get()->keyBy('mentor_id');
        $list = AlumniProfile::query()->with('user:id,name,role')->where('active', true)->whereNotNull('verified_at')->whereIn('exam', $tracks)->get()
            ->filter(fn (AlumniProfile $a) => $a->user?->role?->value === 'mentor')
            ->sortBy(fn (AlumniProfile $a) => [($district && strcasecmp($a->district, $district) === 0) ? 0 : 1, $a->state === ($p?->state ?: 'Karnataka') ? 0 : 1, -$a->exam_year])
            ->map(fn (AlumniProfile $a) => [
                'id' => $a->user_id, 'name' => self::shortName($a->user->name), 'district' => $a->district, 'same_district' => $district && strcasecmp($a->district, $district) === 0,
                'now_studying' => $a->now_studying, 'exam' => $a->exam, 'exam_year' => $a->exam_year, 'languages' => $a->languages ?? [], 'story' => $a->story,
                'has_room' => $this->load($a->user_id) < $a->max_students, 'request' => $requests->get($a->user_id)?->status,
            ])->values()->take(30)->all();

        return [
            'district' => $district,
            'mentor' => $current ? ['name' => self::shortName($current->mentor?->name), 'alumni' => AlumniProfile::query()->where('user_id', $current->mentor_id)->exists()] : null,
            'alumni' => $list,
            'pending' => $requests->contains('status', 'pending'),
        ];
    }

    public function setDistrict(Student $student, string $district): array
    {
        $student->profile()->firstOrCreate([], ['exam_choice' => 'neet'])->update(['district' => trim($district)]);

        return $this->forStudent($student->fresh('profile'));
    }

    public function request(Student $student, User $mentor, ?string $message): AlumniRequest
    {
        $a = AlumniProfile::query()->where('user_id', $mentor->id)->where('active', true)->whereNotNull('verified_at')->first();
        abort_unless($a && $mentor->role?->value === 'mentor', 404);
        abort_if(MentorAssignment::query()->where('student_id', $student->id)->whereNull('ended_at')->exists(), 409, __('alumni.has_mentor'));
        abort_if(AlumniRequest::query()->where('student_id', $student->id)->where('status', 'pending')->exists(), 409, __('alumni.one_at_a_time'));
        abort_unless($this->load($mentor->id) < $a->max_students, 409, __('alumni.full'));
        if ($message && ($why = Screen::check($message))) {
            throw ValidationException::withMessages(['message' => $why]);
        }

        return AlumniRequest::query()->create(['student_id' => $student->id, 'mentor_id' => $mentor->id, 'message' => $message ? trim($message) : null]);
    }

    /** The alumnus's waiting requests, for the mentor portal. */
    public function pendingFor(User $mentor): array
    {
        return AlumniRequest::query()->with('student.profile')->where('mentor_id', $mentor->id)->where('status', 'pending')->oldest()->get()
            ->map(fn (AlumniRequest $r) => ['id' => $r->id, 'name' => self::shortName($r->student?->name), 'district' => $r->student?->profile?->district,
                'exam' => $r->student?->profile?->exam_choice, 'message' => $r->message, 'at' => $r->created_at->timezone('Asia/Kolkata')->format('d M')])->all();
    }

    public function answer(User $mentor, AlumniRequest $r, bool $accept): void
    {
        abort_unless($r->mentor_id === $mentor->id && $r->status === 'pending', 404);
        if ($accept) {
            $a = AlumniProfile::query()->where('user_id', $mentor->id)->firstOrFail();
            abort_unless($this->load($mentor->id) < $a->max_students, 409, __('alumni.full'));
            $this->mentors->assign($r->student, $mentor, $mentor, null);
        }
        $r->update(['status' => $accept ? 'accepted' : 'declined']);
        if ($st = Student::query()->with('profile')->find($r->student_id)) {
            $this->push->toStudent($st, __($accept ? 'alumni.push.accepted' : 'alumni.push.declined', ['name' => self::shortName($mentor->name)]), __($accept ? 'alumni.push.accepted_body' : 'alumni.push.declined_body'), ['screen' => 'alumni']);
        }
    }
}
