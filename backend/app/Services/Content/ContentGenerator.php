<?php

namespace App\Services\Content;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Jobs\GenerateTopicContent;
use App\Models\ContentItem;
use App\Models\GenerationRun;
use App\Models\Pattern;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use App\Services\AiMediaClient;
use App\Support\TextFingerprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Generates a topic's content: the examiner's question patterns, the topic pack (shared by
 * every linked exam) and questions for every pattern at every level L1–L5.
 * Everything lands in the review queue; nothing is approved automatically.
 */
class ContentGenerator
{
    public const DEFAULT_LEVELS = [1, 2, 3, 4, 5, 6, 7]; // Sprint 19F: seven levels

    public function __construct(
        private readonly AiMediaClient $ai,
        private readonly QuestionChecker $checker,
    ) {}

    /** @param array{levels?: list<int>, per_level?: int, include_pack?: bool, refresh_patterns?: bool} $options */
    public function start(Topic $topic, ?User $user, array $options = []): GenerationRun
    {
        $options = [
            'levels' => array_values(array_intersect($options['levels'] ?? self::DEFAULT_LEVELS, self::DEFAULT_LEVELS)) ?: self::DEFAULT_LEVELS,
            'per_level' => max(1, min(5, (int) ($options['per_level'] ?? 2))),
            'include_pack' => (bool) ($options['include_pack'] ?? true),
            'refresh_patterns' => (bool) ($options['refresh_patterns'] ?? false),
            'video_set' => (bool) ($options['video_set'] ?? false), // Sprint 18B
            'studio_run_id' => isset($options['studio_run_id']) ? (int) $options['studio_run_id'] : null, // Sprint 28C
            'questions' => (bool) ($options['questions'] ?? true), // Sprint 28C: a run can skip questions a topic already has
        ];
        $run = GenerationRun::create([
            'topic_id' => $topic->id, 'status' => 'queued', 'options' => $options, 'requested_by' => $user?->id,
            'provider' => $this->ai->status()['provider'] ?? null,
        ]);
        GenerateTopicContent::dispatch($run);

        return $run;
    }

    /** Creates patterns from the AI service unless the topic already has them. */
    public function ensurePatterns(Topic $topic, bool $refresh = false): int
    {
        if (! $refresh && $topic->patterns()->where('is_active', true)->exists()) {
            return 0;
        }
        $past = $topic->pastQuestions()->with('paper')->limit(40)->get()
            ->map(fn ($q) => ['text' => $q->stem, 'year' => $q->paper?->year, 'pattern' => $q->pattern_name])->all();
        $patterns = $this->ai->patterns($topic->aiContext(), $past)['patterns'];
        $created = 0;
        foreach ($patterns as $p) {
            $pattern = Pattern::firstOrNew(['topic_id' => $topic->id, 'code' => Str::limit($p['code'], 60, '')]);
            if (! $pattern->exists) {
                $created++;
            }
            $pattern->fill([
                'name' => $p['name'], 'description' => $p['description'], 'example_stem' => $p['example_stem'] ?? null,
                'seen_in_past_papers' => (bool) ($p['seen_in_past_papers'] ?? false), 'source' => 'ai', 'is_active' => true,
            ])->save();
        }
        PatternStats::refreshForTopic($topic);

        return $created;
    }

