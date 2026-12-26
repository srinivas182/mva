<?php

namespace App\Http\Controllers\Media;

use App\Enums\ContentType;
use App\Http\Controllers\Controller;
use App\Jobs\BuildLessonVideo;
use App\Models\ContentItem;
use App\Models\LessonVideo;
use App\Models\VideoNote;
use App\Services\AiMediaClient;
use App\Services\Media\VideoBuilder;
use App\Services\Media\VideoReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Lesson videos and trap clips: HQ builds them; subject experts watch, note and approve. */
class LessonVideoController extends Controller
{
    public function build(Request $request, ContentItem $item, VideoBuilder $builder): RedirectResponse
    {
        Gate::authorize('manage-content');
        $item->loadMissing('group');
        // Sprint 24E: a Kannada version, only once HQ has switched Kannada videos on (they cost money).
        $lang = $request->input('language') === 'kn' ? 'kn' : 'en';
        if ($lang === 'kn' && ! VideoBuilder::kannadaOn()) {
            return back()->withErrors(['video' => 'Kannada videos are off. Switch them on in HQ → Media, where the cost per minute is shown.']);
        }
        $video = $builder->videoFor($item, $lang);
        $data = $request->validate([
            'language' => ['nullable', 'in:en,kn'],
            'presenter' => ['boolean'],
            'opening_line' => ['nullable', 'string', 'max:400'],
            'closing_line' => ['nullable', 'string', 'max:400'],
            'encouragement_line' => ['nullable', 'string', 'max:300'],
        ]);
        unset($data['language']);
        if ($data !== []) {
            $video->update(['settings' => array_merge($video->settings ?? [], $data), 'updated_by' => $request->user()->id]);
        }
        try {
            $builder->plan($video); // fail fast if a scene is missing
        } catch (\RuntimeException $e) {
            return back()->withErrors(['video' => $e->getMessage()]);
        }
        $this->queue($video);

        return to_route('videos.show', $video)->with('success', 'Video build started. Unchanged parts are reused.');
    }

    public function buildTraps(ContentItem $item, VideoBuilder $builder): RedirectResponse
    {
        Gate::authorize('manage-content');
        $item->loadMissing('group');
        $clips = $builder->trapClipsFor($item);
        foreach ($clips as $clip) {
            $this->queue($clip);
        }

        return back()->with('success', $clips ? count($clips).' trap clip(s) are being made.' : 'This topic has no traps yet.');
    }

    private function queue(LessonVideo $video): void
    {
        $video->update(['status' => 'building', 'error' => null, 'progress' => ['done' => 0, 'total' => 1, 'step' => 'Waiting to start']]);
        BuildLessonVideo::dispatch($video->fresh());
    }

    public function show(Request $request, LessonVideo $video, VideoReview $review, AiMediaClient $ai): Response
    {
        $review->authorize($request->user(), $video);
        $video->load(['script.group', 'notes.user:id,name', 'decisions.user:id,name']);
        $files = fn (?string $path) => $path ? route('videos.file', [$video, ltrim(substr($path, strlen(dirname($video->output['master']))), '/')]) : null;

        return Inertia::render('hq/videos/show', [
            'video' => [
                'id' => $video->id, 'kind' => $video->kind, 'title' => $video->title, 'status' => $video->status, 'version' => $video->version,
                'sample' => $video->sample, 'settings' => $video->settings, 'progress' => $video->progress, 'error' => $video->error,
                'built_at' => $video->built_at?->toDateTimeString(), 'costs' => $video->costs,
                'subject' => $video->script->group->subject, 'lesson_id' => $video->content_item_id, 'topic' => $video->script->group->title,
                'plan' => collect($video->plan ?? [])->map(fn ($s) => collect($s)->only(['key', 'type', 'label', 'scene_index', 'duration', 'start', 'state', 'scene_status'])->all())->values(),
                'output' => $video->output ? [
                    'master' => $files($video->output['master']), 'mp4' => $files($video->output['mp4']), 'captions' => $files($video->output['captions'] ?? null),
                    'duration' => $video->output['duration'], 'bytes' => $video->output['bytes'], 'renditions' => $video->output['renditions'],
                ] : null,
                'notes' => $video->notes->map(fn (VideoNote $n) => ['id' => $n->id, 'at' => $n->at_seconds, 'segment' => $n->segment_key, 'note' => $n->note,
                    'by' => $n->user->name, 'resolved' => (bool) $n->resolved_at]),
                'decisions' => $video->decisions->map(fn ($d) => ['decision' => $d->decision, 'comment' => $d->comment, 'by' => $d->user?->name, 'at' => $d->created_at?->toDateTimeString(), 'version' => $d->version]),
            ],
            'canEdit' => Gate::allows('manage-content'),
            'canReview' => $request->user()->canReviewSubject((string) $video->script->group->subject),
            'mediaReady' => $ai->mediaStatus(),
        ]);
    }

