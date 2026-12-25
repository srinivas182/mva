<?php

namespace App\Services\Content;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentCheck;
use App\Models\ContentItem;
use App\Models\ContentReport;
use App\Models\DiagnosticAnswer;
use App\Models\LessonScene;
use App\Models\Mistake;
use App\Models\ModelAsset;
use App\Models\PracticeAttempt;
use App\Models\Question;
use App\Models\Student;
use App\Models\Topic;
use App\Models\User;
use App\Services\Learning\DiagnosticEngine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Report a problem" (Sprint 5E). Students, and experts using the student app, report a
 * question, a lesson scene, a flashcard set, an examiner card or a 3D model. HQ fixes the item
 * in place (a new version, history kept). When enough different students report the same item
 * it is paused (hidden from everyone) until HQ fixes it or decides it is fine.
 *
 * When a question's answer key is fixed, earlier answers to it are checked again: students who
 * were right all along have the mistake taken out of their notebook.
 */
class Reports
{
    public const REASONS = ['wrong_answer', 'unclear', 'typo', 'model_wrong', 'other'];

    public const KINDS = ['question', 'scene', 'flashcard', 'examiner', 'model'];

    /** Saves a report (one open report per student per item) and pauses the item if needed. */
    public function report(Student $student, string $kind, int $id, array $detail, string $reason, ?string $note): ContentReport
    {
        [$item, $detail] = $this->find($kind, $id, $detail);
        $report = ContentReport::query()->firstOrNew([
            'student_id' => $student->id, 'reportable_type' => $item->getMorphClass(), 'reportable_id' => $item->getKey(), 'status' => 'open',
        ]);
        $report->fill(['detail' => $detail + ['kind' => $kind], 'reason' => $reason, 'note' => $note !== null ? Str::limit(trim($note), 1000, '') : null])->save();
        if ($student->expert_reviewer) { // Sprint 17A: an expert's report comes first and hides the item at once
            $report->forceFill(['expert' => true])->save();
            if (! $item->paused) {
                $item->forceFill(['paused' => true])->save();
            }

            return $report;
        }

        $reporters = ContentReport::query()->where('reportable_type', $item->getMorphClass())->where('reportable_id', $item->getKey())
            ->where('status', 'open')->distinct()->count('student_id');
        if ($reporters >= Publishing::rules()['pause_after_reports'] && ! $item->paused) {
            $item->forceFill(['paused' => true])->save();
        }

        return $report;
    }

    /** Sprint 17A: an expert learner's "Looks right". */
    public function looksRight(Student $student, string $kind, int $id, array $detail): ContentCheck
    {
        [$item, $detail] = $this->find($kind, $id, $detail);

        return ContentCheck::query()->updateOrCreate(
            ['student_id' => $student->id, 'checkable_type' => $item->getMorphClass(), 'checkable_id' => $item->getKey()],
            ['detail' => $detail + ['kind' => $kind]],
        );
    }

    /** @return array{0: Model, 1: array} */
    private function find(string $kind, int $id, array $detail): array
    {
        $item = match ($kind) {
            'question' => Question::find($id),
            'model' => ModelAsset::find($id),
            'flashcard' => ContentItem::query()->where('type', ContentType::Flashcards)->find($id),
            // Lesson scene: the 3D scene when there is one, otherwise the lesson (its captions).
            'scene' => LessonScene::query()->where('content_item_id', $id)->where('scene_index', (int) ($detail['scene_index'] ?? -1))->first()
                ?? ContentItem::query()->where('type', ContentType::LessonScript)->find($id),
            // Examiner card: the id is the chapter (unit).
            'examiner' => ContentItem::query()->where('type', ContentType::ExaminerCard)
                ->whereIn('topic_id', Topic::query()->where('unit_id', $id)->pluck('id'))->first(),
            default => null,
        };
        if (! $item) {
            throw ValidationException::withMessages(['id' => 'We could not find that item. Please try again.']);
        }
        $view = self::view($detail['view'] ?? null);
        $keep = array_intersect_key($detail, array_flip(['scene_index', 'card', 'lesson_id']));
        if ($kind === 'scene') {
            $keep['lesson_id'] = $id;
        }
        if ($kind === 'examiner') {
            $keep['unit_id'] = $id;
        }

        return [$item, array_map('intval', $keep) + ($view ? ['view' => $view] : [])];
    }

