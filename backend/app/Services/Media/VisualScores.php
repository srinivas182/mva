<?php

namespace App\Services\Media;

use App\Enums\ContentType;
use App\Models\ContentItem;
use App\Models\ContentReport;
use App\Models\LessonScene;
use App\Models\LessonVideo;
use App\Models\ModelAsset;
use App\Models\PracticeAttempt;
use App\Models\Question;
use App\Models\Topic;
use App\Models\TopicVisual;
use Illuminate\Support\Collection;

/**
 * Sprint 21D: how good each topic looks, out of 10, so HQ knows where the visual standard is not
 * yet met and which lessons deserve a model when money is spent after go-live.
 *
 * The automatic score adds up what a topic has (each check names what is missing):
 *   lesson scenes 2 · 3D, rays or graphs in a scene 2 · every model approved and labelled 1 ·
 *   the video set 2 · something the student does (problem scenes or drag scenes) 1 ·
 *   no open reports about how it looks 1 · scenes on the dark stage 1.
 * A reviewer's score (compared side by side with a named leader sample) replaces it when given.
 * Priority = (10 − score) × the topic's practice in the last 30 days.
 */
class VisualScores
{
    public const CHECKS = ['scenes' => 2, 'depth' => 2, 'models_ok' => 1, 'video' => 2, 'interactive' => 1, 'no_reports' => 1, 'stage' => 1];

    /** @return array{auto: int, score: int, checks: array<string, bool>, missing: list<string>} */
    public function forTopic(Topic $topic): array
    {
        $lessonIds = ContentItem::query()->where('topic_id', $topic->id)->where('type', ContentType::LessonScript)->pluck('id');
        $scenes = LessonScene::query()->whereIn('content_item_id', $lessonIds)->get(['id', 'doc']);
        $objects = $scenes->flatMap(fn ($s) => $s->doc['objects'] ?? []);
        $modelIds = $objects->where('kind', 'model')->pluck('modelId')->filter()->unique();
        $models = ModelAsset::query()->whereIn('id', $modelIds)->get(['id', 'status', 'label']);
        $checks = [
            'scenes' => $scenes->isNotEmpty(),
            'depth' => $objects->contains(fn ($o) => in_array($o['kind'] ?? '', ['model', 'rays', 'graph'], true)),
            'models_ok' => $modelIds->isNotEmpty() && $models->count() === $modelIds->count() && $models->every(fn ($m) => $m->status === 'approved' && $m->label),
            'video' => LessonVideo::query()->whereIn('content_item_id', $lessonIds)->exists(),
            'interactive' => Question::query()->where('topic_id', $topic->id)->whereNotNull('scene')->exists(),
            'no_reports' => ! ContentReport::query()->where('status', 'open')->where(fn ($q) => $q->where(fn ($r) => $r->where('reportable_type', (new LessonScene)->getMorphClass())->whereIn('reportable_id', $scenes->pluck('id')))
                ->orWhere(fn ($r) => $r->where('reportable_type', (new ModelAsset)->getMorphClass())->whereIn('reportable_id', $modelIds)))->exists(),
            'stage' => $scenes->isNotEmpty() && $scenes->every(fn ($s) => strtoupper((string) ($s->doc['background'] ?? '')) === '#0B2F3A'),
        ];
        $auto = (int) collect(self::CHECKS)->map(fn ($w, $k) => $checks[$k] ? $w : 0)->sum();
        $review = TopicVisual::query()->where('topic_id', $topic->id)->value('review_score');

        return ['auto' => $auto, 'score' => $review !== null ? (int) $review : $auto, 'checks' => $checks,
            'missing' => collect($checks)->filter(fn ($ok) => ! $ok)->keys()->map(fn ($k) => __("visuals.missing.{$k}"))->values()->all()];
    }

    /** Every topic with its score, needs and traffic, weakest high-traffic first. */
    public function report(?string $subject = null): Collection
    {
        $since = now()->subDays(30);
        $traffic = PracticeAttempt::query()->join('questions', 'questions.id', '=', 'practice_attempts.question_id')
            ->where('practice_attempts.created_at', '>=', $since)->selectRaw('questions.topic_id as t, count(*) as n')->groupBy('questions.topic_id')->pluck('n', 't');
        $reviews = TopicVisual::query()->get()->keyBy('topic_id');

        return Topic::query()->with('unit.subject:id,name')->when($subject, fn ($q) => $q->whereHas('unit.subject', fn ($s) => $s->where('name', $subject)))
            ->orderBy('unit_id')->orderBy('position')->get()
            ->map(function (Topic $t) use ($traffic, $reviews) {
                $s = $this->forTopic($t);
                $r = $reviews->get($t->id);
                $n = (int) ($traffic[$t->id] ?? 0);

                return ['topic_id' => $t->id, 'title' => $t->title, 'chapter' => $t->unit?->title, 'subject' => $t->unit?->subject?->name,
                    'auto' => $s['auto'], 'score' => $s['score'], 'reviewed' => $r?->review_score !== null, 'missing' => $s['missing'],
                    'leader_sample' => $r?->leader_sample, 'need_kind' => $r?->need_kind, 'needs' => $r?->needs, 'traffic' => $n,
                    'priority' => (10 - $s['score']) * max(1, $n)];
            })->sortByDesc('priority')->values();
    }
}
