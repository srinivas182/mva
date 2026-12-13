<?php

namespace Tests\Feature\Hq;

use App\Enums\ContentType;
use App\Enums\ReviewStatus;
use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\Exam;
use App\Models\Integration;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\TopicGroup;
use App\Models\Unit;
use App\Models\UsageEvent;
use App\Models\User;
use App\Services\AiMediaClient;
use App\Services\Costs\UnitEconomics;
use App\Services\Costs\Usage;
use App\Services\Costs\VideoCosts;
use App\Services\Integrations\Catalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntegrationsAndCostsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ai_media.url' => 'http://ai.test']);
        $this->admin = User::factory()->hqAdmin()->create();
    }

    public function test_hq_connects_ai_and_the_key_goes_with_every_ai_call(): void
    {
        Http::fake([
            'ai.test/v1/ai/test' => Http::response(['ok' => true, 'message' => 'Connected to claude-haiku-5-5.']),
            'ai.test/v1/ai/status' => Http::response(['provider' => 'anthropic:claude-haiku-5-5', 'offline' => false]),
        ]);
        $this->actingAs($this->admin)->post('/hq/integrations', ['service' => 'ai:anthropic', 'model' => 'gpt-9'])->assertSessionHasErrors('model');
        $this->actingAs($this->admin)->post('/hq/integrations', ['service' => 'ai:anthropic', 'model' => 'claude-haiku-5-5'])->assertSessionHasErrors('api_key');
        $this->actingAs($this->admin)->post('/hq/integrations', ['service' => 'ai:anthropic', 'api_key' => 'sk-ant-secret-9876', 'model' => 'claude-haiku-5-5'])
            ->assertSessionHas('success', 'AI (Claude): Connected to claude-haiku-5-5.');
        Http::assertSent(fn (Request $r) => $r->url() === 'http://ai.test/v1/ai/test' && $r->hasHeader('X-AI-Key', 'sk-ant-secret-9876') && $r->hasHeader('X-AI-Model', 'claude-haiku-5-5'));

        $page = $this->actingAs($this->admin)->get('/hq/integrations')->assertOk();
        $this->assertStringNotContainsString('sk-ant-secret', $page->getContent());
        $page->assertInertia(fn ($p) => $p->where('forms.0.health.ok', true)->where('features.1.state', 'on'));

        $this->actingAs(User::factory()->expert(['Physics'])->create())->get('/hq/integrations')->assertForbidden();
    }

    public function test_sample_mode_off_locks_ai_content_and_narrated_videos_until_connected(): void
    {
        $topic = Topic::create(['unit_id' => Unit::create(['subject_id' => Subject::create(['exam_id' => Exam::create(['code' => 'NEET', 'name' => 'NEET UG'])->id, 'name' => 'Physics', 'position' => 1])->id, 'label' => 'Unit 9', 'title' => 'Optics', 'position' => 1])->id, 'title' => 'Lens', 'position' => 1]);
        $this->assertSame('sample', collect(Catalogue::features())->firstWhere('key', 'content_ai')['state']);
        $this->actingAs($this->admin)->post('/hq/integrations/sample-mode', ['on' => false])->assertSessionHas('success');
        $this->assertSame('locked', collect(Catalogue::features())->firstWhere('key', 'content_ai')['state']);

        $this->actingAs($this->admin)->from('/hq/exams')->post('/hq/generation', ['topic_ids' => [$topic->id]])
            ->assertRedirect('/hq/exams')->assertSessionHas('error', 'Connect AI on HQ → Integrations first, or turn sample mode back on.');
        $group = TopicGroup::create(['subject' => 'Physics', 'title' => 'Lens']);
        $script = ContentItem::create(['topic_group_id' => $group->id, 'type' => ContentType::LessonScript, 'status' => ReviewStatus::Approved, 'body' => ['scenes' => []]]);
        $this->actingAs($this->admin)->postJson("/lessons/{$script->id}/video")->assertStatus(423)->assertJson(['code' => 'feature_locked', 'message' => 'Connect Narration voice on HQ → Integrations first, or turn sample mode back on.']);

        // Connected (and not failing) unlocks it.
        Integration::create(['kind' => 'ai', 'provider' => 'anthropic', 'credentials' => ['api_key' => 'k'], 'settings' => ['model' => 'claude-sonnet-5-5'], 'is_active' => true, 'last_check_ok' => true]);
        $this->assertNull(Catalogue::blockedReason('content_ai'));
        Integration::first()->update(['last_check_ok' => false]);
        $this->assertNotNull(Catalogue::blockedReason('content_ai'));
    }

    public function test_whatsapp_and_sms_are_tested_by_sending_a_code_to_hq(): void
    {
        Http::fake([
            'graph.facebook.com/v21.0/100100100100100?*' => Http::response(['verified_name' => 'Mayura Virtual Academy', 'display_phone_number' => '+91 80000 00000']),
            'graph.facebook.com/v21.0/100100100100100/messages' => Http::response(['messages' => [['id' => 'w']]]),
            'control.msg91.com/*' => Http::response(['type' => 'success']),
        ]);
        $this->actingAs($this->admin)->post('/hq/integrations', ['service' => 'whatsapp:meta', 'api_key' => 'wa', 'phone_number_id' => 'abc'])->assertSessionHasErrors('phone_number_id');
        $this->actingAs($this->admin)->post('/hq/integrations', ['service' => 'whatsapp:meta', 'api_key' => 'wa', 'phone_number_id' => '100100100100100', 'otp_template' => 'mva_otp'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $wa = Integration::firstWhere('kind', 'whatsapp');
        $this->actingAs($this->admin)->postJson("/hq/integrations/{$wa->id}/test")->assertJsonValidationErrors('phone');
        $this->actingAs($this->admin)->postJson("/hq/integrations/{$wa->id}/test", ['phone' => '9876543210'])
            ->assertJson(['ok' => true, 'message' => 'Test code sent to +9198•••••210 from Mayura Virtual Academy (+91 80000 00000). Check it arrived.']);
        $this->assertSame(1.0, UsageEvent::where('unit', 'whatsapp_auth')->value('quantity'), 'sent messages are metered');

        $this->actingAs($this->admin)->post('/hq/integrations', ['service' => 'sms:msg91', 'api_key' => 'm', 'otp_template_id' => 't1']);
        $sms = Integration::firstWhere('kind', 'sms');
        $this->actingAs($this->admin)->postJson("/hq/integrations/{$sms->id}/test", ['phone' => '9876543210'])->assertJson(['ok' => true]);
        $this->actingAs($this->admin)->post("/hq/integrations/{$sms->id}/toggle");
        $this->assertFalse($sms->fresh()->is_active);
        $this->actingAs($this->admin)->postJson("/hq/integrations/{$sms->id}/test", ['phone' => '9876543210'])->assertJson(['ok' => false, 'message' => 'Switch it on first.']);
    }

    public function test_ai_tokens_are_metered_for_production_and_per_student(): void
    {
        $usage = json_encode(['claude-sonnet-5-5' => ['input_tokens' => 1000, 'output_tokens' => 200]]);
        Http::fake(['ai.test/v1/ai/status' => Http::response(['provider' => 'x', 'offline' => false], 200, ['X-AI-Usage' => $usage])]);
        $ai = app(AiMediaClient::class);
        $ai->status();
        $ai->status();
        $student = Student::create(['phone' => '+919876543210']);
        $ai->forStudent($student->id)->status();

        $this->assertSame(2000.0, UsageEvent::where(['purpose' => 'production', 'unit' => 'tokens_in'])->value('quantity'));
        $this->assertSame(200.0, UsageEvent::where(['purpose' => 'student', 'unit' => 'tokens_out', 'student_id' => $student->id])->value('quantity'));
        // 2,000 in + 400 out on Sonnet 5.5 at $2 / $10 per million and ₹86 per $.
        $line = collect(app(UnitEconomics::class)->measured()['breakdown']);
        $this->assertEqualsWithDelta((2000 * 2 + 0) / 1e6 * 86, $line->first(fn ($b) => $b['purpose'] === 'production' && $b['unit'] === 'tokens_in')['rupees_30d'], 0.01);
    }

    public function test_bunny_cost_card_shows_month_balance_per_student_and_low_balance(): void
    {
        Integration::create(['kind' => 'video_account', 'provider' => 'bunny', 'credentials' => ['api_key' => 'acct'], 'settings' => [], 'is_active' => true]);
        AppSetting::put('video.provider', 'bunny');
        Http::fake([
            'api.bunny.net/billing' => Http::response(['ThisMonthCharges' => 12.5, 'Balance' => 20]),
            'api.bunny.net/statistics*' => Http::response(['TotalBandwidthUsed' => 250_000_000_000]),
        ]);
        foreach (range(1, 4) as $i) {
            Student::create(['phone' => "+91987654321{$i}", 'last_seen_at' => now()]);
        }
        $c = app(VideoCosts::class)->summary();
        $this->assertSame(['bunny', 1075, 1720, 4, 268.75], [$c['provider'], $c['month_inr'], $c['balance_inr'], $c['active_students'], $c['per_student_inr']]);
        $this->assertStringContainsString('balance is low', $c['warning']);

        $this->artisan('mva:sync-usage', ['--date' => '2026-12-12'])->expectsOutputToContain('bunny')->assertSuccessful();
        $this->assertSame(250.0, UsageEvent::where(['category' => 'video', 'provider' => 'bunny'])->whereDate('day', '2026-12-12')->value('quantity'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'statistics') && $r->hasHeader('AccessKey', 'acct'));

        $this->actingAs($this->admin)->get('/dashboard')->assertOk()->assertInertia(fn ($p) => $p->where('videoCost.month_inr', 1075));
    }

    public function test_vdocipher_usage_is_read_from_its_daily_csv_and_bundle_left_is_tracked(): void
    {
        $this->assertSame(1.5, VideoCosts::gbFromCsv("video_id,title,bandwidth\nv1,Lens,1000000000\nv2,Cell,500000000\n"));
        $this->assertSame(2.25, VideoCosts::gbFromCsv("id,Bandwidth (GB)\na,2\nb,0.25"));
        $this->assertSame(0.0, VideoCosts::gbFromCsv('nothing'));

        Integration::create(['kind' => 'video_host', 'provider' => 'vdocipher', 'credentials' => ['api_key' => 'v'], 'settings' => [], 'is_active' => true]);
        AppSetting::put('video.provider', 'vdocipher');
        AppSetting::put('vdocipher.plan', ['bundle_gb' => 1000, 'price_usd' => 149, 'started_on' => now()->subDays(20)->toDateString()]);
        Http::fake(['dev.vdocipher.com/api/account/video-usage' => Http::response("video_id,bandwidth\nv1,30000000000\n")]);
        foreach (range(1, 14) as $d) {
            $this->artisan('mva:sync-usage', ['--date' => now()->subDays($d)->toDateString()])->assertSuccessful();
        }
        $c = app(VideoCosts::class)->summary();
        $this->assertSame(580.0, $c['bundle_left_gb']); // 1000 − 14 × 30
        $this->assertSame(now()->addDays(19)->toDateString(), $c['runs_out_on']);
        $this->assertStringContainsString('runs out within 30 days', $c['warning']);
    }

    public function test_unit_economics_gives_the_highest_commission_that_keeps_the_target(): void
    {
        $r = app(UnitEconomics::class)->calculate(array_merge(UnitEconomics::DEFAULTS, [
            'price_inr' => 500, 'gst_pct' => 18, 'gateway_pct' => 2, 'refunds_pct' => 0, 'target_margin_pct' => 30,
            'ai_tokens_in' => 0, 'ai_tokens_out' => 0, 'whatsapp_auth' => 0, 'whatsapp_utility' => 0, 'sms' => 0,
            'video_gb' => 2, 'video_inr_per_gb' => 2.5, 'servers_inr_month' => 10000, 'expected_students' => 1000, 'team_inr_month' => 0,
        ]));
        // Net 423.73; gateway 10; costs 5 + 10 = 15; margin 398.73; target 127.12 → commission ≤ 271.61 / 423.73 = 64.1%.
        $this->assertSame(423.73, $r['net']);
        $this->assertSame(398.73, $r['margin']);
        $this->assertSame(64.1, $r['max_commission_pct']);
        $fifty = collect($r['examples'])->firstWhere('pct', 50.0);
        $this->assertSame(211.86, $fifty['commission'], '50% of net, not of the ₹500 price');

        $this->actingAs($this->admin)->get('/hq/economics')->assertOk()->assertInertia(fn ($p) => $p->component('hq/economics/index')->has('result.costs', 6));
        $this->actingAs($this->admin)->post('/hq/economics/assumptions', array_merge(UnitEconomics::DEFAULTS, ['gst_pct' => 180]))->assertSessionHasErrors('gst_pct');
        $this->actingAs($this->admin)->post('/hq/economics/rates', [
            'usd_inr' => 85, 'ai' => ['claude-sonnet-5-5' => ['in' => 2, 'out' => 10]], 'message' => ['whatsapp_auth' => 0.13, 'whatsapp_utility' => 0.16, 'sms' => 0.18],
            'voice_per_million_chars' => 1300, 'presenter_per_minute' => null, 'render_per_hour' => 20,
        ])->assertSessionHasNoErrors();
        Usage::add('voice', 'production', 'azure', 'characters', 500000, 'video:1');
        $this->assertEqualsWithDelta(650.0, app(UnitEconomics::class)->measured()['production_year'], 0.01);
    }
}
