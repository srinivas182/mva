<?php

namespace App\Services\Studio;

use App\Enums\ContentType;
use App\Enums\PortalRole;
use App\Enums\ReviewStatus;
use App\Models\AppSetting;
use App\Models\ChapterMap;
use App\Models\ContentItem;
use App\Models\ContentReport;
use App\Models\ContentVersion;
use App\Models\LessonScene;
use App\Models\LessonVideo;
use App\Models\NcertRef;
use App\Models\Question;
use App\Models\StudioFeedback;
use App\Models\StudioRedraft;
use App\Models\StudioUpdate;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TopicVisual;
use App\Models\Unit;
use App\Models\User;
use App\Models\VideoNote;
use App\Services\Content\VideoSet;
use App\Support\Levels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Sprint 28A: the Content Studio (agreed with Srini, 1 Jan 2027). One organised place per subject:
 * class → unit/chapter cards → chapter → topic workspace, with a status for every asset of a topic.
 *
 * The Studio reads the same records the editors already use (topic-pack items, lesson scripts and
 * scenes, lesson videos, questions), so there is one source of truth. Each asset links to its editor.
 */
class Studio
{
    /** Display order; any other subject follows alphabetically. */
    public const SUBJECT_ORDER = ['Physics', 'Chemistry', 'Biology', 'Botany', 'Zoology', 'Mathematics', 'Maths'];

    /** Every asset a topic needs, in the order staff work through them. */
    public const ASSETS = [
        'script' => 'Lesson script',
        'video_set' => 'Video set',
        'scenes' => '3D scenes',
        'video_en' => 'Video (English)',
        'video_kn' => 'Video (Kannada)',
        'notes' => 'Notes',
        'key_formulas' => 'Key formulas',
        'flashcards' => 'Flashcards',
        'examiner_card' => 'Examiner card',
        'tips' => 'Tips',
        'traps' => 'Traps',
        'mind_map' => 'Mind map',
        'questions' => 'Questions',
    ];

    /** Student report reasons in plain words. */
    private const REASONS = ['wrong_answer' => 'Wrong answer', 'unclear' => 'Unclear', 'typo' => 'Typo', 'model_wrong' => '3D model looks wrong', 'other' => 'Other'];

    /** Pack items that map one-to-one to a content type. */
    private const ITEM_ASSETS = ['notes', 'key_formulas', 'flashcards', 'examiner_card', 'tips', 'traps', 'mind_map'];

    public static function slug(string $subject): string
    {
        return Str::slug($subject);
    }

    /** Approved questions each level needs before the topic counts as complete (HQ can change it). */
    public static function perLevel(): int
    {
        return max(1, (int) AppSetting::get('studio.per_level', 5));
    }

    /** Subject names the user may open, in display order. */
    public function subjectNames(User $user): array
    {
        $names = Subject::query()->distinct()->pluck('name')->filter(fn ($n) => $user->canReviewSubject($n))->values()->all();
        usort($names, function ($a, $b) {
            $ia = array_search($a, self::SUBJECT_ORDER, true);
            $ib = array_search($b, self::SUBJECT_ORDER, true);

            return [$ia === false ? 99 : $ia, $a] <=> [$ib === false ? 99 : $ib, $b];
        });

        return $names;
    }

    public function nameFromSlug(User $user, string $slug): ?string
    {
        return collect($this->subjectNames($user))->first(fn ($n) => self::slug($n) === $slug);
    }

    /** Subject cards for the Studio home. */
    public function overview(User $user, ?string $exam): array
    {
        $cards = [];
        foreach ($this->subjectNames($user) as $name) {
            $topics = $this->topicsFor($name, $exam);
            if ($exam && $topics->isEmpty()) {
                continue; // this exam has no such subject (NEET has no Maths)
            }
            $summary = $this->summaries($topics);
            $cards[] = [
                'name' => $name, 'slug' => self::slug($name),
                'chapters' => $topics->map(fn (Topic $t) => $this->chapterKey($t->unit))->unique()->count(),
                'topics' => $topics->count(),
                'progress' => $this->average($summary),
                'feedback' => array_sum(array_column($summary, 'feedback')),
                'attention' => count(array_filter($summary, fn ($s) => $s['feedback'] > 0 || $s['changes'] > 0 || $s['needs_update'] > 0)),
                'exams' => $topics->map(fn (Topic $t) => $t->unit->subject->exam->name)->unique()->values()->all(),
            ];
        }

        return $cards;
    }

