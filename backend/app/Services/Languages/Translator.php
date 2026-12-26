<?php

namespace App\Services\Languages;

use App\Enums\ContentType;
use App\Models\AppSetting;
use App\Models\AppTranslation;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\Question;
use App\Services\AiMediaClient;
use App\Services\Content\Publishing;
use Illuminate\Support\Str;

/**
 * Sprint 24D: languages HQ adds, and filling what is not yet written in a language.
 *
 * - App words: the English list (resources/i18n/en.json, exported from the app) minus what the app
 *   already ships for that language (kn.json) minus what is stored here.
 * - Questions: translations[lang] = {stem, options by letter, passage}.
 * - Lessons: each scene's narration_{lang}.
 * AI drafts in batches; a line that loses a number, unit, formula or {placeholder} is not saved, so
 * it stays in English and shows in the coverage. HQ can edit any app word (source "hq").
 */
class Translator
{
    public const BATCH = 40;

    public function __construct(private AiMediaClient $ai) {}

    /** @return array<string, string> */
    public static function english(): array
    {
        return self::file('en');
    }

    /** @return array<string, string> words the app itself already ships for a language */
    public static function shipped(string $lang): array
    {
        return self::file($lang);
    }

    private static function file(string $lang): array
    {
        $path = resource_path("i18n/{$lang}.json");

        return is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : [];
    }

    /** All languages HQ has added, published or not. */
    public static function extra(): array
    {
        return array_values(array_filter((array) AppSetting::get('languages.extra', []), 'is_array'));
    }

    public function add(string $code, string $name, int $by): void
    {
        $code = strtolower(trim($code));
        abort_unless(preg_match('/^[a-z]{2,3}$/', $code) === 1, 422, 'Use the two-letter language code, for example hi, te or ta.');
        abort_if(array_key_exists($code, Languages::BUILT_IN) || collect(self::extra())->contains('code', $code), 422, 'That language is already here.');
        AppSetting::put('languages.extra', [...self::extra(), ['code' => $code, 'name' => trim($name), 'published' => false]]);
        AuditLog::record('language.added', null, ['code' => $code], 'user', $by);
    }

    public function publish(string $code, bool $on, int $by): void
    {
        AppSetting::put('languages.extra', collect(self::extra())->map(fn ($l) => $l['code'] === $code ? ['published' => $on] + $l : $l)->all());
        AuditLog::record($on ? 'language.published' : 'language.unpublished', null, ['code' => $code], 'user', $by);
    }

    /** App words still missing for a language (keyed by app key). */
    public function missingUi(string $lang): array
    {
        $have = array_keys(self::shipped($lang)) + [];
        $stored = AppTranslation::query()->where('language', $lang)->pluck('key')->all();

        return array_diff_key(self::english(), array_flip([...$have, ...$stored]));
    }

    /** Coverage for HQ: [done, total] for app words, live questions and live lessons. */
    public function coverage(string $lang): array
    {
        $ui = count(self::english());
        $questions = Publishing::questions(Question::query());
        $lessons = Publishing::items(ContentItem::query()->where('type', ContentType::LessonScript))->get(['id', 'body']);
        $lessonsDone = $lessons->filter(fn ($l) => collect($l->body['scenes'] ?? [])->every(fn ($s) => trim((string) ($s["narration_{$lang}"] ?? '')) !== ''))->count();

        return [
            'ui' => [$ui - count($this->missingUi($lang)), $ui],
            'questions' => [(clone $questions)->whereNotNull("translations->{$lang}->stem")->count(), $questions->count()],
            'lessons' => [$lessonsDone, $lessons->count()],
        ];
    }

    /** Drafts missing app words with AI. Returns how many were saved. */
    public function fillUi(string $lang, int $limit = 400): int
    {
        $saved = 0;
        foreach (array_chunk($this->missingUi($lang), self::BATCH, true) as $batch) {
            if ($saved >= $limit) {
                break;
            }
            $out = (array) ($this->ai->translate($lang, 'ui', $batch)['texts'] ?? []);
            foreach (array_intersect_key($out, $batch) as $key => $text) {
                AppTranslation::query()->updateOrCreate(['language' => $lang, 'key' => $key], ['text' => Str::limit((string) $text, 2000, ''), 'source' => 'ai']);
                $saved++;
            }
        }

        return $saved;
    }

    /** Drafts missing question translations (live questions first). */
    public function fillQuestions(string $lang, int $limit = 200): int
    {
        $saved = 0;
        Publishing::questions(Question::query()->with('passage:id,body'))->whereNull("translations->{$lang}->stem")->orderBy('id')->limit($limit)
            ->get()->chunk(10)->each(function ($qs) use ($lang, &$saved) {
                $texts = [];
                foreach ($qs as $q) {
                    $texts["{$q->id}.stem"] = $q->stem;
                    foreach ($q->options ?? [] as $o) {
                        $texts["{$q->id}.opt.{$o['label']}"] = (string) $o['text'];
                    }
                    if ($q->passage?->body) {
                        $texts["{$q->id}.passage"] = $q->passage->body;
                    }
                }
                $out = (array) ($this->ai->translate($lang, 'question', $texts)['texts'] ?? []);
                foreach ($qs as $q) {
                    if (! isset($out["{$q->id}.stem"])) {
                        continue; // stays English; shown in coverage
                    }
                    $options = [];
                    foreach ($q->options ?? [] as $o) {
                        if (isset($out["{$q->id}.opt.{$o['label']}"])) {
                            $options[$o['label']] = $out["{$q->id}.opt.{$o['label']}"];
                        }
                    }
                    $all = $q->translations ?? [];
                    $all[$lang] = ['stem' => $out["{$q->id}.stem"], 'options' => $options, 'passage' => $out["{$q->id}.passage"] ?? null, 'source' => 'ai'];
                    $q->forceFill(['translations' => $all])->saveQuietly();
                    $saved++;
                }
            });

        return $saved;
    }

    /** Drafts missing lesson narration, scene by scene. */
    public function fillLessons(string $lang, int $limit = 50): int
    {
        $saved = 0;
        Publishing::items(ContentItem::query()->where('type', ContentType::LessonScript))->orderBy('id')->get()
            ->filter(fn ($l) => collect($l->body['scenes'] ?? [])->contains(fn ($s) => trim((string) ($s["narration_{$lang}"] ?? '')) === ''))
            ->take($limit)->each(function (ContentItem $item) use ($lang, &$saved) {
                $body = $item->body;
                $texts = collect($body['scenes'] ?? [])->mapWithKeys(fn ($s, $i) => ["s{$i}" => (string) ($s['narration'] ?? '')])->filter()->all();
                $out = (array) ($this->ai->translate($lang, 'lesson', $texts)['texts'] ?? []);
                foreach ($body['scenes'] ?? [] as $i => $s) {
                    if (isset($out["s{$i}"])) {
                        $body['scenes'][$i]["narration_{$lang}"] = $out["s{$i}"];
                    }
                }
                $item->forceFill(['body' => $body])->saveQuietly();
                $saved++;
            });

        return $saved;
    }

    /** What the app downloads for a language: stored words (HQ edits win over AI). */
    public static function strings(string $lang): array
    {
        return AppTranslation::query()->where('language', $lang)->orderBy('key')->pluck('text', 'key')->all();
    }
}
