<?php

namespace App\Services\Contributions;

use App\Jobs\AssessContributionItem;
use App\Jobs\ProcessContribution;
use App\Models\AuditLog;
use App\Models\Contribution;
use App\Models\ContributionItem;
use App\Models\Pattern;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\User;
use App\Services\AiMediaClient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Contributor uploads (Sprint 13A). A sheet is split into items exactly as the contributor
 * wrote it (the AI never invents an answer), each item is tagged to a chapter, topic,
 * question type and level, and the contributor checks and corrects every item before sending
 * it. Sending starts the quality report (QualityReport).
 */
class Contributions
{
    public const MAX_ITEMS = 60;

    public function __construct(private readonly AiMediaClient $ai) {}

    /** @param array{kind:string, title:string, text?:?string, exam_id?:?int, unit_id?:?int, topic_id?:?int, meta?:array, declared_own?:bool, wanted?:?array} $data */
    public function upload(User $user, array $data, ?UploadedFile $file = null, ?UploadedFile $key = null): Contribution
    {
        if (! Contributing::canContribute($user)) {
            throw ValidationException::withMessages(['kind' => 'Contributions are paused for your account. Please contact MVA HQ.']);
        }
        $kind = $data['kind'];
        $text = trim((string) ($data['text'] ?? ''));
        if (! $file && $text === '' && in_array($kind, ['questions', 'notes'], true)) {
            throw ValidationException::withMessages(['text' => 'Paste the questions or attach a file.']);
        }
        if (! $file && in_array($kind, ['past_paper', 'model'], true)) {
            throw ValidationException::withMessages(['file' => $kind === 'model' ? 'Attach the model as a .glb file.' : 'Attach the paper as a PDF.']);
        }
        $source = $file ? $this->sourceOf($file) : 'text';
        $dir = "contributions/{$user->id}";
        $wanted = $data['wanted'] ?? null;
        $contribution = Contribution::create([
            'user_id' => $user->id, 'kind' => $kind, 'title' => Str::limit(trim($data['title']), 160, ''), 'source' => $source,
            'file_path' => $file?->storeAs($dir, Str::uuid().'.'.strtolower($file->getClientOriginalExtension() ?: 'bin'), 'local'),
            'key_path' => $key?->storeAs($dir, Str::uuid().'.pdf', 'local'),
            'exam_id' => $data['exam_id'] ?? null, 'unit_id' => $data['unit_id'] ?? null, 'topic_id' => $data['topic_id'] ?? ($wanted['topic_id'] ?? null),
            'meta' => array_filter(($data['meta'] ?? []) + ['text' => $text !== '' ? Str::limit($text, 60000, '') : null, 'wanted' => $wanted], fn ($v) => $v !== null),
            'declared_own' => (bool) ($data['declared_own'] ?? false), 'status' => 'processing',
        ]);
        AuditLog::record('contribution.uploaded', $contribution, ['kind' => $kind, 'source' => $source], 'user', $user->id);
        ProcessContribution::dispatch($contribution);

        return $contribution;
    }

    private function sourceOf(UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension());