    /** Chapter cards of one subject, grouped by class. */
    public function subject(string $name, ?string $exam): array
    {
        $topics = $this->topicsFor($name, $exam);
        $summary = $this->summaries($topics);
        $visual = TopicVisual::query()->whereIn('topic_id', $topics->pluck('id'))->pluck('review_score', 'topic_id');
        $classes = $this->classes($topics->pluck('unit')->unique('id'));

        $chapters = $topics->groupBy(fn (Topic $t) => $this->chapterKey($t->unit))->map(function (Collection $group) use ($summary, $visual, $classes) {
            $units = $group->pluck('unit')->unique('id')->sortBy(fn (Unit $u) => $u->subject->exam_id)->values();
            $primary = $units->first();
            // Topics shared between exams are counted once (they share lessons through the topic group).
            $distinct = $group->unique(fn (Topic $t) => $t->topic_group_id ?? 't'.$t->id);
            $rows = $distinct->map(fn (Topic $t) => $summary[$t->id]);

            return [
                'key' => $this->chapterKey($primary),
                'unit_id' => $primary->id,
                'label' => $primary->label,
                'title' => $primary->title,
                'section' => $primary->section,
                'class' => $units->map(fn (Unit $u) => $classes[$u->id] ?? null)->filter()->first(),
                'exams' => $units->map(fn (Unit $u) => ['unit_id' => $u->id, 'code' => $u->subject->exam->code, 'name' => $u->subject->exam->name])->values()->all(),
                'topics' => $distinct->count(),
                'progress' => $rows->count() ? (int) round($rows->avg('progress')) : 0,
                'feedback' => $rows->sum('feedback'),
                'changes' => $rows->sum('changes'),
                'needs_update' => $rows->sum('needs_update'),
                'missing_kannada' => $rows->filter(fn ($r) => $r['assets']['video_kn']['state'] !== 'approved')->count(),
                'low_visual' => $distinct->filter(fn (Topic $t) => isset($visual[$t->id]) && $visual[$t->id] < 9)->count(),
                'position' => $primary->position,
            ];
        })->sortBy([['position', 'asc'], ['title', 'asc']])->values();

        $groups = [];
        foreach ([11 => 'Class 11', 12 => 'Class 12', 0 => 'Class not set'] as $class => $label) {
            $in = $chapters->filter(fn ($c) => (int) ($c['class'] ?? 0) === $class)->values();
            if ($in->isNotEmpty()) {
                $groups[] = ['class' => $class ?: null, 'label' => $label, 'chapters' => $in->all()];
            }
        }

        return $groups;
    }

    /** A chapter: its topics with asset states, the same chapter in other exams, and open feedback. */
    public function chapter(Unit $unit): array
    {
        $unit->loadMissing('subject.exam');
        $siblingUnits = Unit::query()->with('subject.exam')->where('id', '!=', $unit->id)
            ->whereHas('subject', fn ($q) => $q->where('name', $unit->subject->name))->get()
            ->filter(fn (Unit $u) => $this->chapterKey($u) === $this->chapterKey($unit))->values();
        $all = Topic::query()->with('unit.subject.exam')->whereIn('unit_id', $siblingUnits->pluck('id')->push($unit->id))
            ->orderBy('position')->orderBy('id')->get()
            ->sortBy(fn (Topic $t) => [$t->unit_id === $unit->id ? 0 : 1, $t->position, $t->id])->values();
        // A topic shared by several exams (same topic group) is one row, tagged with every exam that uses it.
        $rows = $all->groupBy(fn (Topic $t) => $t->topic_group_id ? 'g'.$t->topic_group_id : 't'.$t->id)->map(function (Collection $same) {
            $first = $same->first();

            return ['topic' => $first, 'exams' => $same->map(fn (Topic $t) => $t->unit->subject->exam->name)->unique()->values()->all()];
        })->values();
        $topics = $rows->pluck('topic');
        $summary = $this->summaries($topics);
        $classMap = $this->classes($siblingUnits->concat([$unit]));

        return [
            'unit' => [
                'id' => $unit->id, 'label' => $unit->label, 'title' => $unit->title, 'section' => $unit->section,
                'class' => $classMap[$unit->id] ?? collect($classMap)->first(), 'class_set' => $unit->class_level !== null,
                'subject' => $unit->subject->name, 'subject_slug' => self::slug($unit->subject->name),
                'exam' => ['code' => $unit->subject->exam->code, 'name' => $unit->subject->exam->name],
            ],
            'siblings' => $siblingUnits->map(fn (Unit $u) => ['unit_id' => $u->id, 'code' => $u->subject->exam->code, 'name' => $u->subject->exam->name])->values()->all(),
            'topics' => $rows->map(fn ($r) => ['id' => $r['topic']->id, 'title' => $r['topic']->title, 'exams' => $r['exams']] + $summary[$r['topic']->id])->values()->all(),
            'progress' => $this->average($summary),
            'feedback' => $this->feedbackList($all),
            'history' => $this->history($all),
            'material' => [
                'concept_map' => ChapterMap::query()->where('unit_id', $unit->id)->latest('id')->value('status') ?? 'missing',
                'cheat_sheet_topics' => collect($summary)->filter(fn ($s) => in_array('approved', [$s['assets']['examiner_card']['state'], $s['assets']['traps']['state']], true))->count(),
                'recap_topics' => collect($summary)->filter(fn ($s) => $s['assets']['video_set']['state'] !== 'missing')->count(),
                'first_topic' => $topics->first()?->id,
            ],
        ];
    }

