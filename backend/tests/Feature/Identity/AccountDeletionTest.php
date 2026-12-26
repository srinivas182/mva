<?php

namespace Tests\Feature\Identity;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Models\WellbeingCheckin;
use App\Models\WhatsappState;
use App\Services\Identity\AccountDeletion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Sprint 8E: account deletion, the public legal pages and the store reviewers' sign-in. */
class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private array $device = ['uid' => 'install-dddddddd', 'platform' => 'android', 'model' => 'Redmi 12C'];

    private function signIn(string $number = '9876543210', ?string $code = null): array
    {
        $this->travel(13)->minutes();
        $c = $this->postJson('/api/v1/auth/otp', ['phone' => $number, 'device' => $this->device])->assertOk()->json();
        $code ??= Cache::get('dev-otp:+91'.$number);

        return $this->postJson('/api/v1/auth/verify', ['challenge_id' => $c['challenge_id'], 'code' => $code, 'device' => $this->device])->assertOk()->json();
    }

    public function test_a_student_can_delete_their_account_and_payments_are_kept_without_identity(): void
    {
        $res = $this->signIn();
        $student = Student::firstOrFail();
        $student->update(['name' => 'Asha']);
        Payment::create(['student_id' => $student->id, 'amount_paise' => 49900, 'status' => 'paid', 'paid_at' => now()]);

        $this->withToken($res['token'])->postJson('/api/v1/account/delete', ['confirm' => 'yes'])->assertJsonValidationErrors('confirm');
        $this->withToken($res['token'])->postJson('/api/v1/account/delete', ['confirm' => 'DELETE'])->assertOk()->assertJson(['deleted' => true]);

        $student->refresh();
        $this->assertSame('deleted', $student->status);
        $this->assertSame('deleted-'.$student->id, $student->phone);
        $this->assertNull($student->name);
        $this->assertSame(0, $student->tokens()->count(), 'signed out everywhere');
        $this->assertSame(1, Payment::where('student_id', $student->id)->count(), 'payments stay for GST records');
        $this->assertSame(0, \DB::table('otp_challenges')->where('phone', '+919876543210')->count());
        $this->assertTrue(AuditLog::where('action', 'student.deleted')->exists());

        // The old token no longer works, and the same number can start again as a new student.
        $this->app['auth']->forgetGuards();
        $this->withToken($res['token'])->getJson('/api/v1/me')->assertUnauthorized();
        $again = $this->signIn();
        $this->assertSame('consent', $again['student']['next']);
        $this->assertSame(2, Student::count());
    }

    public function test_deletion_reaches_every_feature_and_the_summary_lists_what_is_held(): void
    {
        $res = $this->signIn();
        $student = Student::firstOrFail();
        $student->update(['name' => 'Asha']);
        WellbeingCheckin::create(['student_id' => $student->id, 'day' => now()->toDateString(), 'mood' => 3, 'energy' => 2]);
        StudentBadge::create(['student_id' => $student->id, 'badge' => 'week_strong', 'earned_at' => now()]);
        WhatsappState::create(['student_id' => $student->id]);

        // Sprint 25C: the summary (DPDP right to know what is held).
        $summary = $this->withToken($res['token'])->getJson('/api/v1/account/data')->assertOk()->json();
        $this->assertSame('Asha', $summary['account']['name']);
        $this->assertSame(1, $summary['records']['wellbeing_checkins']);
        $this->assertSame(1, $summary['records']['student_badges']);
        $this->assertStringNotContainsString('9876543210', json_encode($summary)); // the number is masked

        $this->withToken($res['token'])->postJson('/api/v1/account/delete', ['confirm' => 'DELETE'])->assertOk();
        foreach (AccountDeletion::studentTables() as $table) {
            $this->assertSame(0, \DB::table($table)->where('student_id', $student->id)->count(), "{$table} still holds the student");
        }
    }

    public function test_the_legal_pages_play_store_links_to_are_public(): void
    {
        foreach (['/privacy', '/terms', '/refunds', '/contact', '/delete-account'] as $path) {
            $this->get($path)->assertOk()->assertSee('Mayura Virtual Academy', false);
        }
        $this->get('/delete-account')->assertSee('DELETE', false);
    }

    public function test_the_store_review_sign_in_is_off_unless_configured(): void
    {
        $this->postJson('/api/v1/auth/otp', ['phone' => '9000000001', 'device' => $this->device])->assertOk();
        $this->assertNotNull(Cache::get('dev-otp:+919000000001'), 'without settings it is an ordinary number');

        config(['mva.store_review.phone' => '9000000002', 'mva.store_review.code' => '246810']);
        $res = $this->signIn('9000000002', '246810');
        $this->assertArrayHasKey('token', $res);

        // A code that is not six digits switches it off again.
        config(['mva.store_review.code' => '12']);
        $this->travel(13)->minutes();
        $c = $this->postJson('/api/v1/auth/otp', ['phone' => '9000000002', 'device' => $this->device])->json();
        $this->postJson('/api/v1/auth/verify', ['challenge_id' => $c['challenge_id'], 'code' => '246810', 'device' => $this->device])->assertJsonValidationErrors('code');
    }
}
