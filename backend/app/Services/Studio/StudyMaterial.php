<?php

namespace App\Services\Studio;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\ContentItem;
use App\Models\PastQuestion;
use App\Models\Question;
use App\Models\Topic;
use App\Models\Unit;
use App\Models\User;
use App\Services\AiMediaClient;
use App\Services\Content\Publishing;
use App\Services\Content\ReviewService;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Sprint 28D: study material students can print or read on a phone (agreed with Srini, 1 Jan 2027).
 *
 * - A mind map per topic, built from the topic's own pack (notes headings, formulas, what gets asked, traps,
 *   tips), so it always matches the notes and costs nothing. Each branch opens the matching lesson part or
 *   practice level in the app. Staff can edit it or redraft it with AI like any other asset.
 * - A chapter mind map (topics and their key ideas), a one-page cheat sheet per chapter, and a booklet with
 *   contents, the chapter map, the cheat sheet and every topic's notes with worked examples.
 * - Kannada: a Kannada copy of each study item is kept in the item (body.kn), drafted with AI and shown with a
 *   note until an expert checks it. Print views are HTML, so the browser shapes Kannada correctly when printing.
 */
class StudyMaterial
{
    public const STUDY_TYPES = [ContentType::Notes, ContentType::KeyFormulas, ContentType::Traps, ContentType::Tips, ContentType::ExaminerCard, ContentType::MindMap];

    /** Keys that are bookkeeping, not words to translate. */
    private const KEEP = ['sample', 'kn', 'kn_checked', 'key', 'link', 'kind', 'chunk', 'level', 'color'];

    public function __construct(private readonly Studio $studio, private readonly ReviewService $review, private readonly AiMediaClient $ai) {}

    /** Newest live item of each study type for a topic (what students see). */
    public function live(Topic $topic): Collection
    {
        return Publishing::items(ContentItem::query()->whereIn('type', self::STUDY_TYPES))
            ->where(fn ($q) => $q->where('topic_id', $topic->id)->orWhere(fn ($w) => $w->whereNull('topic_id')->where('topic_group_id', $topic->topic_group_id)))
            ->orderByDesc('id')->get()->unique(fn (ContentItem $i) => $i->type->value)->keyBy(fn (ContentItem $i) => $i->type->value);
    }

    /** The body in the chosen language (Kannada falls back to English where no Kannada copy exists yet). */
    public static function localised(?array $body, string $lang): ?array
    {
        if ($body === null) {
            return null;
        }

        return $lang === 'kn' && is_array($body['kn'] ?? null) ? $body['kn'] + ['sample' => $body['sample'] ?? false] : Arr::except($body, ['kn', 'kn_checked']);
    }

    /** A mind map built from the topic's pack items (any status but rejected, so staff can make it before approval). */
    public function build(Topic $topic): array
    {
        $items = $this->studio->itemsFor(collect([$topic]))[$topic->id] ?? [];
        $body = fn (string $k) => isset($items[$k]) ? (array) $items[$k]->body : null;
        $branches = [];
        $ideas = $this->headings((string) ($body('notes')['markdown'] ?? ''));
        if ($ideas) {
            $branches[] = ['key' => 'ideas', 'label' => 'Key ideas', 'children' => $ideas, 'link' => ['kind' => 'lesson', 'chunk' => 'concept']];
        }
        if ($f = array_values($body('key_formulas')['items'] ?? [])) {
            $branches[] = ['key' => 'formulas', 'label' => 'Formulas', 'children' => array_map(fn ($x) => ['label' => (string) $x], array_slice($f, 0, 8)), 'link' => ['kind' => 'practice', 'level' => 2]];
        }
        if ($a = array_values($body('examiner_card')['what_gets_asked'] ?? [])) {
            $branches[] = ['key' => 'asked', 'label' => 'What gets asked', 'children' => array_map(fn ($x) => ['label' => (string) $x], array_slice($a, 0, 6)), 'link' => ['kind' => 'practice', 'level' => 3]];
        }
        if ($t = array_values($body('traps')['items'] ?? [])) {
            $branches[] = ['key' => 'traps', 'label' => 'Traps', 'children' => array_map(fn ($x) => ['label' => is_array($x) ? (string) ($x['trap'] ?? '') : (string) $x, 'note' => is_array($x) ? ($x['how_to_avoid'] ?? null) : null], array_slice($t, 0, 6)), 'link' => ['kind' => 'lesson', 'chunk' => 'traps']];
        }
        $tips = array_merge(array_values($body('tips')['items'] ?? []), array_values($body('examiner_card')['time_savers'] ?? []));
        if ($tips) {
            $branches[] = ['key' => 'tips', 'label' => 'Tips and time savers', 'children' => array_map(fn ($x) => ['label' => (string) $x], array_slice($tips, 0, 6)), 'link' => ['kind' => 'lesson', 'chunk' => 'tricks']];
        }

        return ['center' => $topic->title, 'branches' => $branches];
    }

