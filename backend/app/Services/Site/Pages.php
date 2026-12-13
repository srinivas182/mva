<?php

namespace App\Services\Site;

use App\Models\AppSetting;
use App\Models\SitePage;
use Illuminate\Support\Facades\File;

/**
 * Public website pages (Sprint 4D). A published page in the database wins; otherwise the
 * approved design's default content (resources/site/{slug}.json, the locked v4 landing page).
 * Only known block types render, so a page can never include arbitrary templates.
 */
class Pages
{
    /** @deprecated use Blocks::types(); kept for callers from Sprint 4D */
    public const BLOCKS = ['hero_carousel', 'why_join', 'learning_loop', 'student_day', 'made_for_village', 'teachers', 'parents', 'final_cta'];

    public function find(string $slug): ?array
    {
        $page = SitePage::query()->where('slug', $slug)->whereNotNull('published_at')->first();
        if ($page) {
            return ['title' => $page->title, 'description' => $page->description, 'blocks' => $page->blocks, 'theme' => $page->theme ?? 'ink'];
        }
        $file = resource_path("site/{$slug}.json");

        return File::exists($file) ? json_decode(File::get($file), true) : null;
    }

    /** Links and lines the pages need, from HQ settings with safe defaults. */
    public function links(): array
    {
        $app = (string) (AppSetting::get('site.app_url') ?: config('mva.app_url'));

        return [
            'appUrl' => $app,
            'androidUrl' => (string) (AppSetting::get('site.android_url') ?: $app),
            'contactUrl' => (string) (AppSetting::get('site.contact_url') ?: 'mailto:'.config('mva.contact_email')),
            'privacyUrl' => '/privacy',
            'termsUrl' => '/terms',
            // Shown after the final call to action only once HQ sets the price (decision pending).
            'priceLine' => AppSetting::get('site.price_line'),
        ];
    }

    public function blocks(array $page): array
    {
        return array_values(array_filter($page['blocks'] ?? [], fn ($b) => in_array($b['type'] ?? null, Blocks::types(), true)));
    }
}
