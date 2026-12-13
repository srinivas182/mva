<?php

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Integration;
use App\Models\LessonVideo;
use App\Models\PlaybackTest;
use App\Models\VideoHosting;
use App\Services\Video\PlaybackTests;
use App\Services\Video\VideoHosts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ: connect Bunny Stream and VdoCipher, copy lessons to both, run the field test, decide. */
class VideoTestController extends Controller
{
    public function index(VideoHosts $hosts, PlaybackTests $tests): Response
    {
        $videos = LessonVideo::query()->whereNotNull('output')->with('hostings', 'script.group')->latest('built_at')->limit(50)->get();

        return Inertia::render('hq/video-test/index', [
            'hosts' => collect(VideoHosting::PROVIDERS)->mapWithKeys(fn ($label, $p) => [$p => $hosts->describe($hosts->integration($p))]),
            'hostLabels' => VideoHosting::PROVIDERS,
            'providerLabels' => PlaybackTest::PROVIDERS,
            'videos' => $videos->map(fn (LessonVideo $v) => [
                'id' => $v->id, 'title' => $v->title, 'kind' => $v->kind, 'status' => $v->status, 'version' => $v->version,
                'subject' => $v->script?->group?->subject, 'seconds' => (float) ($v->output['duration'] ?? 0), 'sample' => $v->sample,
                'hostings' => $v->hostings->mapWithKeys(fn (VideoHosting $h) => [$h->provider => [
                    'id' => $h->id, 'status' => $h->status, 'current' => $h->source_version === $v->version, 'error' => $h->error,
                    'progress' => $h->meta['encode_progress'] ?? null,
                ]]),
            ]),
            'tests' => PlaybackTest::query()->withCount('sessions')->latest()->get()->map(fn (PlaybackTest $t) => [
                'id' => $t->id, 'title' => $t->title, 'link' => $t->link(), 'is_open' => $t->is_open, 'sessions' => $t->sessions_count,
                'lessons' => count($t->video_ids), 'providers' => $t->providers, 'created_at' => $t->created_at->toDateString(),
            ]),
            'decision' => AppSetting::get('video.provider_decision'),
        ]);
    }

    public function saveHost(Request $request, VideoHosts $hosts): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(VideoHosting::PROVIDERS))],
            'api_key' => ['nullable', 'string', 'max:300'],
            'library_id' => ['nullable', 'string', 'max:20', 'regex:/^[0-9]+$/'],
            'cdn_hostname' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9.-]+$/i'],
            'cdn_token_key' => ['nullable', 'string', 'max:300'],
            'embed_token_key' => ['nullable', 'string', 'max:300'],
            'folder_id' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9]+$/'],
        ]);
        $integration = $hosts->save($data, $request->user());
        $result = $hosts->test($integration);

        return back()->with($result['ok'] ? 'success' : 'error', VideoHosting::PROVIDERS[$integration->provider].' saved. '.$result['message']);
    }

    public function testHost(Integration $integration, VideoHosts $hosts): JsonResponse
    {
        abort_unless($integration->kind === Integration::KIND_VIDEO_HOST, 404);

        return response()->json($hosts->test($integration));
    }

    public function publish(Request $request, LessonVideo $video, VideoHosts $hosts): RedirectResponse
    {
        $data = $request->validate(['providers' => ['required', 'array', 'min:1'], 'providers.*' => [Rule::in(array_keys(VideoHosting::PROVIDERS))]]);
        $queued = $hosts->publish($video, $data['providers']);

        return back()->with('success', $queued ? 'Copying to '.collect($queued)->map(fn ($p) => VideoHosting::PROVIDERS[$p])->join(' and ').'.' : 'Already copied.');
    }

    public function refresh(VideoHosting $hosting, VideoHosts $hosts): RedirectResponse
    {
        $hosts->refresh($hosting);

        return back();
    }

    public function storeTest(Request $request, PlaybackTests $tests): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'video_ids' => ['required', 'array', 'min:1', 'max:5'], 'video_ids.*' => ['integer'],
            'providers' => ['required', 'array', 'min:2'], 'providers.*' => [Rule::in(array_keys(PlaybackTest::PROVIDERS))],
            'watch_seconds' => ['required', 'integer', 'between:20,600'],
        ]);
        $test = $tests->create($data, $request->user());

        return to_route('hq.video-test.show', $test)->with('success', 'Test link ready. Share it with the testers.');
    }

    public function show(PlaybackTest $test, PlaybackTests $tests): Response
    {
        return Inertia::render('hq/video-test/show', [
            'test' => ['id' => $test->id, 'title' => $test->title, 'link' => $test->link(), 'is_open' => $test->is_open, 'watch_seconds' => $test->watch_seconds, 'providers' => $test->providers],
            'providerLabels' => PlaybackTest::PROVIDERS,
            'networkLabels' => PlaybackTest::NETWORKS,
            'rounds' => $tests->readiness($test),
            'report' => $tests->report($test),
            'recent' => $test->sessions()->latest()->limit(30)->get()->map(fn ($s) => [
                'id' => $s->id, 'tester' => $s->tester, 'place' => $s->place, 'network' => $s->network, 'phone' => $s->phone,
                'provider' => $s->provider, 'startup_ms' => $s->startup_ms, 'stalls' => $s->stalls, 'stall_ms' => $s->stall_ms,
                'watched' => $s->watched_seconds, 'height' => $s->avg_height, 'failed' => $s->failed, 'error' => $s->error,
                'readable' => $s->readable, 'smooth' => $s->smooth, 'comment' => $s->comment, 'at' => $s->created_at->format('d M H:i'),
                'connection' => $s->connection,
            ]),
            'costInputs' => $tests->costInputs(),
            'costs' => $tests->costs(),
            'decision' => AppSetting::get('video.provider_decision'),
        ]);
    }

    public function toggle(PlaybackTest $test): RedirectResponse
    {
        $test->update(['is_open' => ! $test->is_open]);

        return back()->with('success', $test->is_open ? 'Link opened again.' : 'Link closed; testers can no longer send results.');
    }

    public function saveCosts(Request $request): RedirectResponse
    {
        $rules = collect(PlaybackTests::DEFAULT_COSTS)->mapWithKeys(fn ($v, $k) => [$k => ['required', 'numeric', 'min:0', 'max:100000']])->all();
        AppSetting::put('video_test.costs', array_map('floatval', $request->validate($rules)));

        return back()->with('success', 'Cost assumptions saved.');
    }

    public function decide(Request $request, PlaybackTests $tests): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(VideoHosting::PROVIDERS))],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $tests->decide($data, $request->user());

        return back()->with('success', VideoHosting::PROVIDERS[$data['provider']].' chosen for lesson videos.');
    }
}