    /** "## Heading" lines of the notes, each with up to three of its bullet points. */
    private function headings(string $markdown): array
    {
        $out = [];
        $current = null;
        foreach (preg_split('/\R/', $markdown) as $line) {
            if (preg_match('/^#{1,4}\s+(.+)$/', trim($line), $m)) {
                $out[] = ['label' => trim(str_replace('**', '', $m[1])), 'points' => []];
                $current = array_key_last($out);
            } elseif ($current !== null && preg_match('/^\s*[-*]\s+(.+)$/', $line, $m) && count($out[$current]['points']) < 3) {
                $out[$current]['points'][] = trim(str_replace('**', '', $m[1]));
            }
        }

        return array_slice($out, 0, 8);
    }

    /** Makes (or remakes, as a new version) the topic's mind map from its pack. */
    public function makeMindMap(User $user, Topic $topic): ContentItem
    {
        $map = $this->build($topic);
        if ($map['branches'] === []) {
            throw ValidationException::withMessages(['mind_map' => 'Make the topic pack first: the mind map is built from its notes, formulas, examiner card, traps and tips.']);
        }
        $existing = ContentItem::query()->where('type', ContentType::MindMap)->where('status', '!=', ReviewStatus::Rejected)
            ->where(fn ($q) => $q->where('topic_id', $topic->id)->orWhere(fn ($w) => $w->whereNull('topic_id')->where('topic_group_id', $topic->topic_group_id)))
            ->latest('id')->first();
        if ($existing) {
            $this->review->edit($user, $existing, ['body' => $map], 'Remade from the topic pack');

            return $existing->fresh();
        }
        $item = ContentItem::query()->create(['topic_group_id' => $topic->topic_group_id, 'topic_id' => $topic->id, 'type' => ContentType::MindMap, 'status' => ReviewStatus::InReview, 'body' => $map]);
        $item->recordVersion($user, 'Made from the topic pack');

        return $item;
    }

    /** After a topic pack is generated: make the mind map too, if the topic has none (free, built from the pack). */
    public function ensureMindMap(Topic $topic): ?ContentItem
    {
        $exists = ContentItem::query()->where('type', ContentType::MindMap)->where('status', '!=', ReviewStatus::Rejected)
            ->where(fn ($q) => $q->where('topic_id', $topic->id)->orWhere(fn ($w) => $w->whereNull('topic_id')->where('topic_group_id', $topic->topic_group_id)))->exists();
        $map = $this->build($topic);
        if ($exists || $map['branches'] === []) {
            return null;
        }
        $item = ContentItem::query()->create(['topic_group_id' => $topic->topic_group_id, 'topic_id' => $topic->id, 'type' => ContentType::MindMap, 'status' => ReviewStatus::InReview, 'body' => $map]);
        $item->recordVersion(null, 'Made from the topic pack');

        return $item;
    }

