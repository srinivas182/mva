<?php

namespace Tests\Feature\Identity;

use App\Models\Consent;
use App\Models\Student;
use App\Services\Identity\PrivacyNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConsentTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 13));
        $this->student = Student::create(['phone' => '+919876543210']);
        Sanctum::actingAs($this->student, ['study', 'download']);
    }

    private function consent(int $year, int $month = 6): TestResponse
    {
        return $this->postJson('/api/v1/consent', ['name' => 'Ravi Kumar', 'birth_year' => $year, 'birth_month' => $month, 'notice_version' => PrivacyNotice::VERSION, 'accept' => true]);
    }

    public function test_learning_is_locked_until_consent_and_adults_consent_themselves(): void
    {
        $this->getJson('/api/v1/consent/notice')->assertOk()->assertJson(['version' => PrivacyNotice::VERSION])->assertJsonStructure(['collected', 'purposes', 'promises']);
        $this->postJson('/api/v1/consent', ['name' => 'Ravi', 'birth_year' => 2007, 'birth_month' => 1, 'notice_version' => 'old', 'accept' => true])
            ->assertJsonValidationErrors(['notice_version' => 'The notice has changed']);
        $this->consent(2007, 1)->assertOk()->assertJson(['student' => ['minor' => false, 'consent_state' => 'granted', 'next' => 'onboarding']]);
        $c = Consent::first();
        $this->assertSame(['student', 'granted', PrivacyNotice::VERSION, 'in_app'], [$c->given_by, $c->status, $c->notice_version, $c->method]);
        $this->assertArrayHasKey('ip', $c->evidence);
    }

    public function test_under_18_needs_a_parent_who_confirms_from_their_own_link(): void
    {
        $this->consent(2009, 3)->assertOk()->assertJson(['student' => ['minor' => true, 'consent_state' => 'parent_pending', 'next' => 'parent_consent']]);
        // Turning 18 this month still counts as under 18.
        $this->assertTrue((new Student(['birth_year' => 2008, 'birth_month' => 12]))->isMinor());
        $this->assertFalse((new Student(['birth_year' => 2008, 'birth_month' => 11]))->isMinor());

        $this->postJson('/api/v1/consent/parent', ['parent_phone' => '9876543210', 'relation' => 'mother'])->assertJsonValidationErrors(['parent_phone' => 'not your own']);
        Log::spy();
        $this->postJson('/api/v1/consent/parent', ['parent_phone' => '91234 56780', 'relation' => 'mother'])->assertOk()->assertJson(['status' => 'pending', 'sent_to' => '+9191•••••780', 'method' => 'whatsapp_link']);
        $link = null;
        Log::shouldHaveReceived('info')->withArgs(function ($m) use (&$link) {
            if (preg_match('#(http\S+/parent-consent/[A-Za-z0-9]{40})#', $m, $x)) {
                $link = $x[1];
            }

            return str_contains($m, '+919123456780') && str_contains($m, 'Ravi Kumar');
        });
        $this->getJson('/api/v1/consent')->assertJson(['parent' => ['status' => 'pending', 'relation' => 'mother']]);

        $path = parse_url($link, PHP_URL_PATH);
        $this->get($path)->assertOk()->assertSee('Ravi Kumar has joined')->assertSee('I agree')->assertDontSee('9876543210');
        $this->post($path, ['decision' => 'agree', 'parent_name' => 'Lakshmi'])->assertSessionHasErrors('confirm');
        $this->post($path, ['decision' => 'agree', 'parent_name' => 'Lakshmi', 'confirm' => '1'])->assertRedirect();
        $this->assertSame('granted', $this->student->fresh()->consent_state);
        $parent = Consent::where('given_by', 'parent')->first();
        $this->assertSame(['granted', 'Lakshmi', 'whatsapp_link'], [$parent->status, $parent->parent_name, $parent->method]);
        $this->get($path)->assertSee('Thank you, Lakshmi')->assertSee('Withdraw consent');

        // The parent withdraws: the account is paused and signed out.
        $this->student->createToken('device:1', ['study']);
        $this->post("{$path}/withdraw", ['confirm' => '1'])->assertRedirect();
        $s = $this->student->fresh();
        $this->assertSame(['withdrawn', 'consent_withdrawn'], [$s->consent_state, $s->status]);
        $this->assertSame(0, $s->tokens()->count());
        $this->get($path)->assertSee('Consent has been withdrawn');
    }

    public function test_links_are_limited_expire_and_can_be_declined(): void
    {
        $this->consent(2010);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/consent/parent', ['parent_phone' => '9123456780', 'relation' => 'father'])->assertOk();
        }
        $this->postJson('/api/v1/consent/parent', ['parent_phone' => '9123456780', 'relation' => 'father'])->assertJsonValidationErrors(['parent_phone' => 'already sent 3 times']);
        // A different number starts a new request; only one pending request at a time.
        $this->postJson('/api/v1/consent/parent', ['parent_phone' => '9000000001', 'relation' => 'guardian'])->assertOk();
        $this->assertSame(1, Consent::where('given_by', 'parent')->where('status', 'pending')->count());

        $consent = Consent::where('status', 'pending')->first();
        $consent->update(['token_hash' => hash('sha256', $token = str_repeat('a', 40))]);
        $this->post("/parent-consent/{$token}", ['decision' => 'decline', 'parent_name' => 'Suresh'])->assertRedirect();
        $this->assertSame('declined', $consent->fresh()->status);
        $this->assertSame('parent_pending', $this->student->fresh()->consent_state);

        $consent->fresh()->update(['status' => 'pending', 'expires_at' => now()->subDay()]);
        $this->get("/parent-consent/{$token}")->assertSee('This link has expired');
        $this->post("/parent-consent/{$token}", ['decision' => 'agree', 'parent_name' => 'Suresh', 'confirm' => '1'])->assertSessionHasErrors('decision');
        $this->get('/parent-consent/'.str_repeat('b', 40))->assertNotFound();
    }

    public function test_students_can_withdraw_and_start_again(): void
    {
        $this->consent(2006);
        $this->postJson('/api/v1/consent/withdraw', ['confirm' => true])->assertOk();
        $s = $this->student->fresh();
        $this->assertSame('withdrawn', $s->consent_state);
        $this->assertSame('consent', $s->nextStep());
        Sanctum::actingAs($s, ['study']);
        $this->consent(2006)->assertJson(['student' => ['consent_state' => 'granted']]);
        $this->assertSame('active', $s->fresh()->status);
    }
}