    /** Generates the topic pack once per topic group (skipped if the group already has a live pack). */
    public function generatePack(Topic $topic, GenerationRun $run): int
    {
        $topic->loadMissing('group');
        $hasPack = ContentItem::query()->where('topic_group_id', $topic->topic_group_id)
            ->where('status', '!=', ReviewStatus::Rejected)->exists();
        if ($hasPack || ! $topic->topic_group_id) {
            return 0;
        }
        $pack = $this->ai->topicPack($topic->aiContext(), $topic->patterns()->pluck('name')->all());
        $items = [
            ContentType::Notes->value => ['markdown' => $pack['notes_markdown']],
            ContentType::KeyFormulas->value => ['items' => $pack['key_formulas'] ?? []],
            ContentType::Flashcards->value => ['cards' => $pack['flashcards']],
            ContentType::Tips->value => ['items' => $pack['tips'] ?? []],
            ContentType::Traps->value => ['items' => $pack['traps'] ?? []],
            ContentType::ExaminerCard->value => $pack['examiner_card'],
            ContentType::LessonScript->value => ['scenes' => $pack['lesson_script']],
        ];
        $created = 0;
        foreach ($items as $type => $body) {
            if ($body === ['items' => []]) {
                continue;
            }
            $item = ContentItem::create([
                'topic_group_id' => $topic->topic_group_id, 'topic_id' => $topic->id, 'type' => $type, 'body' => $body,
                'status' => ReviewStatus::InReview, 'provider' => $run->provider, 'generation_run_id' => $run->id,
            ]);
            $item->recordVersion(null, 'Generated');
            $this->checkItem($item);
            $created++;
        }
        $run->increment('items_created', $created);

        return $created;
    }

    /** Reading-level advice for text-heavy pack items (never a failure). */
    public function checkItem(ContentItem $item): void
    {
        if (! in_array($item->type, [ContentType::Notes, ContentType::LessonScript, ContentType::Traps], true)) {
            return;
        }
        try {
            $r = $this->ai->readability($item->plainText());
            $item->forceFill(['checks' => ['readability' => ['passed' => true, 'advisory' => true, 'tips' => $r['issues'], 'reading_ease' => $r['flesch_reading_ease']]]])->saveQuietly();
        } catch (\Throwable) {
            // advice only — nothing to record if the service is unavailable
        }
    }

    /** Generates and checks questions for one pattern at one level. Returns the number stored. */
    public function generateQuestions(Pattern $pattern, int $level, int $count, ?GenerationRun $run = null): int
    {
        $topic = $pattern->topic;
        $avoid = $topic->questions()->where('pattern_id', $pattern->id)->latest('id')->limit(30)->pluck('stem')->all();
        $generated = $this->ai->questions($topic->aiContext(), $pattern->toAi(), $level, $count, $avoid)['questions'];

        $stored = 0;
        foreach ($generated as $q) {
            $question = DB::transaction(function () use ($q, $topic, $pattern, $level, $run) {
                $question = Question::create([
                    'topic_id' => $topic->id, 'pattern_id' => $pattern->id, 'level' => $level,
                    'answer_type' => $q['answer_type'] ?? 'single', 'stem' => $q['stem'],
                    'options' => $q['options'] ?? [], 'lists' => $q['lists'] ?? null, 'numerical_answer' => $q['numerical_answer'] ?? null,
                    'tolerance' => $q['tolerance'] ?? null, 'hints' => $q['hints'], 'solution_steps' => $q['solution_steps'],
                    'concept' => Str::limit((string) ($q['concept'] ?? ''), 250, ''), 'estimated_seconds' => (int) ($q['estimated_seconds'] ?? 90),
                    'status' => ReviewStatus::InReview, 'provider' => $run?->provider, 'generation_run_id' => $run?->id,
                    'fingerprint' => TextFingerprint::hash($q['stem']),
                ]);
                $question->recordVersion(null, 'Generated');

                return $question;
            });
            $this->checker->run($question);
            $stored++;
        }

        return $stored;
    }

    /** Pattern × level grid of question counts for a topic (coverage view). */
    public static function coverage(Topic $topic): array
    {
        $counts = Question::query()->where('topic_id', $topic->id)->where('status', '!=', ReviewStatus::Rejected)
            ->selectRaw('pattern_id, level, status, count(*) as n')->groupBy('pattern_id', 'level', 'status')->get();
        $grid = [];
        foreach ($counts as $row) {
            $status = $row->status instanceof ReviewStatus ? $row->status->value : $row->status;
            $key = $status === ReviewStatus::Approved->value ? 'approved' : 'in_review';
            $grid[$row->pattern_id][$row->level][$key] = ($grid[$row->pattern_id][$row->level][$key] ?? 0) + (int) $row->n;
        }

        return $grid;
    }
}