    /** One topic's workspace: every asset with its content, status, version and links. */
    public function topic(Topic $topic): array
    {
        $topic->loadMissing('unit.subject.exam');
        $summary = $this->summaries(collect([$topic]))[$topic->id];
        $items = $this->itemsFor(collect([$topic]))[$topic->id] ?? [];
        $detail = [];
        foreach (self::ITEM_ASSETS as $key) {
            $item = $items[$key] ?? null;
            $detail[$key] = $item ? ['id' => $item->id, 'type' => $item->type->value, 'body' => $item->body, 'status' => $item->status->value, 'version' => $item->version, 'updated_at' => $item->updated_at?->toDateTimeString()] : null;
        }
        $scripts = collect($items['scripts'] ?? [])->sortBy(fn (ContentItem $i) => VideoSet::order($i))->values();
        $detail['video_set'] = $scripts->map(fn (ContentItem $i) => [
            'id' => $i->id, 'chunk' => VideoSet::kindOf($i), 'label' => VideoSet::CHUNKS[VideoSet::kindOf($i)]['label'] ?? 'Lesson',
            'title' => $i->body['title'] ?? null, 'status' => $i->status->value, 'version' => $i->version, 'scenes' => count($i->body['scenes'] ?? []),
        ])->all();
        $detail['questions'] = Question::query()->where('topic_id', $topic->id)->where('status', '!=', ReviewStatus::Rejected)
            ->orderBy('level')->orderBy('id')->get(['id', 'level', 'stem', 'status', 'answer_type', 'version', 'flagged', 'paused'])
            ->map(fn (Question $q) => ['id' => $q->id, 'level' => $q->level, 'stem' => Str::limit(strip_tags((string) $q->stem), 160), 'status' => $q->status->value, 'answer_type' => $q->answer_type, 'version' => $q->version, 'paused' => $q->paused])->all();

        return [
            'topic' => [
                'id' => $topic->id, 'title' => $topic->title,
                'unit' => ['id' => $topic->unit->id, 'label' => $topic->unit->label, 'title' => $topic->unit->title],
                'subject' => $topic->unit->subject->name, 'subject_slug' => self::slug($topic->unit->subject->name),
                'exam' => $topic->unit->subject->exam->name,
                'top_level' => $this->topLevel($topic),
            ],
            'summary' => $summary,
            'detail' => $detail,
            'feedback' => $this->feedbackList(collect([$topic])),
            'history' => $this->history(collect([$topic])),
            'kannada' => $this->kannadaState($items),
            'redrafts' => StudioRedraft::query()->where('topic_id', $topic->id)->where('status', 'pending')->latest('id')->get(['id', 'asset', 'summary', 'created_at'])
                ->map(fn (StudioRedraft $r) => ['id' => $r->id, 'asset' => $r->asset, 'summary' => $r->summary, 'at' => $r->created_at?->toDateTimeString()])->all(),
            'staff' => User::query()->whereIn('role', [PortalRole::HqAdmin, PortalRole::SubjectExpert])->orderBy('name')->get(['id', 'name', 'role', 'expert_subjects'])->filter(fn (User $u) => $u->isHqAdmin() || $u->canReviewSubject($topic->unit->subject->name))
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values()->all(),
        ];
    }

