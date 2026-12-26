<?php

namespace Tests\Feature\Identity;

use App\Models\AuditLog;
use App\Models\Student;
use App\Services\Identity\Retention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 25C (DPDP): unused accounts are told, then deleted after 48 hours unless the student comes back. */
class RetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_unused_accounts_get_a_notice_then_go_and_coming_back_cancels(): void
    {
        $old = Student::create(['phone' => '+919811111111', 'consent_state' => 'granted', 'name' => 'Old']);
        $back = Student::create(['phone' => '+919822222222', 'consent_state' => 'granted', 'name' => 'Comes back']);
        $active = Student::create(['phone' => '+919833333333', 'consent_state' => 'granted', 'name' => 'Active']);
        Student::query()->whereKey([$old->id, $back->id])->update(['last_seen_at' => now()->subYears(3)->subDay()]);
        $active->forceFill(['last_seen_at' => now()->subMonth()])->save();
        DB::table('otp_challenges')->insert(['phone' => '+919800000000', 'code_hash' => 'x', 'channel' => 'sms', 'purpose' => 'login', 'device_uid' => 'd', 'expires_at' => now()->subDays(40), 'last_sent_at' => now()->subDays(40), 'created_at' => now()->subDays(40), 'updated_at' => now()->subDays(40)]);
        AuditLog::query()->insert(['actor_type' => 'system', 'action' => 'old', 'created_at' => now()->subYears(2)->subDay()]);
        AuditLog::query()->insert(['actor_type' => 'system', 'action' => 'recent', 'created_at' => now()->subMonths(13)]);

        $r = app(Retention::class)->run();
        $this->assertSame(['noticed' => 2, 'deleted' => 0, 'codes' => 1, 'logs' => 1], $r);
        $this->assertTrue(AuditLog::where('action', 'recent')->exists()); // kept at least a year

        // One student signs in within the 48 hours: the deletion is cancelled.
        Sanctum::actingAs($back, ['study']);
        $this->getJson('/api/v1/me')->assertOk();
        $this->assertNull($back->fresh()->retention_notice_at);

        $this->travel(49)->hours();
        $r = app(Retention::class)->run();
        $this->assertSame(1, $r['deleted']);
        $this->assertSame('deleted', $old->fresh()->status);
        $this->assertSame('Comes back', $back->fresh()->name);
        $this->assertSame('Active', $active->fresh()->name);
    }
}
