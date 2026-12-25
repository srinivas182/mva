<?php

namespace App\Services\Gate;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\GateReview;
use App\Models\LessonScene;
use App\Models\LessonVideo;
use App\Models\ModelAsset;
use App\Models\Question;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\User;
use App\Support\Levels;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Gate 1 (end of Sprint 2): one finished chapter per subject, judged by Srini and the experts
 * before the student app is built. Shows what is complete per topic and collects scorecards.
 */
class GateOne
{
    public const GATE = 'gate1';

    /** Pack items every topic needs, approved. */
    public const PACK = [ContentType::Notes, ContentType::KeyFormulas, ContentType::Flashcards, ContentType::Tips, ContentType::Traps, ContentType::ExaminerCard, ContentType::LessonScript];

    /** Rates HQ enters to turn build usage into rupees (blank until known). */
    public const RATE_KEYS = ['voice_per_million_chars', 'presenter_per_minute', 'render_per_hour'];

    /** @return list<int> */
    public function unitIds(): array
    {
        return array_map('intval', (array) AppSetting::get('gate1.units', []));
    }

    public function setUnits(array $ids): void
    {
        AppSetting::put('gate1.units', array_values(array_unique(array_map('intval', $ids))));
    }

    public function questionsPerLevel(): int
    {
        return (int) AppSetting::get('gate1.questions_per_level', 5);
    }

    public function rates(): array
    {
        return array_merge(array_fill_keys(self::RATE_KEYS, null), (array) AppSetting::get('gate1.rates', []));
    }

    /** Full readiness of one chapter. */
    public function chapter(Unit $unit): array
    {
        $unit->loadMissing('subject.exam');
        $topics = $unit->topics()->orderBy('position')->get();
        $target = $this->questionsPerLevel();
        $groupIds = $topics->pluck('topic_group_id')->filter()->unique();
        $items = ContentItem::query()->whereIn('topic_group_id', $groupIds)->get()->groupBy('topic_group_id');
        $scripts = $items->flatten()->filter(fn ($i) => $i->type === ContentType::LessonScript);
        $scenes = LessonScene::query()->whereIn('content_item_id', $scripts->pluck('id'))->get()->groupBy('content_item_id');
        $videos = LessonVideo::query()->whereIn('content_item_id', $scripts->pluck('id'))->get()->groupBy('content_item_id');
        $levels = Question::query()->whereIn('topic_id', $topics->pluck('id'))->where('status', ReviewStatus::Approved)
            ->selectRaw('topic_id, level, count(*) as n')->groupBy('topic_id', 'level')->get()->groupBy('topic_id');
        $modelIds = $scenes->flatten()->flatMap(fn (LessonScene $s) => $s->modelIds())->unique();
        $models = ModelAsset::query()->whereIn('id', $modelIds)->get(['id', 'status']);
        $rates = $this->rates();

        $rows = $topics->map(function (Topic $topic) use ($items, $scenes, $videos, $levels, $target) {
            $pack = collect($items->get($topic->topic_group_id, []));
            $script = $pack->first(fn ($i) => $i->type === ContentType::LessonScript);
            $sceneTotal = $script ? count($script->body['scenes'] ?? []) : 0;
            $topicScenes = $script ? collect($scenes->get($script->id, [])) : collect();
            $topicVideos = $script ? collect($videos->get($script->id, [])) : collect();
            $lesson = $topicVideos->firstWhere('kind', 'lesson');
            $traps = $topicVideos->where('kind', 'trap');
            $byLevel = collect(range(1, Levels::MAX))->mapWithKeys(fn ($l) => [$l => (int) (collect($levels->get($topic->id, []))->firstWhere('level', $l)?->n ?? 0)])->all();

            $checks = [
                'pack' => collect(self::PACK)->every(fn ($type) => $pack->contains(fn ($i) => $i->type === $type && $i->status === ReviewStatus::Approved)),
                'scenes' => $sceneTotal > 0 && $topicScenes->where('status', 'approved')->count() >= $sceneTotal,
                'video' => $lesson?->status === 'approved',
                'traps' => $traps->isNotEmpty(),
                'questions' => collect($byLevel)->every(fn ($n) => $n >= $target),
            ];

            return [
                'id' => $topic->id, 'title' => $topic->title, 'script_id' => $script?->id,
                'pack' => collect(self::PACK)->map(fn ($type) => [
                    'type' => $type->value, 'label' => $type->label(),
                    'status' => $pack->first(fn ($i) => $i->type === $type)?->status?->value ?? 'missing',
                ])->all(),
                'scenes' => ['approved' => $topicScenes->where('status', 'approved')->count(), 'total' => $sceneTotal],
                'video' => $lesson ? ['id' => $lesson->id, 'status' => $lesson->status, 'sample' => $lesson->sample, 'seconds' => (float) ($lesson->output['duration'] ?? 0)] : null,
                'traps' => $traps->count(),
                'levels' => $byLevel,
                'checks' => $checks,
                'complete' => ! in_array(false, $checks, true),
                'costs' => $topicVideos->map(fn ($v) => $v->costs['totals'] ?? [])->all(),
            ];
        });

        $totals = ['tts_characters' => 0, 'avatar_seconds' => 0, 'render_seconds' => 0];
        foreach ($rows as $row) {
            foreach ($row['costs'] as $c) {
                foreach ($totals as $k => $v) {
                    $totals[$k] += (float) ($c[$k] ?? 0);
                }
            }
        }
        $lessons = $rows->filter(fn ($r) => $r['video'])->count();
        $minutes = round($rows->sum(fn ($r) => $r['video']['seconds'] ?? 0) / 60, 1);
        $rupees = null;
        if (! in_array(null, $rates, true)) {
            $rupees = (int) round($totals['tts_characters'] / 1e6 * $rates['voice_per_million_chars']
                + $totals['avatar_seconds'] / 60 * $rates['presenter_per_minute']
                + $totals['render_seconds'] / 3600 * $rates['render_per_hour']);
        }

        return [
            'unit' => ['id' => $unit->id, 'title' => $unit->title, 'label' => $unit->label, 'subject' => $unit->subject?->name, 'exam' => $unit->subject?->exam?->code],
            'topics' => $rows->map(fn ($r) => collect($r)->except('costs')->all())->values()->all(),
            'summary' => [
                'topics' => $rows->count(), 'complete' => $rows->where('complete', true)->count(),
                'lessons' => $lessons, 'minutes' => $minutes,
                'models' => ['approved' => $models->where('status', 'approved')->count(), 'total' => $models->count()],
                'usage' => $totals, 'cost_rupees' => $rupees,
                'cost_per_lesson' => $rupees !== null && $lessons ? (int) round($rupees / $lessons) : null,
            ],
            'reviews' => $this->reviews($unit),
        ];
    }

