<?php

namespace Tests\Feature\Site;

use App\Models\AppSetting;
use App\Models\SitePage;
use App\Models\SitePageVersion;
use App\Models\User;
use App\Services\Site\Svg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Sprint 8B: edit any page's blocks, AI drafts, approval before publishing, versions with one-click revert. */
class PageBuilderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->hqAdmin()->create(['name' => 'Srini']);
    }

    private function draftOf(string $slug = 'home'): array
    {
        return $this->actingAs($this->admin)->get("/hq/site/{$slug}")->assertOk()->viewData('page')['props']['draft'];
    }

    private function saveDraft(array $draft, array $blocks, string $theme = 'ink', ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->post("/hq/site/versions/{$draft['id']}", [
            'title' => $draft['title'], 'description' => $draft['description'], 'theme' => $theme, 'blocks' => $blocks,
        ]);
    }

    public function test_editing_the_home_page_changes_nothing_live_until_approved(): void
    {
        $this->get('/')->assertOk()->assertSee('From your village');
        $draft = $this->draftOf();
        $blocks = $draft['blocks'];
        $this->assertSame('why_join', $blocks[1]['type']);
        $blocks[1]['data']['gains'][0]['title'] = 'You finally understand physics';
        $blocks[0]['data']['slides'][0]['title'] = 'Your village, your dream college.';

        $this->saveDraft($draft, $blocks)->assertSessionHasNoErrors();
        $this->get('/')->assertDontSee('You finally understand physics'); // still the live version
        $this->actingAs($this->admin)->get(route('hq.site.preview', $draft['id']))->assertOk()
            ->assertSee('You finally understand physics')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->actingAs($this->admin)->post("/hq/site/versions/{$draft['id']}/approve")->assertStatus(409); // must be sent for approval first
        $this->actingAs($this->admin)->post("/hq/site/versions/{$draft['id']}/submit")->assertSessionHas('success');
        $this->actingAs($this->admin)->post("/hq/site/versions/{$draft['id']}/approve")->assertSessionHas('success');
        $this->get('/')->assertSee('You finally understand physics')->assertSee('Your village, your dream college.');
    }

    public function test_the_designed_blocks_render_every_word_from_data(): void
    {
        $draft = $this->draftOf();
        $blocks = $draft['blocks'];
        $byType = collect($blocks)->keyBy('type');
        $i = fn (string $type) => collect($blocks)->search(fn ($b) => $b['type'] === $type);
        $blocks[$i('teachers')]['data']['list'][0]['benefit'] = 'Makes light something you can hold.';
        $blocks[$i('teachers')]['data']['chat_q'] = 'Why is the sky blue?';
        $blocks[$i('parents')]['data']['example'] = "Anu's week\n4 study days";
        $blocks[$i('why_join')]['data']['exams'][2]['opens'] = 'For the IITs and IISc';
        $this->saveDraft($draft, $blocks)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get(route('hq.site.preview', $draft['id']))->assertOk()
            ->assertSee('Makes light something you can hold.')->assertSee('Why is the sky blue?')
            ->assertSee("Anu's week")->assertSee('For the IITs and IISc');
        $this->assertNotNull($byType->get('final_cta'));
    }

    public function test_one_click_revert_and_the_second_approver_rule(): void
    {
        $first = $this->draftOf();
        $this->actingAs($this->admin)->post("/hq/site/versions/{$first['id']}/submit");
        $this->actingAs($this->admin)->post("/hq/site/versions/{$first['id']}/approve");

        $second = $this->draftOf();
        $this->assertSame($first['number'] + 1, $second['number']);
        $b = $second['blocks'];
        $last = count($b) - 1;
        $this->assertSame('final_cta', $b[$last]['type']);
        $b[$last]['data']['title'] = 'Start today, for free.';
        $this->saveDraft($second, $b, 'dawn')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/hq/site/versions/{$second['id']}/submit");

        AppSetting::put('site.second_approver', true);
        $this->actingAs($this->admin)->post("/hq/site/versions/{$second['id']}/approve")->assertSessionHasErrors('approve');
        $other = User::factory()->hqAdmin()->create(['name' => 'Second HQ']);
        $this->actingAs($other)->post("/hq/site/versions/{$second['id']}/approve")->assertSessionHas('success');
        $this->get('/')->assertSee('Start today, for free.')->assertSee('data-theme="dawn"', false);

        $this->actingAs($this->admin)->post("/hq/site/versions/{$first['id']}/revert")->assertSessionHas('success');
        $this->get('/')->assertDontSee('Start today, for free.')->assertSee('data-theme="ink"', false);
        $this->assertSame(1, SitePageVersion::query()->where('status', 'published')->count());
        $this->assertSame("Reverted to version {$first['number']}", SitePageVersion::query()->where('status', 'published')->value('note'));
    }

    public function test_a_new_page_with_general_blocks_goes_live_at_its_own_address(): void
    {
        $this->actingAs($this->admin)->post('/hq/site', ['slug' => 'login', 'title' => 'Login'])->assertSessionHasErrors('slug'); // an app path
        $this->actingAs($this->admin)->post('/hq/site', ['slug' => 'fees', 'title' => 'Fees'])->assertRedirect('/hq/site/fees');
        $this->get('/fees')->assertNotFound(); // a draft is not on the website
        $draft = $this->draftOf('fees');
        $blocks = [
            ['type' => 'text_section', 'data' => ['title' => 'Fees', 'body' => "Pay monthly or once.\n\nNo hidden costs."]],
            ['type' => 'faq', 'data' => ['title' => 'Questions', 'items' => [['q' => 'Can I cancel?', 'a' => 'Yes, any time.']]]],
            ['type' => 'cta_band', 'data' => ['title' => 'Try it free', 'lead' => '', 'button' => 'Start', 'url' => 'javascript:alert(1)']],
        ];
        $this->saveDraft($draft, $blocks, 'lagoon')->assertSessionHasErrors('blocks.2.data.url');
        $blocks[2]['data']['url'] = '/#start';
        $blocks[1]['data']['items'][0]['a'] = '<script>alert(1)</script> Yes, any time.';
        $this->saveDraft(['title' => 'Fees', 'description' => 'Fees at Mayura'] + $draft, $blocks, 'lagoon')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/hq/site/versions/{$draft['id']}/submit");
        $this->actingAs($this->admin)->post("/hq/site/versions/{$draft['id']}/approve");
        $page = $this->get('/fees')->assertOk()->assertSee('No hidden costs.')->assertSee('FAQPage')->assertSee('data-theme="lagoon"', false);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $page->getContent());

        // A locked-design block keeps its number of items.
        $home = $this->draftOf();
        $b = $home['blocks'];
        array_pop($b[1]['data']['gains']);
        $this->saveDraft($home, $b)->assertSessionHasErrors('blocks.1.data.gains');

        $this->actingAs($this->admin)->post('/hq/site/fees/unpublish');
        $this->get('/fees')->assertNotFound();
        $this->assertNotSame(404, $this->get('/login')->status()); // app routes still win over pages
        $this->assertNotSame(404, $this->get('/dashboard')->status());
    }

    public function test_ai_drafts_fit_the_block_and_illustrations_are_cleaned(): void
    {
        $base = rtrim((string) config('services.ai_media.url'), '/');
        Http::fake(["{$base}/v1/ai/site-draft" => function ($r) {
            return match ($r['kind']) {
                'block' => Http::response(['data' => ['title' => str_repeat('Very long title ', 20), 'sub' => 'For parents', 'items' => [['title' => 'Safe', 'text' => 'No ads, ever.']], 'extra' => 'dropped'], 'note' => 'Warm and plain']),
                'theme' => Http::response(['theme' => 'neon', 'note' => 'Bright']),
                default => Http::response(['svg' => '<svg viewBox="0 0 10 10" onload="alert(1)"><script>alert(1)</script><circle cx="5" cy="5" r="4" fill="url(https://evil.example/x)"/><a href="https://x"><rect width="1" height="1"/></a></svg>']),
            };
        }]);
        $block = $this->actingAs($this->admin)->postJson('/hq/site/draft', ['kind' => 'block', 'type' => 'feature_grid', 'idea' => 'For parents'])->assertOk()->json('data');
        $this->assertLessThanOrEqual(120, mb_strlen($block['title']));
        $this->assertArrayNotHasKey('extra', $block);
        $theme = $this->actingAs($this->admin)->postJson('/hq/site/draft', ['kind' => 'theme', 'idea' => 'Festival']);
        $this->assertSame('ink', $theme->json('theme')); // only brand themes
        $svg = $this->actingAs($this->admin)->postJson('/hq/site/draft', ['kind' => 'illustration', 'idea' => 'A lamp'])->assertOk()->json('svg');
        foreach (['script', 'onload', 'evil.example', '<a'] as $bad) {
            $this->assertStringNotContainsString($bad, $svg);
        }
        $this->assertStringContainsString('<circle', $svg);
        $this->expectException(ValidationException::class);
        Svg::clean('<!DOCTYPE svg [<!ENTITY x "y">]><svg>&x;</svg>');
    }

    public function test_pictures_upload_and_only_hq_can_edit(): void
    {
        Storage::fake('public');
        $path = $this->actingAs($this->admin)->post('/hq/site/images', ['image' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertOk()->json('path');
        $this->assertMatchesRegularExpression('#^/storage/site/[A-Za-z0-9]{24}\.jpg$#', $path);
        $this->actingAs($this->admin)->post('/hq/site/images', ['image' => UploadedFile::fake()->create('a.svg', 1, 'image/svg+xml')], ['Accept' => 'application/json'])->assertUnprocessable();

        $expert = User::factory()->expert(['Physics'])->create();
        $this->actingAs($expert)->get('/hq/site')->assertForbidden();
        $this->assertSame(0, SitePage::query()->count());
    }
}
