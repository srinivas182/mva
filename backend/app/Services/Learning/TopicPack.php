<?php

namespace App\Services\Learning;

use App\Enums\ContentType;
use App\Models\ContentItem;
use App\Models\PackProgress;
use App\Models\PracticeSession;
use App\Models\Question;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Models\Topic;
use App\Models\Unit;
use App\Services\Content\Publishing;
use App\Services\Identity\Phone;
use App\Services\Studio\StudyMaterial;
use App\Support\Levels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Sprint 19A: the topic pack — everything for one topic on one screen, each item marked done or not.
 * Videos (the topic's video set), notes (in the app and as a branded PDF), key formulas, flashcards,
 * common mistakes (traps), the examiner card, tips, practice L1–L5 at the student's level, and a topic
 * test of fresh questions. Items come from the topic (or its shared topic group across exams).
 */
class TopicPack
{
    /** Pack items a student ticks off by reading them; flashcards, practice and the test count themselves. */
    public const READ_ITEMS = ['notes', 'formulas', 'traps', 'examiner', 'tips'];

    private const TYPES = [
        'notes' => ContentType::Notes, 'formulas' => ContentType::KeyFormulas, 'flashcards' => ContentType::Flashcards,
        'traps' => ContentType::Traps, 'examiner' => ContentType::ExaminerCard, 'tips' => ContentType::Tips,
    ];

    public function __construct(private readonly LessonCatalog $lessons) {}

    /** The pack's content items, latest live one per type. */
    public function items(Topic $topic): Collection
    {
        return Publishing::items(ContentItem::query()->whereIn('type', array_values(self::TYPES)))
            ->where(fn ($q) => $q->where('topic_id', $topic->id)->orWhere(fn ($w) => $w->whereNull('topic_id')->where('topic_group_id', $topic->topic_group_id)))
            ->orderByDesc('id')->get()
            ->unique(fn (ContentItem $i) => $i->type->value)->keyBy(fn (ContentItem $i) => array_search($i->type, self::TYPES, true));
    }

    public function forTopic(Topic $topic, Student $student): array
    {
        $items = $this->items($topic);
        $done = PackProgress::query()->where('student_id', $student->id)->where('topic_id', $topic->id)->pluck('done_at', 'item');
        $videos = collect($this->lessons->forUnit($topic->unit, $student))->filter(fn ($l) => $l['topic'] === $topic->title)->values();
        $levels = Question::query()->where('topic_id', $topic->id)->tap(fn ($q) => Publishing::questions($q))
            ->selectRaw('level, count(*) as n')->groupBy('level')->pluck('n', 'level');
        // Sprint 25F: the session touched last, the one practice resumes.
        $level = (int) (PracticeSession::query()->where('student_id', $student->id)->where('unit_id', $topic->unit_id)
            ->latest('updated_at')->latest('id')->value('level') ?? 1);
        $test = TestAttempt::query()->where('student_id', $student->id)->where('kind', 'topic')->where('topic_id', $topic->id)->latest('id')->first();
        $body = fn (string $k) => $items->get($k)?->body ?? null;
        $sample = $items->contains(fn (ContentItem $i) => (bool) ($i->body['sample'] ?? false));

        $read = fn (string $k) => ['id' => $items->get($k)?->id, 'done' => $done->has($k)];

        return [
            'topic' => ['id' => $topic->id, 'title' => $topic->title, 'unit_id' => $topic->unit_id, 'chapter' => $topic->unit->title],
            'sample' => $sample,
            'videos' => $videos->all(),
            'notes' => $body('notes') ? $read('notes') + ['markdown' => (string) ($body('notes')['markdown'] ?? ''), 'pdf_url' => $this->pdfUrl($topic, $student)] : null,
            'formulas' => $body('formulas') ? $read('formulas') + ['items' => array_values($body('formulas')['items'] ?? [])] : null,
            'traps' => $body('traps') ? $read('traps') + ['items' => array_values($body('traps')['items'] ?? [])] : null,
            'examiner' => $body('examiner') ? $read('examiner') + ['card' => $body('examiner')] : null,
            'tips' => $body('tips') ? $read('tips') + ['items' => array_values($body('tips')['items'] ?? [])] : null,
            'flashcards' => $body('flashcards') ? ['id' => $items->get('flashcards')->id, 'count' => count($body('flashcards')['cards'] ?? [])] : null,
            'practice' => ['level' => $level, 'levels' => collect(range(1, Levels::MAX))->map(fn ($l) => ['level' => $l, 'questions' => (int) ($levels[$l] ?? 0), 'beyond' => $l > Levels::topFor($student)])->all()],
            'test' => ['ready' => $levels->sum() >= 10, 'last' => $test ? ['id' => $test->id, 'status' => $test->status, 'score' => $test->score, 'max' => $test->max_score] : null],
            'progress' => $this->progress($topic, $student, $items, $done, $videos, $test),
            'ladder' => app(LevelLadder::class)->forTopic($topic, $student), // Sprint 19F: depth ladder and score out of 10
            'mind_map' => $this->mindMap($topic, $student), // Sprint 28D
            'study_urls' => $body('notes') ? $this->studyUrls($topic, $student) : null,
        ];
    }

    /** Sprint 28D: the live mind map in the student's language (null until one is made and live). */
    private function mindMap(Topic $topic, Student $student): ?array
    {
        $item = Publishing::items(ContentItem::query()->where('type', ContentType::MindMap))
            ->where(fn ($q) => $q->where('topic_id', $topic->id)->orWhere(fn ($w) => $w->whereNull('topic_id')->where('topic_group_id', $topic->topic_group_id)))
            ->latest('id')->first();
        $student->loadMissing('profile');
        $body = StudyMaterial::localised($item?->body, $student->profile?->language === 'kn' ? 'kn' : 'en');

        return $body ? ['center' => (string) ($body['center'] ?? $topic->title), 'branches' => array_values($body['branches'] ?? [])] : null;
    }

    /** Sprint 19A: done / total pack items, for the topic list. */
    public function progress(Topic $topic, Student $student, ?Collection $items = null, ?Collection $done = null, ?Collection $videos = null, ?TestAttempt $test = null): array
    {
        $items ??= $this->items($topic);
        $done ??= PackProgress::query()->where('student_id', $student->id)->where('topic_id', $topic->id)->pluck('done_at', 'item');
        $readable = collect(self::READ_ITEMS)->filter(fn ($k) => $items->has($k));
        $total = $readable->count() + 2; // + practice + topic test
        $n = $readable->filter(fn ($k) => $done->has($k))->count();
        $n += PracticeSession::query()->where('student_id', $student->id)->where('unit_id', $topic->unit_id)->whereHas('attempts', fn ($a) => $a->whereHas('question', fn ($q) => $q->where('topic_id', $topic->id)))->exists() ? 1 : 0;
        $test ??= TestAttempt::query()->where('student_id', $student->id)->where('kind', 'topic')->where('topic_id', $topic->id)->latest('id')->first();
        $n += $test?->status === 'submitted' ? 1 : 0;
        $videos ??= collect($this->lessons->forUnit($topic->unit, $student))->filter(fn ($l) => $l['topic'] === $topic->title)->values();
        if ($videos->isNotEmpty()) {
            $total += $videos->count();
            $n += $videos->filter(fn ($v) => ($v['progress']['completed'] ?? false) === true)->count();
        }

        return ['done' => $n, 'total' => $total];
    }

    /** Topics of a chapter with their pack progress (the Learn tab's chapter screen). */
    public function forUnit(Unit $unit, Student $student): array
    {
        $lessons = collect($this->lessons->forUnit($unit, $student));

        return $unit->topics()->orderBy('position')->get()->map(fn (Topic $t) => [
            'id' => $t->id, 'title' => $t->title, 'score' => app(LevelLadder::class)->forTopic($t, $student)['score'],
            'progress' => $this->progress($t, $student, null, null, $lessons->filter(fn ($l) => $l['topic'] === $t->title)->values()),
        ])->all();
    }

    public function markDone(Student $student, Topic $topic, string $item): void
    {
        PackProgress::query()->firstOrCreate(['student_id' => $student->id, 'topic_id' => $topic->id, 'item' => $item], ['done_at' => now()]);
    }

    public static function watermark(Student $student): string
    {
        return Phone::mask($student->phone).' · MVA'.str_pad((string) $student->id, 6, '0', STR_PAD_LEFT);
    }

    /** Sprint 28D: the study notes to read on the phone or print, in English and Kannada (signed links, one day). */
    public function studyUrls(Topic $topic, Student $student): array
    {
        return collect(['en', 'kn'])->mapWithKeys(fn ($l) => [$l => URL::temporarySignedRoute('topics.study', now()->addDay(), ['topic' => $topic->id, 'student' => $student->id, 'lang' => $l])])->all();
    }

    public function pdfUrl(Topic $topic, Student $student): string
    {
        return URL::temporarySignedRoute('topics.notes.pdf', now()->addDay(), ['topic' => $topic->id, 'student' => $student->id]);
    }

    /** View data for the branded notes PDF. Markdown is rendered with raw HTML stripped. */
    public function pdfData(Topic $topic, Student $student): ?array
    {
        $items = $this->items($topic);
        $notes = $items->get('notes');
        if (! $notes) {
            return null;
        }

        $study = app(StudyMaterial::class)->topicNotes($topic, 'en'); // Sprint 28D: examples, examiner view, mind map

        return [
            'title' => $topic->title, 'chapter' => $topic->unit->title, 'subject' => $topic->unit->subject?->name,
            'html' => Str::markdown((string) ($notes->body['markdown'] ?? ''), ['html_input' => 'strip', 'allow_unsafe_links' => false]),
            'formulas' => array_values($items->get('formulas')?->body['items'] ?? []),
            'traps' => array_values($items->get('traps')?->body['items'] ?? []),
            'examples' => $study['examples'] ?? [], 'examiner' => $study['examiner'] ?? [], 'mind_map' => $study['mind_map'] ?? null,
            'sample' => (bool) ($notes->body['sample'] ?? false),
            'watermark' => self::watermark($student),
        ];
    }
}