    /** Chapter mind map: the chapter in the centre, each topic a branch with its key ideas. */
    public function chapterMap(Unit $unit, string $lang = 'en'): array
    {
        $branches = [];
        foreach ($unit->topics()->orderBy('position')->orderBy('id')->get() as $topic) {
            $live = $this->live($topic);
            $map = self::localised($live->get('mind_map')?->body, $lang) ?? $this->build($topic);
            $ideas = collect($map['branches'] ?? [])->firstWhere('key', 'ideas')['children'] ?? collect($map['branches'] ?? [])->first()['children'] ?? [];
            $branches[] = ['key' => 't'.$topic->id, 'label' => $topic->title, 'children' => array_map(fn ($c) => ['label' => $c['label']], array_slice($ideas, 0, 4)), 'link' => ['kind' => 'topic', 'topic_id' => $topic->id]];
        }

        return ['center' => $unit->title, 'branches' => $branches];
    }

    /** One page per chapter: every formula, what gets asked, the top traps and time savers, and past-paper weight. */
    public function cheatSheet(Unit $unit, string $lang = 'en'): array
    {
        $topics = $unit->topics()->orderBy('position')->orderBy('id')->get();
        $asked = PastQuestion::query()->whereIn('topic_id', $topics->pluck('id'))->selectRaw('topic_id, count(*) as n')->groupBy('topic_id')->pluck('n', 'topic_id');
        $rows = [];
        foreach ($topics as $t) {
            $live = $this->live($t);
            $b = fn (string $k) => self::localised($live->get($k)?->body, $lang);
            $row = [
                'topic' => $t->title,
                'formulas' => array_values($b('key_formulas')['items'] ?? []),
                'asked' => array_slice(array_values($b('examiner_card')['what_gets_asked'] ?? []), 0, 2),
                'traps' => array_map(fn ($x) => is_array($x) ? ['trap' => $x['trap'] ?? '', 'avoid' => $x['how_to_avoid'] ?? null] : ['trap' => (string) $x, 'avoid' => null], array_slice(array_values($b('traps')['items'] ?? []), 0, 2)),
                'savers' => array_slice(array_values($b('examiner_card')['time_savers'] ?? []), 0, 2),
                'past' => (int) ($asked[$t->id] ?? 0),
            ];
            if ($row['formulas'] || $row['asked'] || $row['traps'] || $row['savers']) {
                $rows[] = $row;
            }
        }

        return ['chapter' => $unit->title, 'rows' => $rows, 'past_total' => (int) $asked->sum()];
    }

    /** Everything for one topic's study notes, in one language. */
    public function topicNotes(Topic $topic, string $lang = 'en'): ?array
    {
        $live = $this->live($topic);
        $b = fn (string $k) => self::localised($live->get($k)?->body, $lang);
        if (! $b('notes')) {
            return null;
        }
        $examples = Publishing::questions(Question::query()->where('topic_id', $topic->id)->whereIn('level', [2, 3])->whereNotNull('solution_steps'))
            ->orderBy('level')->orderBy('id')->limit(2)->get(['id', 'level', 'stem', 'options', 'numerical_answer', 'solution_steps', 'translations'])
            ->map(function (Question $q) use ($lang) {
                $kn = $lang === 'kn' ? ($q->translations['kn'] ?? null) : null;
                $right = collect($q->options ?? [])->firstWhere('is_correct', true);

                return [
                    'stem' => (string) ($kn['stem'] ?? $q->stem),
                    'answer' => $right ? ($right['label'].'. '.$right['text']) : ($q->numerical_answer !== null ? (string) $q->numerical_answer : null),
                    'steps' => array_values($kn['solution_steps'] ?? $q->solution_steps ?? []),
                ];
            })->all();

        return [
            'title' => $topic->title,
            'notes_html' => Str::markdown((string) ($b('notes')['markdown'] ?? ''), ['html_input' => 'strip', 'allow_unsafe_links' => false]),
            'formulas' => array_values($b('key_formulas')['items'] ?? []),
            'examiner' => $b('examiner_card'),
            'traps' => array_values($b('traps')['items'] ?? []),
            'tips' => array_values($b('tips')['items'] ?? []),
            'mind_map' => $b('mind_map') ?? $this->build($topic),
            'examples' => $examples,
            'sample' => (bool) ($live->get('notes')?->body['sample'] ?? false),
            'kannada_missing' => $lang === 'kn' && ! is_array($live->get('notes')?->body['kn'] ?? null),
            'kannada_unchecked' => $lang === 'kn' && is_array($live->get('notes')?->body['kn'] ?? null) && ! ($live->get('notes')?->body['kn_checked'] ?? false),
        ];
    }