        return match (true) {
            $ext === 'csv' => 'csv',
            $ext === 'pdf' => 'pdf',
            $ext === 'docx' => 'docx',
            $ext === 'glb' => 'glb',
            in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) => 'image',
            default => 'text',
        };
    }

    /** Splits the upload into items and tags each one. Runs in the queue. */
    public function process(Contribution $c): void
    {
        try {
            $drafts = match ($c->kind) {
                'questions' => $this->questionDrafts($c),
                'notes' => [$this->notesDraft($c)],
                'past_paper' => [['kind' => 'past_paper', 'payload' => ['year' => $c->meta['year'] ?? null, 'session' => $c->meta['session'] ?? null]]],
                'model' => [['kind' => 'model', 'payload' => array_intersect_key($c->meta ?? [], array_flip(['name', 'subject', 'tags', 'made_with_ai', 'high_risk']))]],
            };
            if ($drafts === []) {
                throw new \RuntimeException('No questions were found. Number each question (1. 2. 3.), put options on their own lines as (A) (B) (C) (D), and add "Answer: B".');
            }
            DB::transaction(function () use ($c, $drafts) {
                $c->items()->delete();
                foreach (array_slice($drafts, 0, self::MAX_ITEMS) as $i => $d) {
                    ContributionItem::create([
                        'contribution_id' => $c->id, 'user_id' => $c->user_id, 'kind' => $d['kind'], 'position' => $i + 1,
                        'topic_id' => $d['topic_id'] ?? $c->topic_id, 'pattern_id' => $d['pattern_id'] ?? null, 'level' => $d['level'] ?? null,
                        'payload' => $d['payload'], 'status' => 'draft',
                    ]);
                }
                $c->update(['status' => 'ready', 'error' => null, 'items_count' => min(count($drafts), self::MAX_ITEMS)]);
            });
        } catch (Throwable $e) {
            $c->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 480)]);
        }
    }

    /** @return list<array{kind:string, payload:array, topic_id?:?int, pattern_id?:?int, level?:?int}> */
    private function questionDrafts(Contribution $c): array
    {
        $parsed = $c->source === 'csv'
            ? SheetParser::csv((string) Storage::disk('local')->get($c->file_path))
            : $this->ai->contribParse('questions', (string) ($c->meta['text'] ?? ''), $c->file_path)['questions'] ?? [];
        $wanted = $c->meta['wanted'] ?? null;
        $topics = $this->candidates($c);

        return collect($parsed)->map(function (array $q) use ($c, $wanted, $topics) {
            $payload = array_intersect_key($q, array_flip(['stem', 'answer_type', 'options', 'numerical_answer', 'tolerance', 'hints', 'solution_steps', 'has_figure', 'needs_review', 'review_reason']));
            if ($wanted) {
                return ['kind' => 'question', 'payload' => $payload, 'topic_id' => (int) $wanted['topic_id'], 'pattern_id' => (int) $wanted['pattern_id'], 'level' => (int) $wanted['level']];
            }
            [$topicId, $patternName, $level] = $this->tag($c, $topics, $q['stem'].' '.collect($q['options'] ?? [])->pluck('text')->implode(' '));
            $payload['pattern_name'] = $patternName;

            return ['kind' => 'question', 'payload' => $payload, 'topic_id' => $topicId, 'pattern_id' => $this->matchPattern($topicId, $patternName), 'level' => $q['level'] ?? $level];
        })->all();
    }

    private function notesDraft(Contribution $c): array
    {
        $r = $this->ai->contribParse('notes', (string) ($c->meta['text'] ?? ''), $c->file_path);
        $payload = ['notes_markdown' => (string) ($r['notes_markdown'] ?? ''), 'traps' => $r['traps'] ?? [], 'flashcards' => $r['flashcards'] ?? []];
        $topicId = $c->topic_id;
        if (! $topicId) {
            [$topicId] = $this->tag($c, $this->candidates($c), Str::limit($payload['notes_markdown'], 1500, ''));
        }

        return ['kind' => 'note', 'payload' => $payload, 'topic_id' => $topicId];
    }

    /** Topics the upload can belong to: the chosen topic, the chosen chapter, or the exam (in the contributor's subjects). */
    private function candidates(Contribution $c): Collection
    {
        if ($c->topic_id) {
            return Topic::query()->with('unit.subject')->whereKey($c->topic_id)->get();
        }
        if ($c->unit_id) {
            return Topic::query()->with('unit.subject')->where('unit_id', $c->unit_id)->get();
        }
        $subjects = Contributing::subjects($c->user);

        return Topic::query()->with('unit.subject')
            ->whereHas('unit.subject', fn ($q) => $q->when($c->exam_id, fn ($w) => $w->where('exam_id', $c->exam_id))->when($subjects !== null, fn ($w) => $w->whereIn('name', $subjects)))
            ->limit(400)->get();
    }

    /** @return array{0:?int, 1:?string, 2:?int} topic, question-type name and level suggested by the AI */
    private function tag(Contribution $c, Collection $topics, string $text): array
    {
        if ($topics->isEmpty()) {
            return [null, null, null];
        }
        if ($topics->count() === 1) {
            $only = $topics->first();
            try {
                $pick = $this->ai->tag((string) ($c->exam?->name ?? $only->unit->subject->exam?->name ?? 'NEET UG'), $text, [$this->candidate($only)]);

                return [$only->id, $pick['pattern_name'] ?? null, (int) ($pick['difficulty'] ?? 3)];
            } catch (Throwable) {
                return [$only->id, null, null];
            }
        }
        try {
            $examName = (string) ($c->exam?->name ?? 'NEET UG');
            $units = $topics->groupBy('unit_id');
            $unitPick = $this->ai->tag($examName, $text, $units->map(fn ($ts) => [
                'id' => $ts->first()->unit_id, 'subject' => $ts->first()->unit->subject->name, 'unit' => $ts->first()->unit->title, 'topic' => $ts->first()->unit->title,
            ])->values()->all());
            $inUnit = $units->get($unitPick['topic_id']) ?? $units->first();
            $pick = $this->ai->tag($examName, $text, $inUnit->map(fn (Topic $t) => $this->candidate($t))->values()->all());
            $topic = $inUnit->firstWhere('id', $pick['topic_id']) ?? $inUnit->first();

            return [$topic->id, $pick['pattern_name'] ?? null, (int) ($pick['difficulty'] ?? 3)];
        } catch (Throwable) {
            return [null, null, null]; // the contributor picks the topic
        }
    }

    private function candidate(Topic $t): array
    {
        return ['id' => $t->id, 'subject' => $t->unit->subject->name, 'unit' => $t->unit->title, 'topic' => $t->title];
    }

    /** An existing question type of the topic whose name matches the AI's suggestion. */
    public function matchPattern(?int $topicId, ?string $name): ?int
    {
        if (! $topicId || ! $name) {
            return null;
        }
        $patterns = Pattern::query()->where('topic_id', $topicId)->where('is_active', true)->get(['id', 'name']);
        $wanted = mb_strtolower(trim($name));
        $best = $patterns->first(fn ($p) => mb_strtolower($p->name) === $wanted)
            ?? $patterns->first(fn ($p) => str_contains(mb_strtolower($p->name), $wanted) || str_contains($wanted, mb_strtolower($p->name)));

        return $best?->id;
    }

    /** The contributor corrects an item before sending it (or after HQ sent it back). */
    public function update(ContributionItem $item, User $user, array $data, ?UploadedFile $figure = null): ContributionItem
    {
        $this->own($item, $user);
        if (! in_array($item->status, ['draft', 'changes_requested'], true)) {
            throw ValidationException::withMessages(['item' => 'This item is with HQ now. You can change it if HQ sends it back.']);
        }
        if (isset($data['topic_id']) && $data['topic_id'] !== $item->topic_id) {
            $data['pattern_id'] = isset($data['pattern_id']) && Pattern::query()->where('topic_id', $data['topic_id'])->whereKey($data['pattern_id'])->exists() ? $data['pattern_id'] : null;
        }
        if (isset($data['pattern_id']) && $data['pattern_id'] && ! Pattern::query()->where('topic_id', $data['topic_id'] ?? $item->topic_id)->whereKey($data['pattern_id'])->exists()) {
            throw ValidationException::withMessages(['pattern_id' => 'Choose a question type of this topic.']);
        }
        $payload = $item->payload;
        if (isset($data['payload'])) {
            $merged = array_merge($payload, $data['payload']);
            $payload = $item->kind === 'question' ? array_merge($payload, self::cleanQuestion($merged)) : $merged;
            unset($payload['needs_review'], $payload['review_reason']);
        }
        $item->fill(array_intersect_key($data, array_flip(['topic_id', 'pattern_id', 'level'])) + ['payload' => $payload]);
        if ($figure) {
            $item->figure_path = $figure->storeAs("contributions/{$user->id}/figures", Str::uuid().'.'.strtolower($figure->getClientOriginalExtension()), 'local');
        }
        $item->save();

        return $item;
    }

    /** Keeps the shape of a question the contributor edited. */
    public static function cleanQuestion(array $q): array
    {
        $type = in_array($q['answer_type'] ?? 'single', ['single', 'multiple', 'match', 'numerical', 'integer'], true) ? $q['answer_type'] : 'single';
        $options = collect($q['options'] ?? [])->filter(fn ($o) => trim((string) ($o['text'] ?? '')) !== '')->values()
            ->map(fn ($o, $i) => [
                'label' => chr(65 + $i), 'text' => trim((string) $o['text']), 'is_correct' => (bool) ($o['is_correct'] ?? false),
                'why_tempting' => isset($o['why_tempting']) && trim((string) $o['why_tempting']) !== '' ? trim((string) $o['why_tempting']) : null,
            ])->all();
        $lines = fn ($v) => array_values(array_filter(array_map(fn ($l) => trim((string) $l), (array) ($v ?? [])), fn ($l) => $l !== ''));

        return [
            'stem' => trim((string) ($q['stem'] ?? '')), 'answer_type' => $type,
            'options' => in_array($type, ['single', 'multiple', 'match'], true) ? $options : [],
            'lists' => $type === 'match' ? self::cleanLists($q['lists'] ?? null) : null,
            'numerical_answer' => in_array($type, ['numerical', 'integer'], true) && is_numeric($q['numerical_answer'] ?? null) ? (float) $q['numerical_answer'] : null,
            'tolerance' => is_numeric($q['tolerance'] ?? null) ? (float) $q['tolerance'] : null,
            'hints' => $lines($q['hints'] ?? []), 'solution_steps' => $lines($q['solution_steps'] ?? []),
            'has_figure' => (bool) ($q['has_figure'] ?? false), 'own_confirmed' => (bool) ($q['own_confirmed'] ?? false),
        ];
    }

    /** Sprint 21A: List-I (P, Q, R, S…) and List-II (1, 2, 3…) of a matching-list question. */
    public static function cleanLists(mixed $lists): ?array
    {
        $side = fn ($rows, $keys) => collect((array) $rows)->map(fn ($r) => trim((string) (is_array($r) ? ($r['text'] ?? '') : $r)))
            ->filter(fn ($t) => $t !== '')->values()->map(fn ($t, $i) => ['key' => $keys[$i] ?? (string) ($i + 1), 'text' => $t])->all();
        $left = $side($lists['left'] ?? [], ['P', 'Q', 'R', 'S', 'T', 'U']);
        $right = $side($lists['right'] ?? [], ['1', '2', '3', '4', '5', '6', '7']);

        return $left && $right ? ['left' => $left, 'right' => $right] : null;
    }

    /** What still stops an item being sent, in plain words (empty when it is ready). */
    public static function problems(ContributionItem $item): array
    {
        $p = [];
        if (! $item->topic_id && in_array($item->kind, ['question', 'note'], true)) {
            $p[] = 'Choose the chapter and topic.';
        }
        if ($item->kind !== 'question') {
            return $p;
        }
        $q = $item->payload;
        if (trim((string) ($q['stem'] ?? '')) === '') {
            $p[] = 'The question is empty.';
        }
        if (in_array($q['answer_type'] ?? 'single', ['single', 'multiple', 'match'], true)) {
            $opts = collect($q['options'] ?? []);
            $right = $opts->where('is_correct', true)->count();
            if ($opts->count() < 2) {
                $p[] = 'Add at least two options.';
            }
            if ($right === 0) {
                $p[] = 'Mark the correct option.';
            } elseif (($q['answer_type'] ?? 'single') === 'single' && $right > 1) {
                $p[] = 'A single-answer question has one correct option.';
            }
        } elseif (! is_numeric($q['numerical_answer'] ?? null)) {
            $p[] = 'Enter the numerical answer.';
        }
        if (! $item->level) {
            $p[] = 'Choose a level (1 basics to 5 beyond the exam).';
        }

        return $p;
    }

    public function remove(ContributionItem $item, User $user): void
    {
        $this->own($item, $user);
        if (! in_array($item->status, ['draft', 'changes_requested'], true)) {
            throw ValidationException::withMessages(['item' => 'This item is with HQ now.']);
        }
        $item->delete();
        $item->contribution->update(['items_count' => $item->contribution->items()->count()]);
    }

    /** Sends every ready item (draft or sent back) for its quality report. */
    public function submit(Contribution $c, User $user, bool $declaredOwn): int
    {
        if ($c->user_id !== $user->id) {
            abort(403);
        }
        if (! Contributing::canContribute($user)) {
            throw ValidationException::withMessages(['submit' => 'Contributions are paused for your account.']);
        }
        if (! $declaredOwn) {
            throw ValidationException::withMessages(['declared_own' => 'Confirm that this is your own work, or material you may share (not copied from a coaching institute\'s books or modules).']);
        }
        $items = $c->items()->whereIn('status', ['draft', 'changes_requested'])->get();
        $blocked = $items->filter(fn ($i) => self::problems($i) !== []);
        if ($blocked->isNotEmpty()) {
            throw ValidationException::withMessages(['submit' => 'Fix item '.$blocked->pluck('position')->implode(', ').' first: '.implode(' ', self::problems($blocked->first()))]);
        }
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['submit' => 'Nothing to send.']);
        }
        $c->update(['declared_own' => true, 'status' => 'submitted']);
        foreach ($items as $item) {
            $item->update(['status' => 'checking']);
            AssessContributionItem::dispatch($item);
        }
        AuditLog::record('contribution.submitted', $c, ['items' => $items->count()], 'user', $user->id);

        return $items->count();
    }

    private function own(ContributionItem $item, User $user): void
    {
        if ($item->user_id !== $user->id) {
            abort(403);
        }
    }

    /** Chapters for the upload form (contributor's subjects only). */
    public static function units(User $user, ?int $examId = null): Collection
    {
        $subjects = Contributing::subjects($user);

        return Unit::query()->with('subject.exam')
            ->whereHas('subject.exam', fn ($q) => $q->where('is_active', true)->when($examId, fn ($w) => $w->whereKey($examId)))
            ->when($subjects !== null, fn ($q) => $q->whereHas('subject', fn ($w) => $w->whereIn('name', $subjects)))
            ->orderBy('subject_id')->orderBy('position')->get();
    }
}
