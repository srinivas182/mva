<?php

namespace Tests\Feature\Site;

use App\Models\AppSetting;
use App\Models\SitePage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebsiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_is_the_locked_v4_design_built_from_blocks(): void
    {
        $html = $this->get('/')->assertOk()->assertHeader('Cache-Control', 'max-age=300, public')->getContent();

        foreach (['From your village to your dream college.', 'Learn every topic.', 'Stuck at 11 pm? Kanad is still awake.',
            'Everything a top coaching centre gives you, without leaving home.', 'For the IITs', 'One loop turns every chapter into marks.',
            'Every day, a little closer.', 'Made for the village, not just the city.', 'India&#039;s first scientists, now your personal teachers.',
            'Nagarjuna', 'Your parents see your effort, every Sunday.', 'Your first step takes 25 minutes.', 'Colleges, schools and partners'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        // Order of the sections follows the design.
        $this->assertTrue(strpos($html, 'id="why"') < strpos($html, 'id="loop"') && strpos($html, 'id="teachers"') < strpos($html, 'id="start"'));
        // No placeholders reach visitors; the price line appears only once HQ sets it.
        $this->assertStringNotContainsString('[YOUR PRICE]', $html);
        $this->assertStringNotContainsString('{{', $html);
        $this->assertStringContainsString('Every teacher is an AI', $html);
        $this->assertStringContainsString('href="/app/"', $html);
        $this->assertStringContainsString('"@type":"EducationalOrganization"', $html);
    }

    public function test_hq_links_and_price_line_and_a_published_page_override_the_defaults(): void
    {
        AppSetting::put('site.app_url', 'https://app.example.in/');
        AppSetting::put('site.price_line', 'Then ₹500 a month.');
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('href="https://app.example.in/"', $html);
        $this->assertStringContainsString('Then ₹500 a month.', $html);

        $page = json_decode(file_get_contents(resource_path('site/home.json')), true);
        $page['blocks'][0]['data']['slides'][0]['title'] = 'New <script>alert(1)</script> headline';
        $page['blocks'][] = ['type' => 'not_a_block', 'data' => []];
        SitePage::create(['slug' => 'home', 'title' => 'MVA', 'description' => 'd', 'blocks' => $page['blocks'], 'published_at' => now()]);
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('New &lt;script&gt;alert(1)&lt;/script&gt; headline', $html); // text is always escaped
        $this->assertStringNotContainsString('<script>alert(1)', $html);

        // A draft (unpublished) page never shows.
        SitePage::query()->update(['published_at' => null, 'title' => 'Draft title']);
        $this->assertStringNotContainsString('Draft title', $this->get('/')->getContent());
    }
}