    /** Sprint 28D: whether the topic's study material has a Kannada copy, and whether an expert checked it. */
    private function kannadaState(array $items): string
    {
        $study = collect(['notes', 'key_formulas', 'traps', 'tips', 'examiner_card', 'mind_map'])->map(fn ($k) => $items[$k] ?? null)->filter();
        $with = $study->filter(fn (ContentItem $i) => is_array($i->body['kn'] ?? null));
        if ($with->isEmpty()) {
            return 'none';
        }

        return $with->every(fn (ContentItem $i) => (bool) ($i->body['kn_checked'] ?? false)) && $with->count() === $study->count() ? 'checked' : 'unchecked';
    }

    /** Topics of a subject (optionally one exam), with unit, subject and exam loaded. */
    public function topicsFor(string $subject, ?string $exam): Collection
    {
        return Topic::query()->with('unit.subject.exam')
            ->whereHas('unit.subject', fn ($q) => $q->where('name', $subject)->when($exam, fn ($w) => $w->whereHas('exam', fn ($e) => $e->where('code', $exam))))
            ->orderBy('position')->orderBy('id')->get();
    }

    /** The same chapter in different exams shares a key, so "All exams" shows it once. */
    public function chapterKey(Unit $unit): string
    {
        $title = Str::of($unit->title)->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim();

        return $title.($unit->section ? '|'.Str::slug($unit->section) : '');
    }

    /** Class 11 or 12: set by HQ, else read from the NCERT book tagged on the chapter's questions. */
    public function classes(Collection $units): array
    {
        $out = [];
        $missing = [];
        foreach ($units as $u) {
            $u->class_level ? $out[$u->id] = (int) $u->class_level : $missing[] = $u->id;
        }
        if ($missing) {
            $refs = NcertRef::query()->where('linkable_type', (new Question)->getMorphClass())
                ->join('questions', 'questions.id', '=', 'ncert_refs.linkable_id')
                ->join('topics', 'topics.id', '=', 'questions.topic_id')
                ->whereIn('topics.unit_id', $missing)
                ->select('topics.unit_id', 'ncert_refs.book')->get();
            foreach ($refs->groupBy('unit_id') as $unitId => $rows) {
                $counts = $rows->countBy(fn ($r) => str_starts_with((string) $r->book, 'l') ? 12 : 11);
                $out[$unitId] = (int) $counts->sortDesc()->keys()->first();
            }
        }

        return $out;
    }

    public function topLevel(Topic $topic): int
    {
        return str_starts_with((string) $topic->unit->subject->exam->code, 'jee') ? Levels::JEE_TOP : Levels::NEET_TOP;
    }

