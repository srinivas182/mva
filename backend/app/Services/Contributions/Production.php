<?php

namespace App\Services\Contributions;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Jobs\ExtractPastPaper;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\ContributionItem;
use App\Models\ContributorProfile;
use App\Models\Exam;
use App\Models\PastPaper;
use App\Models\Pattern;
use App\Models\Question;
use App\Models\TopicGroup;
use App\Models\User;
use App\Services\Content\QuestionChecker;
use App\Services\Media\ModelLibrary;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * HQ's decision on a contributed item and automatic production (Sprint 13B–C).
 *
 * Approving turns the item into live content with no hand work:
 * - a question joins the bank with the hints, worked solution and "why not B?" notes from the
 *   quality report, at its level and question type (a new type is created when the contributor's
 *   question is of a kind the topic did not have);
 * - notes add the contributor's traps to the chapter's traps (they feed night tips and the
 *   examiner card) and their flashcards to the chapter's cards; the notes join the topic notes;
 * - a past paper is read into questions and tagged like one HQ uploads;
 * - a 3D model goes through the model library's checks.
 * Lesson and video builds are not started here: they cost money and wait for HQ's Build button.
 *
 * HQ and subject experts (their own subjects) decide. Every decision is in the audit log, and
 * approved items carry the honorarium set in HQ at the time (0 = credit only).
 */
class Production
{
    public function __construct(private readonly QuestionChecker $checker, private readonly ModelLibrary $models) {}

    public function authorize(User $user, ContributionItem $item): void
    {
        $subject = $this->subjectOf($item);
        if (! ($user->isHqAdmin() || ($subject !== null && $user->canReviewSubject($subject)))) {
            throw new AuthorizationException('You can decide only items in your own subjects.');
        }
        if ($item->user_id === $user->id && ! $user->isHqAdmin()) {
            throw new AuthorizationException('Someone else decides your own contributions.');
        }
    }

    public function subjectOf(ContributionItem $item): ?string
    {
        $item->loadMissing(['topic.unit.subject', 'contribution']);

        return $item->topic?->unit?->subject?->name ?? ($item->payload['subject'] ?? $item->contribution->meta['subject'] ?? null);
    }

    /** A trusted contributor's question that passed every check: live now, HQ still approves (status "live"). */
    public function goLive(ContributionItem $item): void
    {
        DB::transaction(function () use ($item) {
            $question = $this->question($item, ReviewStatus::InReview);
            $item->update(['status' => 'live', 'question_id' => $question->id]);
        });
    }

    /** @param array{stem?:string, options?:array, numerical_answer?:float|null, hints?:array, solution_steps?:array, level?:int, pattern_id?:int|null, topic_id?:int} $edits */
    public function approve(ContributionItem $item, User $by, ?string $note = null, array $edits = []): void
    {
        $this->authorize($by, $item);
        if (! in_array($item->status, ['in_review', 'live'], true)) {
            throw ValidationException::withMessages(['item' => 'This item is not waiting for a decision.']);
        }
        if ($item->kind === 'question' && ! $item->question_id) {
            throw ValidationException::withMessages(['item' => 'The quality report has not run yet. Run the checks again first.']);
        }
        DB::transaction(function () use ($item, $by, $note, $edits) {
            if ($edits !== []) {
                $this->applyEdits($item, $edits, $by);
            }
            match ($item->kind) {
                'question' => $this->question($item, ReviewStatus::Approved, $by),
                'note' => $item->content_item_id = $this->notes($item, $by),
                'past_paper' => $item->past_paper_id = $this->pastPaper($item, $by)->id,
                'model' => $item->model_asset_id = $this->model($item, $by)->id,
            };
            $item->fill([
                'status' => 'approved', 'hq_note' => $note, 'decided_by' => $by->id, 'decided_at' => now(),
                'honorarium' => Contributing::honorarium($item->kind),
            ])->save();
            AuditLog::record('contribution.approved', $item, ['kind' => $item->kind, 'note' => $note], 'user', $by->id);
        });
    }