    /** The chapter booklet: contents, chapter map, cheat sheet and every topic's notes. */
    public function booklet(Unit $unit, string $lang = 'en'): array
    {
        $unit->loadMissing('subject');
        $topics = $unit->topics()->orderBy('position')->orderBy('id')->get()->each(fn (Topic $t) => $t->setRelation('unit', $unit));

        return [
            'chapter' => $unit->title, 'label' => $unit->label, 'subject' => $unit->subject->name,
            'map' => $this->chapterMap($unit, $lang), 'cheat' => $this->cheatSheet($unit, $lang),
            'topics' => $topics->map(fn (Topic $t) => $this->topicNotes($t, $lang))->filter()->values()->all(),
        ];
    }

    /**
     * Drafts a Kannada copy of the topic's study items with AI (body.kn). English stays as it is; the Kannada
     * copy shows "not checked yet" until an expert ticks it. Returns how many items got a Kannada copy.
     */
    public function makeKannada(User $user, Topic $topic): int
    {
        $items = collect($this->studio->itemsFor(collect([$topic]))[$topic->id] ?? [])
            ->only(['notes', 'key_formulas', 'traps', 'tips', 'examiner_card'])
            ->push(ContentItem::query()->where('type', ContentType::MindMap)->where('status', '!=', ReviewStatus::Rejected)
                ->where(fn ($q) => $q->where('topic_id', $topic->id)->orWhere(fn ($w) => $w->whereNull('topic_id')->where('topic_group_id', $topic->topic_group_id)))->latest('id')->first())
            ->filter();
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['kannada' => 'Make the topic pack first.']);
        }
        $done = 0;
        foreach ($items as $item) {
            $english = Arr::except((array) $item->body, ['kn', 'kn_checked', 'sample']);
            $texts = [];
            foreach (Arr::dot($english) as $path => $value) {
                if (is_string($value) && trim($value) !== '' && ! in_array(Str::afterLast($path, '.'), self::KEEP, true)) {
                    $texts[$path] = $value;
                }
            }
            if ($texts === []) {
                continue;
            }
            try {
                $out = [];
                foreach (array_chunk($texts, 40, true) as $batch) {
                    $out += (array) ($this->ai->translate('kn', $item->type === ContentType::MindMap ? 'tip' : 'lesson', $batch)['texts'] ?? []);
                }
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['kannada' => preg_replace('/^AI service \S+ failed \(\d+\): /', '', $e->getMessage())]);
            }
            $kn = $english;
            foreach ($texts as $path => $value) {
                Arr::set($kn, $path, (string) ($out[$path] ?? $value)); // a line the translator could not keep safely stays in English
            }
            $body = (array) $item->body;
            $body['kn'] = $kn;
            $body['kn_checked'] = false;
            // Saved quietly: adding a language is not a content change, so nothing built from it needs updating.
            $item->forceFill(['body' => $body, 'version' => $item->version + 1])->saveQuietly();
            $item->recordVersion($user, 'Kannada copy drafted with AI');
            $done++;
        }

        return $done;
    }

    /** An expert confirms the Kannada copy of the topic's study items. */
    public function checkKannada(User $user, Topic $topic): int
    {
        $topic->loadMissing('unit.subject');
        abort_unless($user->canReviewSubject($topic->unit->subject->name), 403);
        $n = 0;
        foreach (ContentItem::query()->whereIn('type', self::STUDY_TYPES)->where('status', '!=', ReviewStatus::Rejected)
            ->where(fn ($q) => $q->where('topic_id', $topic->id)->orWhere(fn ($w) => $w->whereNull('topic_id')->where('topic_group_id', $topic->topic_group_id)))->get() as $item) {
            if (is_array($item->body['kn'] ?? null) && ! ($item->body['kn_checked'] ?? false)) {
                $item->forceFill(['body' => ['kn_checked' => true] + (array) $item->body, 'version' => $item->version + 1])->saveQuietly();
                $item->recordVersion($user, 'Kannada copy checked');
                $n++;
            }
        }

        return $n;
    }
}