    /**
     * Asset states for many topics at once: [topic_id => ['assets' => [...], 'progress', 'feedback', 'changes']].
     * States: missing, draft, in_progress (partly made), review, changes, approved.
     */
    public function summaries(Collection $topics): array
    {
        if ($topics->isEmpty()) {
            return [];
        }
        $ids = $topics->pluck('id');
        $items = $this->itemsFor($topics);
        $conceptIds = collect($items)->map(fn ($i) => $i['concept']?->id)->filter()->values();
        $allScriptIds = collect($items)->flatMap(fn ($i) => collect($i['scripts'] ?? [])->pluck('id'))->values();

        $scenes = LessonScene::query()->whereIn('content_item_id', $conceptIds)->get(['content_item_id', 'status', 'updated_at'])->groupBy('content_item_id');
        $videos = LessonVideo::query()->where('kind', 'lesson')->whereIn('content_item_id', $conceptIds)->orderBy('id')
            ->get(['id', 'content_item_id', 'language', 'status', 'version', 'built_at', 'updated_at'])
            ->groupBy(fn (LessonVideo $v) => $v->content_item_id.':'.($v->language ?: 'en'))->map->last();
        $questions = Question::query()->whereIn('topic_id', $ids)->where('status', '!=', ReviewStatus::Rejected)
            ->selectRaw('topic_id, level, status, count(*) as n')->groupBy('topic_id', 'level', 'status')->get()->groupBy('topic_id');
        $feedback = $this->feedbackCounts($topics, $items, $allScriptIds);
        $per = self::perLevel();
        $marks = StudioUpdate::query()->whereIn('topic_id', $ids)->selectRaw('topic_id, asset, max(created_at) as at, max(because) as because')
            ->groupBy('topic_id', 'asset')->get()->groupBy('topic_id');

        $out = [];
        foreach ($topics as $t) {
            $i = $items[$t->id] ?? [];
            $concept = $i['concept'] ?? null;
            $a = [];
            $a['script'] = $concept ? $this->itemState($concept, "/lessons/{$concept->id}") : $this->missing("/hq/topics/{$t->id}");
            $chunks = collect($i['scripts'] ?? []);
            $kinds = $chunks->map(fn ($c) => VideoSet::kindOf($c))->unique();
            $a['video_set'] = [
                'state' => $chunks->isEmpty() ? 'missing' : ($chunks->contains(fn ($c) => $c->status === ReviewStatus::ChangesRequested) ? 'changes'
                    : ($kinds->count() < count(VideoSet::CHUNKS) ? 'in_progress' : ($chunks->every(fn ($c) => $c->status === ReviewStatus::Approved) ? 'approved' : 'review'))),
                'note' => $kinds->count().' of '.count(VideoSet::CHUNKS).' parts', 'link' => "/hq/topics/{$t->id}",
            ];
            $sc = $concept ? ($scenes[$concept->id] ?? collect()) : collect();
            $approved = $sc->where('status', 'approved')->count();
            $a['scenes'] = [
                'state' => $sc->isEmpty() ? 'missing' : ($approved === $sc->count() ? 'approved' : ($sc->contains('status', 'changes_requested') ? 'changes' : ($sc->contains('status', 'in_review') ? 'review' : 'draft'))),
                'note' => $sc->isEmpty() ? null : "{$approved} of {$sc->count()} approved", 'link' => $concept ? "/lessons/{$concept->id}" : null,
            ];
            foreach (['en' => 'video_en', 'kn' => 'video_kn'] as $lang => $key) {
                $v = $concept ? ($videos["{$concept->id}:{$lang}"] ?? null) : null;
                $a[$key] = $v ? ['state' => $this->videoState($v->status), 'note' => 'v'.$v->version, 'link' => "/videos/{$v->id}", 'id' => $v->id]
                    : ['state' => 'missing', 'note' => null, 'link' => $concept ? "/lessons/{$concept->id}" : null];
            }
            foreach (self::ITEM_ASSETS as $key) {
                $a[$key] = isset($i[$key]) ? $this->itemState($i[$key], "/review/items/{$i[$key]->id}") : $this->missing($key === 'mind_map' ? null : "/hq/topics/{$t->id}");
            }
            $a['questions'] = $this->questionState($questions[$t->id] ?? collect(), $this->topLevel($t), $per, $t->id);

            // Sprint 28B: an asset built from something that changed later needs updating, until it is changed or rebuilt itself.
            $times = [
                'script' => $concept?->updated_at,
                'scenes' => $sc->max('updated_at'),
                'video_en' => $concept ? ($videos["{$concept->id}:en"]->built_at ?? $videos["{$concept->id}:en"]->updated_at ?? null) : null,
                'video_kn' => $concept ? ($videos["{$concept->id}:kn"]->built_at ?? $videos["{$concept->id}:kn"]->updated_at ?? null) : null,
            ];
            foreach (self::ITEM_ASSETS as $key) {
                $times[$key] = isset($i[$key]) ? $i[$key]->updated_at : null;
            }
            foreach ($marks[$t->id] ?? [] as $mark) {
                $key = $mark->asset;
                if (isset($a[$key]) && $a[$key]['state'] !== 'missing' && ($times[$key] ?? null) !== null
                    && Carbon::parse($times[$key])->lt(Carbon::parse($mark->at))) {
                    $a[$key]['state'] = 'needs_update';
                    $a[$key]['because'] = Ripple::LABELS[$mark->because] ?? $mark->because;
                }
            }

            $done = count(array_filter($a, fn ($x) => $x['state'] === 'approved'));
            $out[$t->id] = [
                'assets' => $a,
                'progress' => (int) round($done / count(self::ASSETS) * 100),
                'feedback' => $feedback[$t->id] ?? 0,
                'changes' => count(array_filter($a, fn ($x) => $x['state'] === 'changes')),
                'needs_update' => count(array_filter($a, fn ($x) => $x['state'] === 'needs_update')),
            ];
        }

        return $out;
    }