    public function submit(Request $request, LessonVideo $video, VideoReview $review): RedirectResponse
    {
        Gate::authorize('manage-content');
        $review->submit($video, $request->user());

        return back()->with('success', 'Sent to the subject expert.');
    }

    public function note(Request $request, LessonVideo $video, VideoReview $review): RedirectResponse
    {
        $data = $request->validate(['at' => ['required', 'numeric', 'min:0'], 'note' => ['required', 'string', 'max:2000']]);
        $review->note($video, $request->user(), (float) $data['at'], $data['note']);

        return back()->with('success', 'Note added.');
    }

    public function resolve(LessonVideo $video, VideoNote $note): RedirectResponse
    {
        Gate::authorize('manage-content');
        abort_unless($note->lesson_video_id === $video->id, 404);
        $note->update(['resolved_at' => now()]);

        return back()->with('success', 'Note marked as done.');
    }

    public function decide(Request $request, LessonVideo $video, VideoReview $review): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,changes'], 'comment' => ['nullable', 'string', 'max:2000']]);
        $review->decide($video, $request->user(), $data['decision'] === 'approve', $data['comment'] ?? null);

        return back()->with('success', $data['decision'] === 'approve' ? 'Video approved.' : 'Changes requested.');
    }

    /** Streams the HLS playlists, segments, MP4 and captions of the current build. */
    public function file(Request $request, LessonVideo $video, string $path, VideoReview $review): StreamedResponse
    {
        $review->authorize($request->user(), $video);
        abort_unless($video->output && preg_match('#^(master\.m3u8|lesson\.mp4|captions\.vtt|[a-z0-9]+/(index\.m3u8|seg_\d{3,5}\.ts))$#', $path), 404);
        $full = dirname($video->output['master']).'/'.$path;
        abort_unless(Storage::disk('media')->exists($full), 404);
        $type = match (pathinfo($path, PATHINFO_EXTENSION)) {
            'm3u8' => 'application/vnd.apple.mpegurl', 'ts' => 'video/mp2t', 'vtt' => 'text/vtt', default => 'video/mp4',
        };

        return Storage::disk('media')->response($full, basename($path), ['Content-Type' => $type, 'Cache-Control' => 'private, max-age=600']);
    }

    /** Lesson page data: the video and trap clips for a script. */
    public static function summaryFor(ContentItem $item): array
    {
        abort_unless($item->type === ContentType::LessonScript, 404);
        $videos = LessonVideo::query()->where('content_item_id', $item->id)->orderBy('kind')->orderBy('trap_index')->get();
        $row = fn (LessonVideo $v) => ['id' => $v->id, 'title' => $v->title, 'status' => $v->status, 'version' => $v->version, 'sample' => $v->sample,
            'progress' => $v->progress, 'duration' => $v->output['duration'] ?? null, 'error' => $v->error];
        $lesson = $videos->firstWhere('kind', 'lesson');

        return [
            'video' => $lesson ? $row($lesson) + ['settings' => $lesson->settings] : null,
            'traps' => $videos->where('kind', 'trap')->map($row)->values(),
        ];
    }
}
