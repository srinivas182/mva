<?php

namespace Tests\Feature\Security;

use App\Enums\PortalRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Security\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Sprint 8C: two-step sign-in, required for staff, security headers, the audit log and HQ → Team. */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function otp(User $u): string
    {
        return (new Google2FA)->getCurrentOtp((string) $u->fresh()->two_factor_secret);
    }

    private function enable(User $u): array
    {
        $this->actingAs($u)->post('/settings/two-factor')->assertRedirect();
        $this->actingAs($u)->post('/settings/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->actingAs($u)->post('/settings/two-factor/confirm', ['code' => $this->otp($u)])->assertSessionHas('success');
        Cache::flush(); // the setup code may be used again in this test's sign-in step

        return session('two_factor.codes');
    }

    public function test_two_step_sign_in_needs_a_fresh_code_or_a_recovery_code(): void
    {
        $u = User::factory()->hqAdmin()->create(['email' => 'hq@example.test', 'password' => 'local-pass-123']);
        $codes = $this->enable($u);
        $this->assertCount(8, $codes);
        $this->assertTrue(TwoFactor::enabled($u->fresh()));
        $this->assertStringNotContainsString($codes[0], (string) \DB::table('users')->value('two_factor_recovery_codes')); // only hashes, encrypted
        auth()->logout();

        $this->post('/login', ['email' => 'hq@example.test', 'password' => 'local-pass-123'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest(); // the password alone does not sign in
        $this->post('/two-factor-challenge', ['code' => '123456'])->assertSessionHasErrors('code');
        $code = $this->otp($u);
        $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($u);
        auth()->logout();

        $this->post('/login', ['email' => 'hq@example.test', 'password' => 'local-pass-123']);
        $this->post('/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code'); // a code works once
        $this->post('/two-factor-challenge', ['recovery_code' => strtolower($codes[3])])->assertRedirect('/dashboard');
        auth()->logout();
        $this->post('/login', ['email' => 'hq@example.test', 'password' => 'local-pass-123']);
        $this->post('/two-factor-challenge', ['recovery_code' => $codes[3]])->assertSessionHasErrors('recovery_code'); // recovery codes work once
        $this->assertSame(7, count($u->fresh()->two_factor_recovery_codes));
        $this->assertTrue(AuditLog::query()->where('action', 'user.two_factor_failed')->exists());
    }

    public function test_staff_must_set_it_up_when_required(): void
    {
        config(['mva.require_two_factor' => true]);
        $u = User::factory()->hqAdmin()->create();
        $this->actingAs($u)->get('/hq/billing')->assertRedirect('/settings/two-factor');
        $this->actingAs($u)->get('/review')->assertRedirect('/settings/two-factor');
        $this->actingAs($u)->get('/settings/two-factor')->assertOk();
        $this->enable($u);
        $this->actingAs($u->fresh())->get('/hq/billing')->assertOk();
    }

    public function test_pages_carry_security_headers_and_inline_scripts_their_nonce(): void
    {
        $r = $this->get('/')->assertOk();
        $csp = $r->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9]+)'/", $csp);
        preg_match("/'nonce-([A-Za-z0-9]+)'/", $csp, $m);
        $this->assertSame(substr_count($r->getContent(), '<script'), substr_count($r->getContent(), 'nonce="'.$m[1].'"')); // every script tag
        foreach (["object-src 'none'", "frame-ancestors 'self'", "base-uri 'self'"] as $rule) {
            $this->assertStringContainsString($rule, $csp);
        }
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);
        $r->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->get('/api/v1/health')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_staff_changes_are_audited_without_secrets(): void
    {
        $u = User::factory()->hqAdmin()->create();
        $this->actingAs($u)->post('/hq/referrals/settings', ['on' => true])->assertSessionHasErrors(); // refused: not recorded
        $this->assertFalse(AuditLog::query()->where('action', 'like', 'staff.%')->exists());
        $this->actingAs($u)->post('/hq/billing/settings', ['trial_days' => 7, 'enforce' => true, 'autopay' => false, 'bank' => '', 'invoice_prefix' => 'MVA',
            'seller' => ['legal_name' => 'MCSpoorthi IT Solutions Private Limited', 'address' => 'Chintamani', 'gstin' => '29ABCDE1234F1Z5', 'state' => 'Karnataka']])->assertSessionHasNoErrors();
        $log = AuditLog::query()->where('action', 'staff.hq.billing.settings')->sole();
        $this->assertSame($u->id, $log->actor_id);
        $this->assertSame('7', $log->meta['fields']['trial_days']);
        $this->assertSame('(changed)', $log->meta['fields']['seller']); // nested and secret values are never stored
        $this->assertStringNotContainsString('29ABCDE1234F1Z5', json_encode($log->meta));
        $this->actingAs($u)->get('/hq/audit?what=billing')->assertOk()->assertInertia(fn ($p) => $p->component('hq/audit/index')->where('rows.0.action', 'staff.hq.billing.settings'));
    }

    public function test_hq_adds_and_removes_staff_with_a_set_password_link(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->post('/hq/team', ['name' => 'Physics Expert', 'email' => 'p@example.test', 'role' => 'subject_expert', 'subjects' => []])->assertSessionHasErrors('subjects');
        $this->actingAs($admin)->post('/hq/team', ['name' => 'Physics Expert', 'email' => 'P@example.test', 'role' => 'subject_expert', 'subjects' => ['Physics']])
            ->assertSessionHas('team.link');
        $expert = User::query()->where('email', 'p@example.test')->sole();
        $this->assertSame([PortalRole::SubjectExpert, ['Physics']], [$expert->role, $expert->expert_subjects]);
        $this->assertStringContainsString('/reset-password/', session('team.link')['url']);

        $this->actingAs($admin)->delete("/hq/team/{$admin->id}")->assertSessionHasErrors('user'); // not yourself
        $this->actingAs($admin)->post("/hq/team/{$admin->id}", ['name' => $admin->name, 'role' => 'subject_expert', 'subjects' => ['Physics']])->assertSessionHasErrors('user'); // keep one admin
        $this->actingAs($admin)->delete("/hq/team/{$expert->id}")->assertSessionHas('success');
        $this->assertNull($expert->fresh()->role);
        $this->actingAs($expert->fresh())->get('/review')->assertForbidden();
        $this->actingAs($admin)->get('/hq/team')->assertOk()->assertInertia(fn ($p) => $p->has('people', 1));
    }
}