    /**
     * Topic-pack items per topic: the newest non-rejected item of each type (a topic's own item wins over the
     * shared topic-group item), the concept lesson script, and every lesson script chunk.
     */
    public function itemsFor(Collection $topics): array
    {
        $groupIds = $topics->pluck('topic_group_id')->filter()->unique();
        $rows = ContentItem::query()->where('status', '!=', ReviewStatus::Rejected)
            ->where(fn ($q) => $q->whereIn('topic_id', $topics->pluck('id'))->orWhere(fn ($w) => $w->whereNull('topic_id')->whereIn('topic_group_id', $groupIds)))
            ->orderBy('id')->get();
        $out = [];
        foreach ($topics as $t) {
            $mine = $rows->filter(fn (ContentItem $i) => $i->topic_id === $t->id || ($i->topic_id === null && $t->topic_group_id && $i->topic_group_id === $t->topic_group_id));
            $pick = fn (Collection $c) => $c->sortBy(fn (ContentItem $i) => [$i->topic_id === $t->id ? 1 : 0, $i->id])->last();
            $scripts = $mine->filter(fn (ContentItem $i) => $i->type === ContentType::LessonScript)->values();
            $entry = [
                'scripts' => $scripts->all(),
                'concept' => $pick($scripts->filter(fn (ContentItem $i) => VideoSet::kindOf($i) === 'concept')),
            ];
            foreach (self::ITEM_ASSETS as $key) {
                $found = $pick($mine->filter(fn (ContentItem $i) => $i->type->value === $key));
                if ($found) {
                    $entry[$key] = $found;
                }
            }
            $out[$t->id] = $entry;
        }

        return $out;
    }

    /** Open student reports, unresolved video notes and "changes requested" decisions, per topic. */
    private function feedbackCounts(Collection $topics, array $items, Collection $scriptIds): array
    {
        $byItem = [];
        foreach ($items as $topicId => $i) {
            foreach (array_merge($i['scripts'] ?? [], array_values(array_intersect_key($i, array_flip(self::ITEM_ASSETS)))) as $item) {
                $byItem[$item->id][] = $topicId;
            }
        }
        $counts = [];
        $add = function (int $topicId, int $n = 1) use (&$counts) {
            $counts[$topicId] = ($counts[$topicId] ?? 0) + $n;
        };
        $open = ContentReport::query()->where('content_reports.status', 'open');
        (clone $open)->where('content_reports.reportable_type', (new Question)->getMorphClass())
            ->join('questions', 'questions.id', '=', 'content_reports.reportable_id')->whereIn('questions.topic_id', $topics->pluck('id'))
            ->selectRaw('questions.topic_id, count(*) as n')->groupBy('questions.topic_id')->get()->each(fn ($r) => $add((int) $r->topic_id, (int) $r->n));
        (clone $open)->where('content_reports.reportable_type', (new ContentItem)->getMorphClass())->whereIn('content_reports.reportable_id', array_keys($byItem))
            ->get(['reportable_id'])->each(function ($r) use ($byItem, $add) {
                foreach ($byItem[$r->reportable_id] ?? [] as $t) {
                    $add($t);
                }
            });
        (clone $open)->where('content_reports.reportable_type', (new LessonScene)->getMorphClass())
            ->join('lesson_scenes', 'lesson_scenes.id', '=', 'content_reports.reportable_id')->whereIn('lesson_scenes.content_item_id', $scriptIds)
            ->get(['lesson_scenes.content_item_id'])->each(function ($r) use ($byItem, $add) {
                foreach ($byItem[$r->content_item_id] ?? [] as $t) {
                    $add($t);
                }
            });
        VideoNote::query()->whereNull('resolved_at')->join('lesson_videos', 'lesson_videos.id', '=', 'video_notes.lesson_video_id')
            ->whereIn('lesson_videos.content_item_id', $scriptIds)->get(['lesson_videos.content_item_id'])->each(function ($r) use ($byItem, $add) {
                foreach ($byItem[$r->content_item_id] ?? [] as $t) {
                    $add($t);
                }
            });
        StudioFeedback::query()->where('status', 'open')->whereIn('topic_id', $topics->pluck('id'))
            ->selectRaw('topic_id, count(*) as n')->groupBy('topic_id')->get()->each(fn ($r) => $add((int) $r->topic_id, (int) $r->n));

        return $counts;
    }

