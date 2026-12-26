<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Jobs\TranslateLanguage;
use App\Models\AppTranslation;
use App\Services\Languages\Languages;
use App\Services\Languages\Translator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 24D: HQ → Languages: add a language, draft what is missing with AI, edit words, publish. */
class LanguageController extends Controller
{
    private const PARTS = ['ui', 'questions', 'lessons'];

    public function index(Request $request, Translator $translator): Response
    {
        $langs = collect(['kn' => ['code' => 'kn', 'name' => Languages::BUILT_IN['kn'], 'published' => true, 'built_in' => true]])
            ->merge(collect(Translator::extra())->keyBy('code')->map(fn ($l) => $l + ['built_in' => false]));
        $code = (string) $request->query('lang', 'kn');
        $code = $langs->has($code) ? $code : 'kn';
        $q = trim((string) $request->query('q', ''));
        $english = Translator::english();
        $stored = AppTranslation::query()->where('language', $code)->get()->keyBy('key');
        $shipped = Translator::shipped($code);
        $words = collect($english)
            ->filter(fn ($en, $key) => $q === '' || str_contains(mb_strtolower($en.' '.$key), mb_strtolower($q)))
            ->map(fn ($en, $key) => ['key' => $key, 'en' => $en, 'text' => $stored[$key]->text ?? $shipped[$key] ?? null,
                'source' => isset($stored[$key]) ? $stored[$key]->source : (isset($shipped[$key]) ? 'app' : null)])
            ->sortBy(fn ($w) => $w['text'] === null ? 0 : 1)->take(200)->values();

        return Inertia::render('hq/languages/index', [
            'languages' => $langs->values()->map(fn ($l) => $l + ['coverage' => $translator->coverage($l['code'])])->all(),
            'current' => $code,
            'words' => $words,
            'q' => $q,
            'jobs' => collect(self::PARTS)->mapWithKeys(fn ($p) => [$p => Cache::get("translate:{$code}:{$p}")])->all(),
        ]);
    }

    public function store(Request $request, Translator $translator): RedirectResponse
    {
        $d = $request->validate(['code' => ['required', 'string', 'max:3'], 'name' => ['required', 'string', 'max:40']]);
        $translator->add($d['code'], $d['name'], $request->user()->id);

        return redirect('/hq/languages?lang='.strtolower($d['code']))->with('success', 'Language added. Draft its words, check them, then publish.');
    }

    public function publish(Request $request, string $code, Translator $translator): RedirectResponse
    {
        abort_unless(collect(Translator::extra())->contains('code', $code), 404);
        $translator->publish($code, $request->boolean('published'), $request->user()->id);

        return back()->with('success', $request->boolean('published') ? 'Published: students can choose it now.' : 'Hidden from students.');
    }

    public function translate(Request $request, string $code): RedirectResponse
    {
        $d = $request->validate(['part' => ['required', 'in:'.implode(',', self::PARTS)]]);
        abort_unless($code === 'kn' || collect(Translator::extra())->contains('code', $code), 404);
        Cache::put("translate:{$code}:{$d['part']}", ['state' => 'queued', 'at' => now()->toIso8601String()], 7200);
        TranslateLanguage::dispatch($code, $d['part'], $request->user()->id);

        return back()->with('success', 'Drafting started. Lines that lose a number, unit or formula stay in English for you to write.');
    }

    public function word(Request $request, string $code): RedirectResponse
    {
        $d = $request->validate(['key' => ['required', 'string', 'max:160'], 'text' => ['nullable', 'string', 'max:2000']]);
        abort_unless(array_key_exists($d['key'], Translator::english()), 404);
        if (trim((string) $d['text']) === '') {
            AppTranslation::query()->where('language', $code)->where('key', $d['key'])->delete();
        } else {
            AppTranslation::query()->updateOrCreate(['language' => $code, 'key' => $d['key']], ['text' => trim($d['text']), 'source' => 'hq']);
        }

        return back()->with('success', 'Saved.');
    }
}
