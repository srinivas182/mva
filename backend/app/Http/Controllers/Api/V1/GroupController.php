<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StudyGroup;
use App\Services\College\Groups;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sprint 10D: study groups in the student app. */
class GroupController extends Controller
{
    public function __construct(private readonly Groups $groups) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->groups->index($request->user()));
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'min:3', 'max:40']]);
        $g = $this->groups->createFriends($request->user(), $d['name']);

        return response()->json(['id' => $g->id, 'code' => $g->code]);
    }

    public function join(Request $request): JsonResponse
    {
        $d = $request->validate(['code' => ['required_without:group_id', 'nullable', 'string', 'max:20'], 'group_id' => ['nullable', 'integer'], 'nickname' => ['required_with:group_id', 'nullable', 'string', 'max:24']]);
        $g = isset($d['group_id'])
            ? $this->groups->joinOpen($request->user(), StudyGroup::query()->findOrFail($d['group_id']), $d['nickname'])
            : $this->groups->joinFriends($request->user(), $d['code']);

        return response()->json(['id' => $g->id]);
    }

    public function show(Request $request, StudyGroup $group): JsonResponse
    {
        return response()->json($this->groups->show($request->user(), $group));
    }

    public function post(Request $request, StudyGroup $group): JsonResponse
    {
        $d = $request->validate(['kind' => ['required', 'in:preset,cheer,share,chat'], 'preset' => ['nullable', 'string', 'max:16'], 'post_id' => ['nullable', 'integer'],
            'question_id' => ['nullable', 'integer'], 'content_item_id' => ['nullable', 'integer'], 'card' => ['nullable', 'integer', 'min:0'], 'member_id' => ['nullable', 'integer'], 'text' => ['nullable', 'string', 'max:300']]);
        $this->groups->post($request->user(), $group, $d);

        return response()->json($this->groups->show($request->user(), $group));
    }

    public function studying(Request $request, StudyGroup $group): JsonResponse
    {
        $d = $request->validate(['on' => ['required', 'boolean']]);
        $this->groups->studying($request->user(), $group, $d['on']);

        return response()->json($this->groups->show($request->user(), $group));
    }

    public function goal(Request $request, StudyGroup $group): JsonResponse
    {
        $d = $request->validate(['kind' => ['required', 'in:questions,minutes'], 'target' => ['required', 'integer', 'between:10,5000']]);
        $this->groups->setGoal($request->user(), $group, $d['kind'], $d['target']);

        return response()->json($this->groups->show($request->user(), $group));
    }

    public function challenge(Request $request, StudyGroup $group): JsonResponse
    {
        return response()->json($this->groups->challenge($request->user(), $group));
    }

    public function answer(Request $request, StudyGroup $group): JsonResponse
    {
        $d = $request->validate(['question_id' => ['required', 'integer'], 'answer' => ['present']]);

        return response()->json($this->groups->answerChallenge($request->user(), $group, $d['question_id'], $d['answer']));
    }

    public function report(Request $request, StudyGroup $group): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string'], 'post_id' => ['nullable', 'integer'], 'member_id' => ['nullable', 'integer']]);
        $this->groups->report($request->user(), $group, $d);

        return response()->json(['ok' => true, 'message' => 'Thank you. Our team will look at it.']);
    }

    public function block(Request $request, StudyGroup $group): JsonResponse
    {
        $d = $request->validate(['member_id' => ['required', 'integer']]);
        $this->groups->block($request->user(), $group, $d['member_id']);

        return response()->json($this->groups->show($request->user(), $group));
    }

    public function leave(Request $request, StudyGroup $group): JsonResponse
    {
        $this->groups->leave($request->user(), $group);

        return response()->json($this->groups->index($request->user()));
    }
}