    /**
     * Sprint 28B: every saved version of a topic's pack items, lesson scripts and questions, newest first.
     * Earlier versions of items and questions can be brought back (as a new version).
     */
    public function history(Collection $topics, int $limit = 60): array
    {
        $items = $this->itemsFor($topics);
        $itemTopic = [];
        foreach ($items as $topicId => $i) {
            foreach (array_merge($i['scripts'] ?? [], array_values(array_intersect_key($i, array_flip(self::ITEM_ASSETS)))) as $item) {
                $itemTopic[$item->id] = [$topicId, $item];
            }
        }
        $questions = Question::query()->whereIn('topic_id', $topics->pluck('id'))->get(['id', 'topic_id', 'level', 'version'])->keyBy('id');
        $titles = $topics->pluck('title', 'id');
        $itemType = (new ContentItem)->getMorphClass();
        $questionType = (new Question)->getMorphClass();

        return ContentVersion::query()->with('user:id,name')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('versionable_type', $itemType)->whereIn('versionable_id', array_keys($itemTopic)))
                ->orWhere(fn ($w) => $w->where('versionable_type', $questionType)->whereIn('versionable_id', $questions->keys())))
            ->latest('id')->limit($limit)->get()
            ->map(function (ContentVersion $v) use ($itemTopic, $questions, $titles, $itemType) {
                if ($v->versionable_type === $itemType) {
                    [$topicId, $item] = $itemTopic[$v->versionable_id];
                    $asset = Ripple::assetOf($item) ?? 'video_set';
                    $what = $item->type->label();
                    $current = $item->version;
                } else {
                    $q = $questions[$v->versionable_id];
                    [$topicId, $asset, $what, $current] = [$q->topic_id, 'questions', "Question L{$q->level} #{$q->id}", $q->version];
                }

                return [
                    'id' => $v->id, 'topic_id' => $topicId, 'topic' => $titles[$topicId] ?? '', 'asset' => $asset, 'what' => $what,
                    'version' => $v->version, 'note' => $v->note, 'by' => $v->user?->name ?? 'AI', 'at' => $v->created_at?->toDateTimeString(),
                    'current' => $v->version === $current,
                ];
            })->values()->all();
    }

    /** Readable list of open feedback for a chapter or topic (newest first). */
    public function feedbackList(Collection $topics): array
    {
        $items = $this->itemsFor($topics);
        $titles = $topics->pluck('title', 'id');
        $list = [];
        $byItem = [];
        foreach ($items as $topicId => $i) {
            foreach (array_merge($i['scripts'] ?? [], array_values(array_intersect_key($i, array_flip(self::ITEM_ASSETS)))) as $item) {
                $byItem[$item->id] = [$topicId, $item];
            }
        }
        $reports = ContentReport::query()->where('status', 'open')->latest('id')->limit(200)->get();
        foreach ($reports as $r) {
            $where = null;
            if ($r->reportable_type === (new Question)->getMorphClass()) {
                $q = Question::query()->find($r->reportable_id, ['id', 'topic_id', 'level']);
                if ($q && isset($titles[$q->topic_id])) {
                    $where = [$q->topic_id, 'questions', "Question L{$q->level} #{$q->id}", "/review/questions/{$q->id}"];
                }
            } elseif ($r->reportable_type === (new ContentItem)->getMorphClass() && isset($byItem[$r->reportable_id])) {
                [$t, $item] = $byItem[$r->reportable_id];
                $where = [$t, $item->type->value, $item->type->label(), "/review/items/{$item->id}"];
            } elseif ($r->reportable_type === (new LessonScene)->getMorphClass()) {
                $s = LessonScene::query()->find($r->reportable_id, ['id', 'content_item_id', 'scene_index']);
                if ($s && isset($byItem[$s->content_item_id])) {
                    $where = [$byItem[$s->content_item_id][0], 'scenes', 'Scene '.($s->scene_index + 1), "/lessons/{$s->content_item_id}/scenes/{$s->scene_index}"];
                }
            }
            if ($where) {
                $list[] = ['kind' => 'report', 'id' => $r->id, 'source' => 'Student report', 'topic_id' => $where[0], 'target_id' => $r->reportable_id, 'topic' => $titles[$where[0]], 'asset' => $where[1], 'where' => $where[2],
                    'text' => trim((self::REASONS[$r->reason] ?? Str::headline((string) $r->reason)).($r->note ? ': '.$r->note : '')), 'link' => $where[3], 'at' => $r->created_at?->toDateTimeString()];
            }
        }
        $scriptTopic = collect($byItem)->filter(fn ($v) => $v[1]->type === ContentType::LessonScript)->map(fn ($v) => $v[0]);
        VideoNote::query()->whereNull('resolved_at')->with('video:id,content_item_id,language')->latest('id')->limit(200)->get()
            ->each(function (VideoNote $n) use (&$list, $scriptTopic, $titles) {
                $t = $scriptTopic[$n->video?->content_item_id] ?? null;
                if ($t) {
                    $list[] = ['kind' => 'note', 'id' => $n->id, 'source' => 'Expert note', 'topic_id' => $t, 'target_id' => null, 'topic' => $titles[$t], 'asset' => ($n->video->language ?? 'en') === 'kn' ? 'video_kn' : 'video_en',
                        'where' => 'Video at '.gmdate('i:s', (int) $n->at_seconds), 'text' => $n->note, 'link' => "/videos/{$n->lesson_video_id}", 'at' => $n->created_at?->toDateTimeString()];
                }
            });
        StudioFeedback::query()->where('status', 'open')->whereIn('topic_id', $topics->pluck('id'))->with(['user:id,name', 'assignee:id,name'])->latest('id')->get()
            ->each(function (StudioFeedback $f) use (&$list, $titles) {
                $list[] = ['kind' => 'staff', 'id' => $f->id, 'source' => $f->user?->name ?? 'Staff', 'topic_id' => $f->topic_id, 'topic' => $titles[$f->topic_id] ?? '',
                    'asset' => $f->asset, 'where' => $f->anchor ?: (self::ASSETS[$f->asset] ?? $f->asset), 'text' => $f->text, 'target_id' => $f->target_id,
                    'link' => "/studio/topics/{$f->topic_id}?asset={$f->asset}", 'at' => $f->created_at?->toDateTimeString(),
                    'assignee' => $f->assignee?->name, 'due_on' => $f->due_on?->toDateString()];
            });
        usort($list, fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));

        return $list;
    }

    private function itemState(ContentItem $item, string $link): array
    {
        $state = match ($item->status) {
            ReviewStatus::Approved => 'approved',
            ReviewStatus::ChangesRequested => 'changes',
            ReviewStatus::InReview => 'review',
            default => 'draft',
        };

        return ['state' => $state, 'note' => 'v'.$item->version, 'link' => $link, 'id' => $item->id];
    }

    private function missing(?string $link): array
    {
        return ['state' => 'missing', 'note' => null, 'link' => $link];
    }

    private function videoState(string $status): string
    {
        return match ($status) {
            'approved' => 'approved',
            'changes_requested' => 'changes',
            'in_review' => 'review',
            default => 'draft',
        };
    }

    /** Questions: complete when every level up to the exam's top has enough approved (or live) questions. */
    private function questionState(Collection $rows, int $top, int $per, int $topicId): array
    {
        $levels = [];
        for ($l = 1; $l <= Levels::MAX; $l++) {
            $at = $rows->where('level', $l);
            $levels[$l] = [
                'approved' => (int) $at->filter(fn ($r) => $r->status === ReviewStatus::Approved)->sum('n'),
                'waiting' => (int) $at->filter(fn ($r) => in_array($r->status, [ReviewStatus::InReview, ReviewStatus::ChangesRequested, ReviewStatus::Contributed], true))->sum('n'),
            ];
        }
        $full = collect(range(1, $top))->filter(fn ($l) => $levels[$l]['approved'] >= $per)->count();
        $total = array_sum(array_map(fn ($x) => $x['approved'] + $x['waiting'], $levels));
        $changes = $rows->contains(fn ($r) => $r->status === ReviewStatus::ChangesRequested);

        return [
            'state' => $total === 0 ? 'missing' : ($full === $top ? 'approved' : ($changes ? 'changes' : 'in_progress')),
            'note' => "{$full} of {$top} levels full", 'link' => "/hq/topics/{$topicId}", 'levels' => $levels, 'top' => $top, 'per_level' => $per,
        ];
    }

    private function average(array $summary): int
    {
        return $summary ? (int) round(array_sum(array_column($summary, 'progress')) / count($summary)) : 0;
    }
}
