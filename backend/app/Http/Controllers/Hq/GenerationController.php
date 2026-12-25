<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\Topic;
use App\Services\Content\ContentGenerator;
use App\Support\Levels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** HQ: start generation for one or more topics (e.g. the pilot chapter's topics). */
class GenerationController extends Controller
{
    public function store(Request $request, ContentGenerator $generator): RedirectResponse
    {
        $data = $request->validate([
            'topic_ids' => ['required', 'array', 'min:1', 'max:60'],
            'topic_ids.*' => ['integer', 'exists:topics,id'],
            'levels' => ['nullable', 'array'],
            'levels.*' => ['integer', 'between:1,'.Levels::MAX],
            'per_level' => ['nullable', 'integer', 'between:1,5'],
            'include_pack' => ['boolean'],
            'refresh_patterns' => ['boolean'],
            'video_set' => ['boolean'],
        ]);
        $topics = Topic::query()->whereIn('id', $data['topic_ids'])->get();
        foreach ($topics as $topic) {
            $generator->start($topic, $request->user(), $data);
        }

        return back()->with('success', "Generation started for {$topics->count()} topic(s). New content will appear in the review queue.");
    }
}
