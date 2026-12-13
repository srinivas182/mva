<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Services\Learning\Doubts;
use App\Services\Learning\Teachers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → AI teachers: each teacher's narration voice and HeyGen avatar, and the daily question limit. */
class TeacherController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('hq/teachers/index', [
            'teachers' => array_values(Teachers::all()),
            'dailyLimit' => (int) AppSetting::get('doubts.daily_limit', Doubts::DEFAULT_DAILY_LIMIT),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = ['daily_limit' => ['required', 'integer', 'between:1,200']];
        foreach (Teachers::KEYS as $key) {
            $rules["media.{$key}.voice"] = ['nullable', 'string', 'max:80'];
            $rules["media.{$key}.avatar_id"] = ['nullable', 'string', 'max:120'];
            $rules["media.{$key}.heygen_voice_id"] = ['nullable', 'string', 'max:120'];
        }
        $data = $request->validate($rules);
        Teachers::save($data['media'] ?? []);
        AppSetting::put('doubts.daily_limit', (int) $data['daily_limit']);

        return back()->with('success', 'Saved. New videos use these voices and avatars; rebuild a video to update it.');
    }
}