    /**
     * What the student was looking at in a 3D scene (Sprint 13D): the camera position and target
     * and the moment in the scene, so the expert can open exactly that view.
     */
    public static function view(mixed $v): ?array
    {
        if (! is_array($v)) {
            return null;
        }
        $vec = fn ($a) => is_array($a) && count($a) === 3 && collect($a)->every(fn ($x) => is_numeric($x)) ? array_map(fn ($x) => round((float) $x, 3), array_values($a)) : null;
        $camera = $vec($v['camera'] ?? null);
        $target = $vec($v['target'] ?? null);
        if (! $camera || ! $target) {
            return null;
        }

        return ['camera' => $camera, 'target' => $target, 't' => round(max(0, (float) ($v['t'] ?? 0)), 2)];
    }

    /** Saves the small picture of the student's view with the report (JPEG, at most about 300 KB). */
    public function attachSnapshot(ContentReport $report, string $base64): void
    {
        $bytes = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $base64) ?? '', true);
        if ($bytes === false || strlen($bytes) > 300_000 || ! str_starts_with($bytes, "\xFF\xD8")) {
            return; // not a small JPEG: keep the report without the picture
        }
        $path = "reports/{$report->id}.jpg";
        Storage::disk('local')->put($path, $bytes);
        $report->forceFill(['detail' => ($report->detail ?? []) + ['snapshot' => $path]])->save();
    }

    /** The student's own reports and what happened to them. */
    public function mine(Student $student): array
    {
        return ContentReport::query()->with('reportable')->where('student_id', $student->id)->latest('id')->limit(30)->get()
            ->map(fn (ContentReport $r) => [
                'id' => $r->id, 'kind' => $r->detail['kind'] ?? null, 'what' => $this->label($r->reportable, $r->detail ?? []), 'reason' => $r->reason,
                'status' => $r->status, 'reported_at' => $r->created_at?->toDateString(), 'resolved_at' => $r->resolved_at?->toDateString(),
                'new' => $r->status === 'fixed' && $r->seen_at === null,
                // Sprint 13D: how many students have answered the fixed question since the fix.
                'reached' => $r->status === 'fixed' && $r->reportable instanceof Question && $r->resolved_at
                    ? PracticeAttempt::query()->where('question_id', $r->reportable_id)->where('created_at', '>', $r->resolved_at)->distinct()->count('student_id')
                    : null,
            ])->all();
    }

    public function markSeen(Student $student): void
    {
        ContentReport::query()->where('student_id', $student->id)->where('status', 'fixed')->whereNull('seen_at')->update(['seen_at' => now()]);
    }

    /** HQ queue: open reports grouped by item, most-reported first. */
    public function queue(): Collection
    {
        return ContentReport::query()->with('reportable')->where('status', 'open')->get()
            ->groupBy(fn (ContentReport $r) => $r->reportable_type.':'.$r->reportable_id)
            ->map(function (Collection $rows) {
                $first = $rows->first();
                $item = $first->reportable;

                return [
                    'type' => $this->typeKey($first->reportable_type), 'id' => $first->reportable_id,
                    'kind' => $first->detail['kind'] ?? null,
                    'what' => $this->label($item, $first->detail ?? []),
                    'edit_url' => $this->editUrl($item, $first->detail ?? []),
                    'paused' => (bool) $item?->paused,
                    'students' => $rows->pluck('student_id')->unique()->count(),
                    'expert' => $rows->contains('expert', true), // Sprint 17A: expert learners' reports come first
                    'reasons' => $rows->countBy('reason')->all(),
                    'notes' => $rows->pluck('note')->filter()->take(5)->values()->all(),
                    // Sprint 13D: what students were looking at when they reported a 3D scene or model.
                    'views' => $rows->filter(fn (ContentReport $r) => isset($r->detail['view']))->take(3)->map(fn (ContentReport $r) => $r->detail['view'] + [
                        'snapshot_url' => isset($r->detail['snapshot']) ? route('hq.reports.snapshot', $r) : null,
                    ])->values()->all(),
                    'first_at' => $rows->min('created_at')?->toDateTimeString(),
                ];
            })->sortBy(fn ($r) => [$r['expert'] ? 0 : 1, -$r['students']])->values();
    }

    /**
     * Closes every open report on an item: fixed (after editing it), dismissed (nothing wrong) or
     * removed (taken away from students). The item is no longer paused unless it was removed.
     */
    public function resolve(string $type, int $id, string $outcome, User $by): array
    {
        $class = $this->classFor($type);
        $item = $class::query()->findOrFail($id);
        $rescored = null;
        DB::transaction(function () use ($item, $outcome, $by, &$rescored) {
            ContentReport::query()->where('reportable_type', $item->getMorphClass())->where('reportable_id', $item->getKey())->where('status', 'open')
                ->update(['status' => $outcome === 'dismissed' ? 'dismissed' : 'fixed', 'resolved_by' => $by->id, 'resolved_at' => now()]);
            if ($outcome === 'removed') {
                $item->forceFill(['status' => match (true) {
                    $item instanceof ModelAsset => 'rejected',
                    $item instanceof LessonScene => 'changes_requested',
                    default => ReviewStatus::Rejected,
                }, 'paused' => false])->save();
            } else {
                $item->forceFill(['paused' => false])->save();
            }
            if ($outcome === 'fixed' && $item instanceof Question) {
                $rescored = $this->rescore($item);
            }
        });

        return ['rescored' => $rescored];
    }

    /**
     * Checks every earlier answer to a question again with its current answer key. Mistakes from
     * answers that were right after all leave the notebook.
     */
    public function rescore(Question $q): array
    {
        $changed = 0;
        foreach (PracticeAttempt::query()->where('question_id', $q->id)->where('skipped', false)->cursor() as $a) {
            $now = DiagnosticEngine::isCorrect($q, $a->answer['value'] ?? null);
            if ($now !== $a->correct) {
                $a->update(['correct' => $now]);
                $changed++;
            }
        }
        foreach (DiagnosticAnswer::query()->where('question_id', $q->id)->where('skipped', false)->cursor() as $d) {
            $now = DiagnosticEngine::isCorrect($q, $d->answer);
            if ($now !== (bool) $d->correct) {
                $d->update(['correct' => $now]);
            }
        }
        $cleared = 0;
        foreach (Mistake::query()->where('question_id', $q->id)->where('status', 'open')->get() as $m) {
            $last = PracticeAttempt::query()->where('student_id', $m->student_id)->where('question_id', $q->id)->latest('id')->first();
            if ($last && $last->correct) {
                $m->delete();
                $cleared++;
            }
        }

        return ['answers_changed' => $changed, 'mistakes_cleared' => $cleared];
    }

    private function label(?Model $item, array $detail): string
    {
        return match (true) {
            $item instanceof Question => Str::limit((string) $item->stem, 120),
            $item instanceof LessonScene => 'Lesson scene '.($item->scene_index + 1).': '.(string) ($item->script?->body['title'] ?? 'Lesson'),
            $item instanceof ModelAsset => '3D model: '.$item->name,
            $item instanceof ContentItem => match ($item->type) {
                ContentType::Flashcards => 'Flashcard '.((int) ($detail['card'] ?? 0) + 1).': '.Str::limit((string) ($item->body['cards'][(int) ($detail['card'] ?? 0)]['front'] ?? ''), 80),
                ContentType::ExaminerCard => 'Examiner card'.($item->topic?->unit ? ': '.$item->topic->unit->title : ''),
                ContentType::LessonScript => 'Lesson scene '.((int) ($detail['scene_index'] ?? 0) + 1).': '.(string) ($item->body['title'] ?? 'Lesson'),
                default => Str::headline($item->type->value),
            },
            default => 'Removed item',
        };
    }

    private function editUrl(?Model $item, array $detail): ?string
    {
        return match (true) {
            $item instanceof Question => route('review.questions.show', $item),
            $item instanceof LessonScene => route('lessons.builder', ['item' => $item->content_item_id, 'index' => $item->scene_index]),
            $item instanceof ModelAsset => route('models.show', $item),
            $item instanceof ContentItem && $item->type === ContentType::LessonScript => route('lessons.builder', ['item' => $item->id, 'index' => (int) ($detail['scene_index'] ?? 0)]),
            $item instanceof ContentItem => route('review.items.show', $item),
            default => null,
        };
    }

    private function typeKey(string $morph): string
    {
        return match ($morph) {
            (new Question)->getMorphClass() => 'question',
            (new LessonScene)->getMorphClass() => 'scene',
            (new ModelAsset)->getMorphClass() => 'model',
            default => 'item',
        };
    }

    /** @return class-string<Model> */
    private function classFor(string $type): string
    {
        return match ($type) {
            'question' => Question::class,
            'scene' => LessonScene::class,
            'model' => ModelAsset::class,
            'item' => ContentItem::class,
            default => abort(404),
        };
    }
}