    public function reviews(Unit $unit): array
    {
        $reviews = GateReview::query()->where('gate', self::GATE)->where('unit_id', $unit->id)->with('user:id,name,role')->get();

        return [
            'items' => $reviews->map(fn (GateReview $r) => [
                'id' => $r->id, 'user_id' => $r->user_id, 'judge' => $r->user?->name, 'scores' => $r->scores,
                'verdict' => $r->verdict, 'comment' => $r->comment, 'at' => $r->updated_at?->toDateTimeString(),
            ])->all(),
            'averages' => collect(array_keys(GateReview::CRITERIA))->mapWithKeys(
                fn ($k) => [$k => $reviews->isEmpty() ? null : round($reviews->avg(fn ($r) => $r->scores[$k] ?? 0), 1)]
            )->all(),
            'go' => $reviews->where('verdict', 'go')->count(),
            'fix' => $reviews->where('verdict', 'fix')->count(),
        ];
    }

    public function score(Unit $unit, User $user, array $data): GateReview
    {
        if (! in_array($unit->id, $this->unitIds(), true)) {
            throw ValidationException::withMessages(['unit' => 'This chapter is not part of Gate 1.']);
        }
        if ($data['verdict'] === 'fix' && blank($data['comment'] ?? null)) {
            throw ValidationException::withMessages(['comment' => 'Say what needs fixing.']);
        }

        return GateReview::updateOrCreate(
            ['gate' => self::GATE, 'unit_id' => $unit->id, 'user_id' => $user->id],
            ['scores' => collect(GateReview::CRITERIA)->keys()->mapWithKeys(fn ($k) => [$k => (int) $data['scores'][$k]])->all(), 'verdict' => $data['verdict'], 'comment' => $data['comment'] ?? null],
        );
    }

    /** HQ's final call for the gate. */
    public function decide(array $data, User $user): array
    {
        if (GateReview::query()->where('gate', self::GATE)->whereIn('unit_id', $this->unitIds())->doesntExist()) {
            throw ValidationException::withMessages(['verdict' => 'Wait for at least one scorecard.']);
        }
        $decision = ['verdict' => $data['verdict'], 'note' => $data['note'] ?? null, 'by' => $user->name, 'at' => now()->toDateTimeString()];
        AppSetting::put('gate1.decision', $decision);

        return $decision;
    }

    /** Units HQ can choose: every chapter, grouped for the picker. */
    public function choices(): Collection
    {
        return Unit::query()->with('subject.exam')->orderBy('subject_id')->orderBy('position')->get()
            ->map(fn (Unit $u) => ['id' => $u->id, 'label' => trim(($u->subject?->exam?->code ?? '').' · '.($u->subject?->name ?? '').' · '.($u->label ? $u->label.' ' : '').$u->title)]);
    }
}
