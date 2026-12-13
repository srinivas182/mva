<?php

namespace Tests\Feature\Media;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\Integration;
use App\Models\LessonVideo;
use App\Models\PlaybackTest;
use App\Models\TopicGroup;
use App\Models\User;
use App\Models\VideoHosting;
use App\Services\Video\BunnyStream;
use App\Services\Video\PlaybackTests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VideoProviderTestTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private LessonVideo $video;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('media');
        $this->admin = User::factory()->hqAdmin()->create();
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'Thin lens formula']);
        $script = ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::Approved, 'body' => ['scenes' => []]]);
        $this->video = LessonVideo::create([
            'content_item_id' => $script->id, 'kind' => 'lesson', 'title' => 'Thin lens formula', 'status' => 'ready', 'version' => 2,
            'output' => ['master' => 'videos/1/v2/master.m3u8', 'mp4' => 'videos/1/v2/lesson.mp4', 'captions' => 'videos/1/v2/captions.vtt', 'duration' => 42.8, 'bytes' => 100],
        ]);
        $disk = Storage::disk('media');
        $disk->put('videos/1/v2/lesson.mp4', 'MP4DATA');
        $disk->put('videos/1/v2/captions.vtt', "WEBVTT\n");
        $disk->put('videos/1/v2/master.m3u8', "#EXTM3U\n");
        $disk->put('videos/1/v2/240p/seg_000.ts', 'TS');
    }

    private function connectBoth(): void
    {
        Integration::create(['kind' => 'video_host', 'provider' => 'bunny', 'credentials' => ['api_key' => 'bunny-key', 'cdn_token_key' => 'cdn-secret'], 'settings' => ['library_id' => '555', 'cdn_hostname' => 'vz-test.b-cdn.net'], 'is_active' => true]);
        Integration::create(['kind' => 'video_host', 'provider' => 'vdocipher', 'credentials' => ['api_key' => 'vdo-secret'], 'settings' => ['folder_id' => null], 'is_active' => true]);
    }

    private function fakeHosts(): void
    {
        Http::fake([
            'video.bunnycdn.com/library/555/videos?*' => Http::response(['totalItems' => 3]),
            'video.bunnycdn.com/library/555/videos/guid-1/captions/en' => Http::response(['success' => true]),
            'video.bunnycdn.com/library/555/videos/guid-1' => fn (Request $r) => $r->method() === 'PUT'
                ? Http::response(['success' => true])
                : Http::response(['status' => 4, 'encodeProgress' => 100, 'availableResolutions' => '240p,360p,480p,720p', 'storageSize' => 9000000, 'length' => 43]),
            'video.bunnycdn.com/library/555/videos' => Http::response(['guid' => 'guid-1']),
            'dev.vdocipher.com/api/videos?*' => fn (Request $r) => $r->method() === 'PUT'
                ? Http::response(['videoId' => 'vdo-1', 'clientPayload' => [
                    'policy' => 'p', 'key' => 'k', 'x-amz-signature' => 's', 'x-amz-algorithm' => 'AWS4-HMAC-SHA256',
                    'x-amz-date' => 'd', 'x-amz-credential' => 'c', 'uploadLink' => 'https://vdo-upload.s3.amazonaws.com',
                ]])
                : Http::response(['count' => 1]),
            'vdo-upload.s3.amazonaws.com*' => Http::response('', 201),
            'dev.vdocipher.com/api/videos/vdo-1/files*' => Http::response(['ok' => true]),
            'dev.vdocipher.com/api/videos/vdo-1/otp' => Http::response(['otp' => 'otp-123', 'playbackInfo' => 'pb-456']),
            'dev.vdocipher.com/api/videos/vdo-1' => Http::response(['status' => 'ready', 'length' => 43]),
        ]);
    }

    public function test_hq_connects_a_provider_and_keys_stay_hidden(): void
    {
        $this->fakeHosts();
        $this->actingAs($this->admin)->post('/hq/video-test/hosts', [
            'provider' => 'bunny', 'api_key' => 'bunny-key-1234', 'library_id' => '555', 'cdn_hostname' => 'vz-test.b-cdn.net',
        ])->assertRedirect()->assertSessionHas('success');

        $bunny = Integration::firstWhere('provider', 'bunny');
        $this->assertTrue($bunny->last_check_ok);
        $this->assertStringContainsString('3 videos', $bunny->last_check_message);

        $page = $this->actingAs($this->admin)->get('/hq/video-test')->assertOk();
        $this->assertStringNotContainsString('bunny-key-1234', $page->getContent());
        $page->assertInertia(fn ($p) => $p->component('hq/video-test/index')->where('hosts.bunny.key', '••••1234'));

        // A blank key keeps the saved one; library ID is required for Bunny.
        $this->actingAs($this->admin)->post('/hq/video-test/hosts', ['provider' => 'bunny', 'library_id' => '555'])->assertSessionHasNoErrors();
        $this->assertSame('bunny-key-1234', $bunny->fresh()->credentials['api_key']);
        $this->actingAs($this->admin)->post('/hq/video-test/hosts', ['provider' => 'bunny', 'api_key' => 'x'])->assertSessionHasErrors('library_id');
    }

    public function test_publishing_copies_the_latest_build_to_both_hosts_with_captions(): void
    {
        $this->connectBoth();
        $this->fakeHosts();
        $this->actingAs($this->admin)->post("/hq/video-test/videos/{$this->video->id}/publish", ['providers' => ['bunny', 'vdocipher']])->assertRedirect();

        $bunny = VideoHosting::firstWhere('provider', 'bunny');
        $vdo = VideoHosting::firstWhere('provider', 'vdocipher');
        $this->assertSame(['ready', 'guid-1', 2], [$bunny->status, $bunny->remote_id, $bunny->source_version]);
        $this->assertSame(['ready', 'vdo-1'], [$vdo->status, $vdo->remote_id]);
        $this->assertTrue($bunny->isCurrent());

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/videos/guid-1') && $r->body() === 'MP4DATA' && $r->hasHeader('AccessKey', 'bunny-key'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/captions/en') && base64_decode($r['captionsFile']) === "WEBVTT\n");
        Http::assertSent(function (Request $r) {
            if (! str_starts_with($r->url(), 'https://vdo-upload.s3.amazonaws.com')) {
                return false;
            }
            $names = array_column($r->data(), 'name');

            return $names[0] === 'policy' && end($names) === 'file' && in_array('success_action_status', $names, true);
        });

        // Publishing again without a rebuild does nothing.
        Http::fake();
        $this->actingAs($this->admin)->post("/hq/video-test/videos/{$this->video->id}/publish", ['providers' => ['bunny']])->assertSessionHas('success', 'Already copied.');
        Http::assertNothingSent();

        // A rebuild makes the copy out of date.
        $this->video->update(['version' => 3]);
        $this->assertFalse($bunny->fresh()->isCurrent());
    }

    public function test_publishing_needs_a_connected_provider_and_a_built_video(): void
    {
        $this->actingAs($this->admin)->post("/hq/video-test/videos/{$this->video->id}/publish", ['providers' => ['bunny']])->assertSessionHasErrors('providers');
        $this->connectBoth();
        $this->video->update(['output' => null]);
        $this->actingAs($this->admin)->post("/hq/video-test/videos/{$this->video->id}/publish", ['providers' => ['bunny']])->assertSessionHasErrors('video');
    }

    public function test_upload_failure_is_shown_not_thrown(): void
    {
        $this->connectBoth();
        Http::fake(['video.bunnycdn.com/*' => Http::response('nope', 401)]);
        $this->actingAs($this->admin)->post("/hq/video-test/videos/{$this->video->id}/publish", ['providers' => ['bunny']])->assertRedirect();
        $h = VideoHosting::first();
        $this->assertSame('failed', $h->status);
        $this->assertStringContainsString('401', $h->error);
    }

    private function makeTest(array $providers = ['bunny', 'vdocipher', 'mva']): PlaybackTest
    {
        $this->actingAs($this->admin)->post('/hq/video-test/tests', [
            'title' => 'Chintamani villages', 'video_ids' => [$this->video->id], 'providers' => $providers, 'watch_seconds' => 60,
        ])->assertRedirect();

        return PlaybackTest::firstOrFail();
    }

    public function test_testers_get_fresh_playback_for_each_provider_without_logging_in(): void
    {
        $this->connectBoth();
        $this->fakeHosts();
        $this->actingAs($this->admin)->post("/hq/video-test/videos/{$this->video->id}/publish", ['providers' => ['bunny', 'vdocipher']]);
        $test = $this->makeTest();
        auth()->logout();

        $page = $this->get("/t/{$test->code}")->assertOk();
        $page->assertSee('Chintamani villages')->assertSee('"provider":"vdocipher"', false)->assertDontSee('cdn-secret');
        $this->assertCount(3, $page->viewData('config')['rounds']);

        $bunny = $this->getJson("/t/{$test->code}/play/{$this->video->id}/bunny")->assertOk()->json();
        $this->assertSame('hls', $bunny['type']);
        $this->assertStringStartsWith('https://vz-test.b-cdn.net/bcdn_token=', $bunny['hls']);
        $this->assertStringEndsWith('&token_path=%2Fguid-1%2F/guid-1/playlist.m3u8', $bunny['hls']);

        $this->getJson("/t/{$test->code}/play/{$this->video->id}/vdocipher")->assertOk()->assertJson(['type' => 'vdocipher', 'otp' => 'otp-123', 'playbackInfo' => 'pb-456']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/otp') && $r['ttl'] === 10800);

        $mva = $this->getJson("/t/{$test->code}/play/{$this->video->id}/mva")->assertOk()->json();
        $this->assertSame(url("/t/{$test->code}/hls/{$this->video->id}/master.m3u8"), $mva['hls']);
        $this->get("/t/{$test->code}/hls/{$this->video->id}/master.m3u8")->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.mpegurl');
        $this->get("/t/{$test->code}/hls/{$this->video->id}/240p/seg_000.ts")->assertOk();
        $this->get("/t/{$test->code}/hls/{$this->video->id}/../../secret.txt")->assertNotFound();
        $this->get("/t/{$test->code}/hls/{$this->video->id}/lesson.mp4")->assertNotFound();

        // Out-of-date copy → tester is told to skip.
        $this->video->update(['version' => 3]);
        $this->getJson("/t/{$test->code}/play/{$this->video->id}/bunny")->assertStatus(409);
        // Unknown link.
        $this->get('/t/'.str_repeat('a', 24))->assertNotFound();
    }

    public function test_results_are_recorded_and_compared_per_provider_and_network(): void
    {
        $test = $this->makeTest(['bunny', 'vdocipher']);
        auth()->logout();
        $base = ['lesson_video_id' => $this->video->id, 'tester' => 'Ravi', 'place' => 'Kaiwara', 'phone' => 'Redmi 12C', 'stall_ms' => 0, 'stalls' => 0, 'watched_seconds' => 60, 'failed' => false, 'readable' => true, 'smooth' => 4];
        $send = fn (array $d) => $this->postJson("/t/{$test->code}/results", array_merge($base, $d))->assertOk();
        $send(['provider' => 'bunny', 'network' => 'jio', 'startup_ms' => 1200, 'avg_height' => 360, 'connection' => ['type' => '4g', 'downlink' => 1.5, 'rtt' => 300, 'evil' => 'x']]);
        $send(['provider' => 'bunny', 'network' => 'bsnl', 'startup_ms' => 3000, 'stalls' => 2, 'stall_ms' => 6000, 'avg_height' => 240, 'readable' => false, 'smooth' => 2]);
        $send(['provider' => 'vdocipher', 'network' => 'jio', 'startup_ms' => 2000]);
        $send(['provider' => 'vdocipher', 'network' => 'bsnl', 'startup_ms' => null, 'watched_seconds' => 0, 'failed' => true, 'error' => 'Did not start within 45 seconds', 'readable' => null, 'smooth' => null]);
        $this->postJson("/t/{$test->code}/results", array_merge($base, ['provider' => 'mva', 'network' => 'jio']))->assertJsonValidationErrors('provider');
        $this->postJson("/t/{$test->code}/results", array_merge($base, ['provider' => 'bunny', 'network' => 'jio', 'smooth' => 9]))->assertJsonValidationErrors('smooth');

        $this->assertSame(['type' => '4g', 'downlink' => 1.5, 'rtt' => 300], $test->sessions()->first()->connection);
        $report = app(PlaybackTests::class)->report($test);
        $this->assertSame(2, $report['providers']['bunny']['sessions']);
        $this->assertSame(1.2, $report['providers']['bunny']['start_median_s']);
        $this->assertSame(5.0, $report['providers']['bunny']['stall_pct']); // 6 s of 120 s
        $this->assertSame(50, $report['providers']['bunny']['readable_pct']);
        $this->assertSame(300, $report['providers']['bunny']['avg_height']);
        $this->assertSame(50, $report['providers']['vdocipher']['failed_pct']);
        $this->assertSame(2.0, $report['providers']['vdocipher']['start_median_s']);
        $this->assertSame(1, $report['networks']['bsnl']['bunny']['sessions']);
        $this->assertSame(1, $report['testers']);

        $this->actingAs($this->admin)->get("/hq/video-test/tests/{$test->id}")->assertOk();

        // Closing the link stops new results.
        $this->actingAs($this->admin)->post("/hq/video-test/tests/{$test->id}/toggle");
        auth()->logout();
        $this->postJson("/t/{$test->code}/results", array_merge($base, ['provider' => 'bunny', 'network' => 'jio']))->assertStatus(410);
        $this->get("/t/{$test->code}")->assertStatus(410);
    }

    public function test_costs_at_scale_and_the_decision(): void
    {
        $rows = app(PlaybackTests::class)->costs();
        $this->assertSame([1000, 10000, 50000], array_column($rows, 'students'));
        // 600 min × 450 kbps ≈ 2.03 GB a student a month.
        $this->assertSame(2025, $rows[0]['gb']);
        $this->assertLessThan($rows[0]['vdocipher'], $rows[0]['bunny']);

        $this->actingAs($this->admin)->post('/hq/video-test/costs', array_merge(PlaybackTests::DEFAULT_COSTS, ['bunny_per_gb' => 0.005]))->assertSessionHasNoErrors();
        $this->assertSame(0.005, app(PlaybackTests::class)->costInputs()['bunny_per_gb']);

        $this->actingAs($this->admin)->post('/hq/video-test/decision', ['provider' => 'bunny', 'reason' => 'short'])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post('/hq/video-test/decision', ['provider' => 'bunny', 'reason' => 'Faster start on BSNL and a fifth of the cost.'])->assertSessionHasNoErrors();
        $this->assertSame('bunny', AppSetting::get('video.provider'));
        $this->assertSame($this->admin->name, AppSetting::get('video.provider_decision')['by']);
    }

    public function test_experts_cannot_run_the_provider_test(): void
    {
        $expert = User::factory()->expert(['Physics'])->create();
        $this->actingAs($expert)->get('/hq/video-test')->assertForbidden();
        $this->actingAs($expert)->post('/hq/video-test/decision', ['provider' => 'bunny', 'reason' => 'Because it is cheaper.'])->assertForbidden();
    }

    public function test_bunny_cdn_token_signs_the_whole_folder(): void
    {
        $url = BunnyStream::signedHls('vz.b-cdn.net', 'abc', 'key', 1700000000);
        $expected = rtrim(strtr(base64_encode(hash('sha256', 'key/abc/1700000000token_path=/abc/', true)), '+/', '-_'), '=');
        $this->assertSame("https://vz.b-cdn.net/bcdn_token={$expected}&expires=1700000000&token_path=%2Fabc%2F/abc/playlist.m3u8", $url);
        $this->assertSame('https://vz.b-cdn.net/abc/playlist.m3u8', BunnyStream::signedHls('vz.b-cdn.net', 'abc', null, 1));
    }
}
