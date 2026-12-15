<?php

namespace Tests\Feature\Pilots;

use App\Models\Exam;
use App\Models\Pilot;
use App\Models\Student;
use App\Models\User;
use App\Services\Outcomes\Outcomes;
use App\Services\Pilots\DemoPilot;
use App\Services\Pilots\GateThree;
use App\Services\Pilots\PilotReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sprint 15D: the pilot report, the demo pilot and the Gate 3 rehearsal. */
class PilotReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_pilot_produces_a_full_report_and_a_gate_3_rehearsal(): void
    {
        Exam::query()->create(['name' => 'NEET UG', 'code' => 'neet-ug', 'is_active' => true]);
        $hq = User::factory()->hqAdmin()->create();
        $this->actingAs($hq)->post('/hq/pilots/demo')->assertRedirect();
        $pilot = Pilot::query()->where('demo', true)->sole();
        $this->assertSame(60, $pilot->students()->count());

        $r = app(PilotReport::class)->build($pilot);
        $this->assertSame(40, $r['learning']['pilot']['students']);
        $this->assertSame(20, $r['learning']['comparison']['students']);
        $this->assertGreaterThan($r['learning']['comparison']['median_gain'], $r['learning']['pilot']['median_gain']);
        $this->assertCount(3, $r['dose']['thirds']);
        $this->assertGreaterThan($r['dose']['thirds'][0]['median_gain'], $r['dose']['thirds'][2]['median_gain']); // more time, more gain
        $this->assertSame(['four_plus_days', 'median_hours', 'median_gain', 'chapters_strong', 'feedback'], array_column($r['criteria'], 'key'));
        $this->assertNull(collect($r['criteria'])->firstWhere('key', 'chapters_strong')['met']); // the demo has no practice answers: honestly "not measured"
        $this->assertSame(['student' => 30, 'parent' => 18, 'lecturer' => 2], array_map(fn ($x) => $x['answers'], $r['feedback']['by_role']));
        $this->assertGreaterThan(0, $r['stopped']['count']);
        $this->assertStringNotContainsString('Demo student', json_encode($r)); // nobody is named

        $gate = app(GateThree::class)->check($pilot, $r);
        $this->assertTrue($gate['rehearsal']);
        $this->assertFalse($gate['passed']); // no Gate 1 decision, no restore drill yet
        $this->assertSame(8, count($gate['items']));

        $this->get("/hq/pilots/{$pilot->id}/report")->assertOk()->assertInertia(fn ($p) => $p->component('hq/pilots/report')->has('gate.items', 8));
        $pdf = $this->get("/hq/pilots/{$pilot->id}/report.pdf")->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));

        // Demo students never count in real outcomes; removal leaves nothing behind.
        $this->assertSame(0, app(Outcomes::class)->students()->count());
        $this->post('/hq/pilots/demo', ['remove' => true])->assertRedirect('/hq/pilots');
        $this->assertSame(0, Pilot::query()->count());
        $this->assertSame(0, Student::query()->where('phone', 'like', DemoPilot::PHONE_PREFIX.'%')->count());
        $this->actingAs(User::factory()->create())->post('/hq/pilots/demo')->assertForbidden();
    }
}
