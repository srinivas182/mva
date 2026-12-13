<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\SitePage;
use App\Models\SitePageVersion;
use App\Services\AiMediaClient;
use App\Services\Site\Blocks;
use App\Services\Site\PageBuilder;
use App\Services\Site\Pages;
use App\Services\Site\Svg;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * HQ → Website (Sprint 8B): every public page as editable blocks, AI drafts of text, illustrations
 * and themes from an idea, approval before publishing, and version history with one-click revert.
 */
class SiteBuilderController extends Controller
{
    public function index(PageBuilder $builder): Response
    {
        foreach (glob(resource_path('site/*.json')) ?: [] as $file) {
            $builder->page(basename($file, '.json')); // home and the legal pages become editable on first visit
        }

        return Inertia::render('hq/site/index', [
            'pages' => SitePage::query()->orderByRaw("case when slug = 'home' then 0 else 1 end")->orderBy('slug')->get()->map(fn (SitePage $p) => [
                'slug' => $p->slug, 'title' => $p->title, 'live' => (bool) $p->published_at, 'url' => $p->slug === 'home' ? url('/') : url('/'.$p->slug),
                'waiting' => SitePageVersion::query()->where('site_page_id', $p->id)->where('status', 'pending')->exists(),
                'updated' => $p->updated_at?->timezone('Asia/Kolkata')->format('d M Y, g:i a'),
            ]),
            'second_approver' => PageBuilder::secondApprover(),
        ]);
    }

    public function store(Request $request, PageBuilder $builder): RedirectResponse
    {
        $d = $request->validate(['slug' => ['required', 'string', 'max:60'], 'title' => ['required', 'string', 'max:120']]);
        $page = $builder->create($d['slug'], $d['title'], $request->user());

        return redirect()->route('hq.site.edit', $page->slug);
    }

    public function edit(Request $request, PageBuilder $builder, string $slug): Response
    {
        $page = $builder->page($slug);
        $draft = $builder->draft($page, $request->user());

        return Inertia::render('hq/site/edit', [
            'page' => ['slug' => $page->slug, 'live' => (bool) $page->published_at, 'url' => $page->slug === 'home' ? url('/') : url('/'.$page->slug)],
            'draft' => [
                'id' => $draft->id, 'number' => $draft->number, 'title' => $draft->title, 'description' => (string) $draft->description, 'theme' => $draft->theme,
                'blocks' => $draft->blocks, 'status' => $draft->status, 'note' => $draft->note, 'author' => $draft->author?->name,
                'mine' => $draft->created_by === $request->user()->id,
            ],
            'versions' => SitePageVersion::query()->with(['author:id,name', 'approver:id,name'])->where('site_page_id', $page->id)->whereIn('status', ['published', 'replaced'])
                ->latest('number')->limit(30)->get()->map(fn (SitePageVersion $v) => [
                    'id' => $v->id, 'number' => $v->number, 'status' => $v->status, 'note' => $v->note, 'by' => $v->author?->name, 'approved_by' => $v->approver?->name,
                    'at' => $v->published_at?->timezone('Asia/Kolkata')->format('d M Y, g:i a'),
                ]),
            'blockTypes' => Blocks::all(),
            'themes' => Blocks::THEMES,
            'second_approver' => PageBuilder::secondApprover(),
            'preview' => route('hq.site.preview', $draft),
        ]);
    }

