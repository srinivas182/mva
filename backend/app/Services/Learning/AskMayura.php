<?php

namespace App\Services\Learning;

use App\Models\AppSetting;
use App\Models\Doubt;
use App\Models\Student;
use App\Services\AiMediaClient;
use App\Services\Security\AiGuard;
use App\Services\Wellbeing\Crisis;
use App\Services\Wellbeing\Safety;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * "Ask Mayura" (Sprint 7B): one place to ask anything, from anywhere in the app — typed, spoken
 * (the phone turns speech into text) or as a photo of a question. The AI picks the subject and the
 * matching AI teacher answers, labelled as AI. The same rules as Ask Kanad apply: unsure or
 * unhelpful answers go to a subject expert, and a student in distress gets care, kept private.
 * Questions share the daily limit with Ask Kanad. Photos are private: only the student and the
 * subject expert checking that doubt can open them.
 */
class AskMayura
{
    public const SUBJECTS = ['neet' => ['Physics', 'Chemistry', 'Biology'], 'jee' => ['Physics', 'Chemistry', 'Mathematics']];

    public function __construct(private readonly AiMediaClient $ai) {}

    /** The student's subjects and their AI teachers. @return list<array{subject:string, teacher:string, key:string}> */
    public function teachers(Student $student): array
    {
        $tracks = $student->profile?->tracks() ?? ['neet'];
        $all = Teachers::all();

        return collect($tracks)->flatMap(fn ($t) => self::SUBJECTS[$t] ?? [])->unique()->values()
            ->map(fn ($s) => ['subject' => $s, 'teacher' => $all[Teachers::keyFor($s)]['name'], 'key' => Teachers::keyFor($s)])->all();
    }

    public function ask(Student $student, string $question, string $via = 'text', ?UploadedFile $photo = null): Doubt
    {
        $limit = (int) AppSetting::get('doubts.daily_limit', Doubts::DEFAULT_DAILY_LIMIT);
        $today = Doubt::query()->where('student_id', $student->id)->where('created_at', '>=', now('Asia/Kolkata')->startOfDay()->utc())->count();
        if ($today >= $limit) {
            throw ValidationException::withMessages(['question' => "You have asked {$limit} questions today. Great curiosity! Ask more tomorrow, or note it down for revision."]);
        }
        $guard = app(AiGuard::class); // Sprint 26D
        $question = $guard->beforeAsk($student, $question);
        $teachers = $this->teachers($student);
        $recent = Doubt::query()->where('student_id', $student->id)->where('source', 'mayura')->where('kind', 'study')
            ->where('created_at', '>=', now()->subMinutes(30))->latest('id')->limit(4)->get()->reverse()
            ->map(fn (Doubt $d) => ['q' => $d->photo_text ?: $d->question, 'a' => $d->answer])->values()->all();

        $payload = [
            'exam' => collect($student->profile?->tracks() ?? ['neet'])->map(fn ($t) => $t === 'jee' ? 'JEE Main and Advanced' : 'NEET UG')->join(' and '),
            'teachers' => collect($teachers)->map(fn ($t) => ['subject' => $t['subject'], 'teacher' => $t['teacher']])->all(),
            'question' => $question, 'recent' => $recent,
        ];
        $path = null;
        if ($photo) {
            $path = $photo->storeAs('doubt-photos/'.$student->id, Str::uuid().'.'.$photo->extension(), 'local');
            $payload['image_base64'] = base64_encode((string) Storage::disk('local')->get($path));
            $payload['image_type'] = $photo->getMimeType() === 'image/jpg' ? 'image/jpeg' : $photo->getMimeType();
        }

        try {
            $out = $this->ai->forStudent($student->id)->mayura($payload);
        } catch (Throwable $e) {
            report($e); // logged for HQ; the student gets a calm message
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw ValidationException::withMessages(['question' => 'Mayura cannot answer right now. Please try again in a minute.']);
        }

        $kind = in_array($out['kind'] ?? 'study', ['study', 'off_topic', 'upset'], true) ? $out['kind'] : 'study';
        $confidence = max(0.0, min(1.0, (float) ($out['confidence'] ?? 0)));
        $checked = $guard->afterAnswer($student, (string) ($out['answer'] ?? ''));
        $out['answer'] = $checked['answer'];
        $teacher = collect($teachers)->firstWhere('subject', $out['subject'] ?? null);
        $coach = Teachers::all()['coach']['name'];
        [$status, $reason] = match (true) {
            $kind === 'upset' => ['private', null],
            $checked['flag'] !== null => ['flagged', $checked['flag']],
            $kind === 'study' && $confidence < Doubts::MIN_CONFIDENCE => ['flagged', 'low_confidence'],
            default => ['answered', null],
        };
        if (Safety::assess($question) === 'crisis') { // Sprint 12B: never left with a teacher's answer alone
            $kind = 'upset';
            $status = 'private';
            $out['answer'] = __('saathi.crisis');
            app(Crisis::class)->raise($student, 'mayura', 'crisis', [$question]);
        }
        if ($kind === 'upset' && $path) { // a private message keeps nothing it does not need
            Storage::disk('local')->delete($path);
            $path = null;
        }

        return Doubt::query()->create([
            'student_id' => $student->id, 'source' => 'mayura', 'via' => $photo ? 'photo' : $via,
            'subject' => $teacher['subject'] ?? 'General', 'teacher' => $kind === 'study' && $teacher ? $teacher['teacher'] : $coach,
            'question' => $question !== '' ? $question : '(photo)', 'photo_path' => $path,
            'photo_text' => $kind === 'study' ? (mb_substr((string) ($out['question_text'] ?? ''), 0, 2000) ?: null) : null,
            'answer' => (string) ($out['answer'] ?? ''), 'confidence' => $confidence, 'kind' => $kind,
            'status' => $status, 'flag_reason' => $reason,
        ]);
    }
}
