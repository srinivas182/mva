<?php

namespace App\Services\Media;

use App\Enums\ReviewStatus;
use App\Models\LessonScene;
use App\Models\LessonVideo;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Expert review of lesson videos and trap clips: notes at a moment in the video (tied to the
 * scene playing then), approve or ask for changes. A video can be approved only when it uses
 * a real voice, its script is approved and, for lessons, every scene is approved.
 */
class VideoReview
{
    public function authorize(User $user, LessonVideo $video): void
    {
        $video->loadMissing('script.group');
        if (! $user->canReviewSubject((string) $video->script->group->subject)) {
            throw new AuthorizationException('You can review only your own subjects.');
        }
    }

    public function submit(LessonVideo $video, User $user): void
    {
        if (! in_array($video->status, ['ready', 'changes_requested'], true) || ! $video->output) {
            throw ValidationException::withMessages(['video' => 'Build the video before sending it for review.']);
        }
        $video->update(['status' => 'in_review', 'updated_by' => $user->id]);
        $video->decisions()->create(['version' => $video->version, 'decision' => 'submitted', 'user_id' => $user->id]);
    }

    public function note(LessonVideo $video, User $user, float $at, string $text): void
    {
        $this->authorize($user, $video);
        $segment = $video->segmentAt($at);
        $video->notes()->create(['segment_key' => $segment['key'] ?? null, 'at_seconds' => $at, 'note' => $text, 'user_id' => $user->id]);
    }

    public function decide(LessonVideo $video, User $user, bool $approve, ?string $comment): void
    {
        $this->authorize($user, $video);
        if ($video->status !== 'in_review') {
            throw ValidationException::withMessages(['video' => 'This video is not waiting for review.']);
        }
        if ($approve) {
            $problems = [];
            if ($video->sample) {
                $problems[] = 'it uses the sample voice — connect a voice and rebuild';
            }
            if ($video->script->status !== ReviewStatus::Approved) {
                $problems[] = 'the lesson script is not approved';
            }
            $unapproved = collect($video->plan ?? [])->where('type', 'scene')->filter(fn ($s) => isset($s['scene_index']))
                ->filter(fn ($s) => LessonScene::query()->where('content_item_id', $video->content_item_id)->where('scene_index', $s['scene_index'])->value('status') !== 'approved')
                ->pluck('label');
            if ($unapproved->isNotEmpty()) {
                $problems[] = 'these scenes are not approved: '.$unapproved->implode(', ');
            }
            if ($video->notes()->whereNull('resolved_at')->exists()) {
                $problems[] = 'some notes are still open';
            }
            if ($problems) {
                throw ValidationException::withMessages(['video' => 'Cannot approve yet: '.implode('; ', $problems).'.']);
            }
        } elseif (trim((string) $comment) === '' && ! $video->notes()->whereNull('resolved_at')->exists()) {
            throw ValidationException::withMessages(['comment' => 'Add a note at the moment that needs changing, or a comment.']);
        }
        DB::transaction(function () use ($video, $user, $approve, $comment) {
            $video->update(['status' => $approve ? 'approved' : 'changes_requested']);
            $video->decisions()->create(['version' => $video->version, 'decision' => $approve ? 'approved' : 'changes_requested', 'comment' => $comment, 'user_id' => $user->id]);
        });
    }
}
