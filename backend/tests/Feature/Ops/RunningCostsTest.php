<?php

namespace Tests\Feature\Ops;

use App\Models\User;
use App\Services\Costs\UnitEconomics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Sprint 25D: the three-year running-cost plan and the import templates. */
class RunningCostsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_plan_prices_each_year_and_year_one_is_funded_by_hq(): void
    {
        $plan = app(UnitEconomics::class)->plan();
        [$y1, $y2, $y3] = $plan['years'];
        $this->assertSame(0, $y1['month_income']); // free for target colleges
        $this->assertSame($y1['month_bill'], $y1['month_gap']);
        $this->assertGreaterThan(0, $y1['per_student']['ai']);
        $this->assertGreaterThan($y2['per_student']['servers'], $y1['per_student']['servers']); // servers spread over more students
        $this->assertGreaterThan(0, $y3['month_income']);
        $this->assertEqualsWithDelta($y1['per_student_total'] * $y1['students'], $y1['month_bill'], $y1['students'] * 0.01); // rounding to paise

        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->get('/hq/economics')->assertOk()->assertInertia(fn ($p) => $p->has('plan.years', 3));
    }

    public function test_hq_downloads_import_templates_and_skipped_lines_are_counted(): void
    {
        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->get('/hq/admission/templates/closing-ranks')->assertOk()->assertDownload('mva-closing-ranks-template.csv');
        $this->actingAs($hq)->get('/hq/admission/templates/secrets')->assertNotFound();

        $csv = "institute,course,category,closing_rank\nA College,MBBS,GM,\"1,450\"\n,MBBS,GM,900\nB College,MBBS,OBC,\n";
        $file = UploadedFile::fake()->createWithContent('kea.csv', $csv);
        $this->actingAs($hq)->post('/hq/admission/closing', ['counselling' => 'kea', 'year' => 2026, 'file' => $file])
            ->assertSessionHas('success', 'Imported 1 closing ranks. Skipped 2 lines without an institute or rank.');
    }
}
