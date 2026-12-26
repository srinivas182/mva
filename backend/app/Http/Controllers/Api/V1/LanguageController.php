<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Languages\Languages;
use App\Services\Languages\Translator;
use Illuminate\Http\JsonResponse;

/** Sprint 24D: the languages students can choose, and the app words for one (public, cached by the app). */
class LanguageController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['languages' => collect(Languages::available())->map(fn ($name, $code) => ['code' => $code, 'name' => $name])->values()]);
    }

    public function strings(string $code): JsonResponse
    {
        abort_unless(Languages::supports($code) && $code !== 'en', 404);

        return response()->json(['language' => $code, 'strings' => Translator::strings($code)]);
    }
}
