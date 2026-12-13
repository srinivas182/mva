<?php

namespace App\Services\Site;

use App\Models\AppSetting;
use App\Models\SitePage;
use App\Models\SitePageVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * The website page builder (Sprint 8B). HQ edits a draft of any page, sends it for approval, and
 * an approver publishes it. Every published version is kept; reverting publishes a copy of an older
 * one in one click. HQ can require that the approver is a different person (off by default while the
 * team is small).
 */
class PageBuilder
{
    /** Paths the website can never use, because the app or portals already do. */
    public const RESERVED = ['login', 'register', 'logout', 'dashboard', 'hq', 'review', 'lessons', 'models', 'videos', 'gate', 'settings', 'api', 'pay', 'invoices',
        'storage', 'site', 'build', 'up', 'parent', 'consent', 'forgot-password', 'reset-password', 'verify-email', 'confirm-password', 'playtest', 'sanctum', 'email'];

    public static function secondApprover(): bool
    {
        return (bool) AppSetting::get('site.second_approver', false);
    }

    /** The home page exists from the locked design's default content until it is first saved. */
    public function page(string $slug): SitePage
    {
        $page = SitePage::query()->where('slug', $slug)->first();
        if ($page) {
            return $page;
        }
        $file = resource_path("site/{$slug}.json");
        abort_unless(File::exists($file), 404);
        $d = json_decode(File::get($file), true);

        return SitePage::query()->create(['slug' => $slug, 'title' => $d['title'], 'description' => $d['description'] ?? null, 'blocks' => $d['blocks'], 'theme' => 'ink', 'published_at' => now()]);
    }

    public function create(string $slug, string $title, User $by): SitePage
    {
        $slug = strtolower(trim($slug));
        if (! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) || strlen($slug) > 60 || in_array($slug, self::RESERVED, true) || $slug === 'home') {
            throw ValidationException::withMessages(['slug' => 'Use lowercase letters, numbers and dashes (for example about-us), not a path the app already uses.']);
        }
        if (SitePage::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['slug' => 'A page with this address already exists.']);
        }
        $page = SitePage::query()->create(['slug' => $slug, 'title' => $title, 'description' => null, 'blocks' => [], 'theme' => 'ink', 'published_at' => null, 'updated_by' => $by->id]);
        $this->draft($page, $by);

        return $page;
    }

    /** The draft being worked on (made from the live page when there is none). */
    public function draft(SitePage $page, User $by): SitePageVersion
    {
        return SitePageVersion::query()->where('site_page_id', $page->id)->whereIn('status', ['draft', 'pending'])->latest('number')->first()
            ?? SitePageVersion::query()->create([
                'site_page_id' => $page->id, 'number' => $this->nextNumber($page), 'title' => $page->title, 'description' => $page->description,
                'theme' => $page->theme ?? 'ink', 'blocks' => $page->blocks ?? [], 'status' => 'draft', 'created_by' => $by->id,
            ]);
    }

    /** Saves the draft; every block is checked against its fields. Editing a page waiting for approval takes it back to draft. */
    public function save(SitePageVersion $v, array $data, User $by): SitePageVersion
    {
        abort_unless(in_array($v->status, ['draft', 'pending'], true), 409, 'This version is already published. Edit the current draft instead.');
        if (! array_key_exists($data['theme'] ?? 'ink', Blocks::THEMES)) {
            throw ValidationException::withMessages(['theme' => 'Choose one of the brand themes.']);
        }
        $blocks = [];
        foreach (array_values($data['blocks'] ?? []) as $i => $b) {
            $blocks[] = ['type' => (string) ($b['type'] ?? ''), 'data' => Blocks::clean((string) ($b['type'] ?? ''), (array) ($b['data'] ?? []), "blocks.{$i}.data")];
        }
        if (count($blocks) > 30) {
            throw ValidationException::withMessages(['blocks' => 'At most 30 blocks on a page.']);
        }
        $v->update([
            'title' => mb_substr(trim((string) ($data['title'] ?? '')), 0, 120) ?: $v->title, 'description' => mb_substr(trim((string) ($data['description'] ?? '')), 0, 300) ?: null,
            'theme' => $data['theme'] ?? 'ink', 'blocks' => $blocks, 'status' => 'draft', 'note' => null, 'created_by' => $by->id,
        ]);

        return $v;
    }

    public function submit(SitePageVersion $v): SitePageVersion
    {
        abort_unless($v->status === 'draft', 409);
        if ($v->blocks === []) {
            throw ValidationException::withMessages(['blocks' => 'Add at least one block before asking for approval.']);
        }
        $v->update(['status' => 'pending']);

        return $v;
    }

    public function sendBack(SitePageVersion $v, string $note): SitePageVersion
    {
        abort_unless($v->status === 'pending', 409);
        $v->update(['status' => 'draft', 'note' => mb_substr($note, 0, 300)]);

        return $v;
    }

    public function approve(SitePageVersion $v, User $approver): SitePageVersion
    {
        abort_unless($v->status === 'pending', 409, 'Only a version waiting for approval can be published.');
        if (self::secondApprover() && $v->created_by === $approver->id) {
            throw ValidationException::withMessages(['approve' => 'Another HQ person must approve this (HQ setting).']);
        }

        return $this->publish($v, $approver);
    }

    /** One-click revert: publishes a copy of an earlier published version. */
    public function revert(SitePageVersion $old, User $by): SitePageVersion
    {
        abort_unless(in_array($old->status, ['published', 'replaced'], true), 409);
        $copy = SitePageVersion::query()->create([
            'site_page_id' => $old->site_page_id, 'number' => $this->nextNumber($old->page), 'title' => $old->title, 'description' => $old->description,
            'theme' => $old->theme, 'blocks' => $old->blocks, 'status' => 'pending', 'note' => "Reverted to version {$old->number}", 'created_by' => $by->id,
        ]);
        SitePageVersion::query()->where('site_page_id', $old->site_page_id)->whereIn('status', ['draft', 'pending'])->where('id', '!=', $copy->id)
            ->update(['status' => 'replaced', 'note' => 'Replaced by a revert']);

        return $this->publish($copy, $by);
    }

    public function unpublish(SitePage $page): void
    {
        abort_if($page->slug === 'home', 422, 'The home page is always live.');
        $page->update(['published_at' => null]);
    }

    private function publish(SitePageVersion $v, User $by): SitePageVersion
    {
        return DB::transaction(function () use ($v, $by) {
            SitePageVersion::query()->where('site_page_id', $v->site_page_id)->where('status', 'published')->update(['status' => 'replaced']);
            $v->update(['status' => 'published', 'approved_by' => $by->id, 'published_at' => now()]);
            $v->page->update(['title' => $v->title, 'description' => $v->description, 'theme' => $v->theme, 'blocks' => $v->blocks, 'published_at' => now(), 'updated_by' => $by->id]);

            return $v;
        });
    }

    private function nextNumber(SitePage $page): int
    {
        return (int) SitePageVersion::query()->where('site_page_id', $page->id)->max('number') + 1;
    }
}
