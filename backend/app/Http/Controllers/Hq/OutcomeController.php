<?php

namespace App\Http\Controllers\Hq;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Partner;
use App\Models\Sponsorship;
use App\Models\StudentProfile;
use App\Services\Outcomes\Outcomes;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Sprint 15B: HQ → Outcomes. Groups of students only, never a ranking. */
class OutcomeController extends Controller
{
    public function index(Request $request, Outcomes $outcomes): Response
    {
        $f = $request->validate([
            'exam' => ['nullable', Rule::in(['neet', 'jee'])],
            'partner' => ['nullable', 'integer'],
            'sponsor' => ['nullable', 'integer'],
            'cohort' => ['nullable', 'date_format:Y-m'],
            'weeks' => ['nullable', 'integer', Rule::in([4, 8, 12, 26])],
        ]);

        return Inertia::render('hq/outcomes', [
            'filters' => $f,
            'report' => $outcomes->report(array_filter($f), (int) ($f['weeks'] ?? 8)),
            'options' => [
                'colleges' => Partner::query()->whereIn('id', Batch::query()->select('partner_id'))->orderBy('name')->get(['id', 'name']),
                'sponsors' => Partner::query()->whereIn('id', Sponsorship::query()->select('sponsor_id'))->orderBy('name')->get(['id', 'name']),
                'cohorts' => StudentProfile::query()->whereNotNull('onboarded_at')->pluck('onboarded_at')
                    ->map(fn ($d) => $d->timezone('Asia/Kolkata')->format('Y-m'))->unique()->sortDesc()->values(),
            ],
        ]);
    }
}
