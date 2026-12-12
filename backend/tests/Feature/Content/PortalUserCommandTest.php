<?php

namespace Tests\Feature\Content;

use App\Enums\PortalRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_an_expert_with_subjects(): void
    {
        $this->artisan('mva:portal-user', ['email' => 'Expert@Mayura.org', 'role' => 'subject_expert', '--subjects' => ['Physics']])
            ->assertSuccessful();
        $user = User::firstWhere('email', 'expert@mayura.org');
        $this->assertSame(PortalRole::SubjectExpert, $user->role);
        $this->assertTrue($user->canReviewSubject('physics'));
        $this->assertFalse($user->canReviewSubject('Biology'));
    }

    public function test_rejects_expert_without_subjects_and_unknown_roles(): void
    {
        $this->artisan('mva:portal-user', ['email' => 'a@b.c', 'role' => 'subject_expert'])->assertFailed();
        $this->artisan('mva:portal-user', ['email' => 'a@b.c', 'role' => 'owner'])->assertFailed();
    }
}