    /** Back to the contributor with what to change; a live question is taken off until it comes back. */
    public function sendBack(ContributionItem $item, User $by, string $note): void
    {
        $this->authorize($by, $item);
        $this->needsNote($note);
        DB::transaction(function () use ($item, $by, $note) {
            $item->question?->forceFill(['status' => ReviewStatus::Contributed])->save();
            $item->update(['status' => 'changes_requested', 'hq_note' => $note, 'decided_by' => $by->id, 'decided_at' => now()]);
            AuditLog::record('contribution.sent_back', $item, ['note' => $note], 'user', $by->id);
        });
    }

    public function reject(ContributionItem $item, User $by, string $note): void
    {
        $this->authorize($by, $item);
        $this->needsNote($note);
        DB::transaction(function () use ($item, $by, $note) {
            $item->question?->forceFill(['status' => ReviewStatus::Rejected])->save();
            $item->update(['status' => 'rejected', 'hq_note' => $note, 'decided_by' => $by->id, 'decided_at' => now()]);
            AuditLog::record('contribution.rejected', $item, ['note' => $note], 'user', $by->id);
        });
    }

    private function needsNote(string $note): void
    {
        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'Tell the contributor what to change, in a sentence.']);
        }
    }

    /** HQ's corrections on the approval screen, kept as a new version of the question. */
    private function applyEdits(ContributionItem $item, array $edits, User $by): void
    {
        $item->fill(array_intersect_key($edits, array_flip(['topic_id', 'pattern_id', 'level'])));
        if ($item->kind !== 'question' || ! $item->question) {
            return;
        }
        $q = $item->question;
        $changes = array_intersect_key($edits, array_flip(['stem', 'options', 'numerical_answer', 'hints', 'solution_steps', 'level', 'pattern_id', 'topic_id']));
        if (isset($changes['options'])) {
            $changes['options'] = collect($changes['options'])->values()->map(fn ($o, $i) => [
                'label' => chr(65 + $i), 'text' => trim((string) $o['text']), 'is_correct' => (bool) ($o['is_correct'] ?? false),
                'why_tempting' => ($o['is_correct'] ?? false) ? null : (trim((string) ($o['why_tempting'] ?? '')) ?: null),
            ])->all();
        }
        $q->fill($changes);
        $q->version = $q->version + 1;
        $q->save();
        $q->recordVersion($by, 'Corrected by HQ on approval');
        $this->checker->run($q);
    }

    private function question(ContributionItem $item, ReviewStatus $status, ?User $by = null): Question
    {
        $item->loadMissing('user');
        $q = Question::query()->findOrFail($item->question_id);
        $item->setRelation('question', $q);
        $patternId = $item->pattern_id ?: $q->pattern_id ?: $this->patternFor($item);
        $q->forceFill([
            'version' => $status === ReviewStatus::Approved ? $q->version + 1 : $q->version,
            'status' => $status, 'pattern_id' => $patternId, 'level' => $item->level ?: $q->level, 'topic_id' => $item->topic_id ?: $q->topic_id,
            'figure_path' => $item->figure_path ?: $q->figure_path, 'contributor_id' => $item->user_id,
        ])->save();
        $item->pattern_id = $patternId;
        if ($status === ReviewStatus::Approved) {
            $q->recordVersion($by, 'Contributed by '.$item->user->name.', approved');
            $q->decisions()->create(['version' => $q->version, 'decision' => 'approved', 'comment' => 'Contributed question approved', 'user_id' => $by?->id]);
        }

        return $q;
    }

    /** A question type for a contributed question: the AI's suggestion, or "Contributed questions" for the topic. */
    private function patternFor(ContributionItem $item): int
    {
        $name = trim((string) ($item->payload['pattern_name'] ?? '')) ?: 'Contributed questions';
        $code = Str::limit('contrib-'.Str::slug($name), 60, '');

        return Pattern::query()->firstOrCreate(
            ['topic_id' => $item->topic_id, 'code' => $code],
            ['name' => Str::limit($name, 150, ''), 'description' => 'Question type added from a contributor\'s question.', 'source' => 'contributor', 'is_active' => true],
        )->id;
    }

    /** Adds the contributor's traps, flashcards and notes to the chapter's pack (new versions, history kept). */
    private function notes(ContributionItem $item, User $by): int
    {
        $topic = $item->topic()->with('unit.subject')->firstOrFail();
        $groupId = $topic->topic_group_id ?: tap(TopicGroup::create(['subject' => $topic->unit->subject->name, 'title' => $topic->title]), fn ($g) => $topic->update(['topic_group_id' => $g->id]))->id;
        $credit = self::creditName($item->user_id);
        $p = $item->payload;
        $first = null;
        $add = function (ContentType $type, callable $merge) use ($groupId, $topic, $by, $credit, &$first) {
            $ci = ContentItem::query()->where('topic_group_id', $groupId)->where('type', $type)->where('status', '!=', ReviewStatus::Rejected)->latest('id')->first();
            if ($ci) {
                $ci->body = $merge($ci->body);
                $ci->version = $ci->version + 1;
                $ci->save();
            } else {
                $ci = ContentItem::create(['topic_group_id' => $groupId, 'topic_id' => $topic->id, 'type' => $type, 'body' => $merge([]), 'status' => ReviewStatus::Approved]);
            }
            $ci->recordVersion($by, "Added from {$credit}'s notes");
            $first ??= $ci->id;
        };
        if (! empty($p['traps'])) {
            $add(ContentType::Traps, fn ($b) => ['items' => array_values(array_merge($b['items'] ?? [], array_map(fn ($t) => [
                'trap' => (string) $t['trap'], 'why_students_fall' => (string) ($t['why_students_fall'] ?? ''), 'how_to_avoid' => (string) ($t['how_to_avoid'] ?? ''), 'from' => $credit,
            ], $p['traps'])))] + array_diff_key($b, ['items' => 1]));
        }
        if (! empty($p['flashcards'])) {
            $add(ContentType::Flashcards, fn ($b) => ['cards' => array_values(array_merge($b['cards'] ?? [], array_map(fn ($c) => [
                'front' => (string) $c['front'], 'back' => (string) $c['back'],
            ], $p['flashcards'])))] + array_diff_key($b, ['cards' => 1]));
        }
        if (trim((string) ($p['notes_markdown'] ?? '')) !== '') {
            $add(ContentType::Notes, fn ($b) => ['markdown' => trim(($b['markdown'] ?? '')."\n\n## From {$credit}\n\n".trim($p['notes_markdown']))] + array_diff_key($b, ['markdown' => 1]));
        }
        if ($first === null) {
            throw ValidationException::withMessages(['item' => 'These notes have no traps, flashcards or text to add.']);
        }

        return $first;
    }

    private function pastPaper(ContributionItem $item, User $by): PastPaper
    {
        $c = $item->contribution;
        $exam = Exam::query()->findOrFail($c->exam_id);
        $year = (int) ($item->payload['year'] ?? $c->meta['year'] ?? 0);
        $session = (string) ($item->payload['session'] ?? $c->meta['session'] ?? 'Contributed');
        if ($year < 2000 || PastPaper::query()->where('exam_id', $exam->id)->where('year', $year)->where('session', $session)->exists()) {
            throw ValidationException::withMessages(['item' => "{$exam->name} {$year} {$session} is already in the library, or the year is missing."]);
        }
        $paper = $exam->pastPapers()->create([
            'year' => $year, 'session' => $session, 'source' => 'Contributed by '.self::creditName($item->user_id),
            'paper_path' => $c->file_path, 'key_path' => $c->key_path, 'status' => 'uploaded', 'uploaded_by' => $by->id,
        ]);
        ExtractPastPaper::dispatch($paper);

        return $paper;
    }

    private function model(ContributionItem $item, User $by)
    {
        $c = $item->contribution;
        $p = $item->payload + ($c->meta ?? []);
        $file = new UploadedFile(Storage::disk('local')->path($c->file_path), Str::slug((string) ($p['name'] ?? 'model')).'.glb', 'model/gltf-binary', null, true);

        return $this->models->upload($file, [
            'name' => $p['name'] ?? $c->title, 'subject' => $p['subject'] ?? null, 'tags' => $p['tags'] ?? '',
            // AI-made models keep the "AI-generated 3D illustration" label (product rule).
            'source' => ($p['made_with_ai'] ?? false) ? 'contributor_ai' : 'contributor', 'high_risk' => (bool) ($p['high_risk'] ?? false),
        ], $by);
    }

    public static function creditName(int $userId): string
    {
        $profile = ContributorProfile::query()->where('user_id', $userId)->first();

        return $profile?->credit_name ?: (string) User::query()->whereKey($userId)->value('name');
    }
}