    public function save(Request $request, SitePageVersion $version, PageBuilder $builder): RedirectResponse
    {
        $d = $request->validate(['title' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:300'], 'theme' => ['required', 'string'], 'blocks' => ['present', 'array']]);
        $builder->save($version, $d, $request->user());

        return back()->with('success', 'Draft saved. The live page has not changed.');
    }

    public function submit(SitePageVersion $version, PageBuilder $builder): RedirectResponse
    {
        $builder->submit($version);

        return back()->with('success', 'Sent for approval.');
    }

    public function approve(Request $request, SitePageVersion $version, PageBuilder $builder): RedirectResponse
    {
        $builder->approve($version, $request->user());

        return back()->with('success', "Published. Version {$version->number} is live.");
    }

    public function sendBack(Request $request, SitePageVersion $version, PageBuilder $builder): RedirectResponse
    {
        $builder->sendBack($version, (string) $request->validate(['note' => ['required', 'string', 'max:300']])['note']);

        return back()->with('success', 'Sent back with your note.');
    }

    public function revert(Request $request, SitePageVersion $version, PageBuilder $builder): RedirectResponse
    {
        $builder->revert($version, $request->user());

        return back()->with('success', "Reverted: version {$version->number} is live again.");
    }

    public function unpublish(string $slug, PageBuilder $builder): RedirectResponse
    {
        $builder->unpublish($builder->page($slug));

        return back()->with('success', 'Taken off the website. The page and its history are kept.');
    }

    public function settings(Request $request): RedirectResponse
    {
        AppSetting::put('site.second_approver', (bool) $request->validate(['second_approver' => ['required', 'boolean']])['second_approver']);

        return back()->with('success', 'Saved.');
    }

    /** The draft exactly as the website would show it (never indexed). */
    public function preview(SitePageVersion $version, Pages $pages): HttpResponse
    {
        $page = ['title' => $version->title, 'description' => $version->description, 'blocks' => $version->blocks, 'theme' => $version->theme];

        return response()->view('site.page', ['page' => $page, 'blocks' => $pages->blocks($page)] + $pages->links())
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store');
    }

    /** AI drafts from an idea: block text (checked against the block's fields), a theme, or a cleaned illustration. */
    public function draft(Request $request, AiMediaClient $ai): JsonResponse
    {
        $d = $request->validate([
            'kind' => ['required', Rule::in(['block', 'theme', 'illustration'])], 'idea' => ['required', 'string', 'min:3', 'max:1500'],
            'type' => ['nullable', Rule::in(Blocks::types())], 'current' => ['nullable', 'array'], 'page_title' => ['nullable', 'string', 'max:120'],
        ]);
        $d['type'] ??= null; // only block drafts name a block
        $def = $d['type'] ? Blocks::all()[$d['type']] : null;
        abort_if($d['kind'] === 'block' && ! $def, 422, 'Choose a block.');
        try {
            $out = $ai->siteDraft([
                'kind' => $d['kind'], 'idea' => $d['idea'], 'block_type' => $d['type'] ?? '', 'block_label' => $def['label'] ?? '', 'fields' => $def['fields'] ?? [],
                'current' => $d['current'] ?? [], 'page_title' => $d['page_title'] ?? '', 'themes' => Blocks::THEMES,
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The AI could not draft this right now. Try again in a minute.'], 503);
        }

        return response()->json(match ($d['kind']) {
            'block' => ['data' => $this->fit($d['type'], (array) ($out['data'] ?? []), (array) ($d['current'] ?? [])), 'note' => $out['note'] ?? ''],
            'theme' => ['theme' => array_key_exists((string) ($out['theme'] ?? ''), Blocks::THEMES) ? $out['theme'] : 'ink', 'note' => $out['note'] ?? ''],
            'illustration' => ['svg' => Svg::clean((string) ($out['svg'] ?? '')), 'note' => $out['note'] ?? ''],
        });
    }

    /** Pictures for "Picture and text" blocks: JPEG, PNG or WebP up to 2 MB, given a random name. */
    public function upload(Request $request): JsonResponse
    {
        $file = $request->validate(['image' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048']])['image'];
        $path = $file->storeAs('site', Str::random(24).'.'.$file->extension(), 'public');

        return response()->json(['path' => '/storage/'.$path]);
    }

    /** Keeps an AI draft within the block's limits: over-long text is trimmed at a word, images and links stay as they were. */
    private function fit(string $type, array $data, array $current): array
    {
        $fitFields = function (array $fields, array $values, array $now) use (&$fitFields) {
            $out = [];
            foreach ($fields as $name => $f) {
                $v = $values[$name] ?? null;
                $out[$name] = match ($f['type']) {
                    'text', 'textarea' => Str::limit(trim((string) $v), $f['max'] - 1, '…'),
                    'list' => (function () use ($f, $v, $now, $name, $fitFields) {
                        $items = array_values(is_array($v) ? $v : []);
                        $count = $f['fixed'] ?? max($f['min'] ?? 0, min($f['max'] ?? 100, count($items)));
                        $old = array_values((array) ($now[$name] ?? []));

                        return array_map(fn ($i) => $fitFields($f['item'], (array) ($items[$i] ?? $old[$i] ?? []), (array) ($old[$i] ?? [])), range(0, max(0, $count - 1)));
                    })(),
                    default => $now[$name] ?? null,
                };
            }

            return $out;
        };

        return Blocks::clean($type, $fitFields(Blocks::all()[$type]['fields'], $data, $current));
    }
}
