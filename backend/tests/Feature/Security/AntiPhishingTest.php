<?php

namespace Tests\Feature\Security;

use App\Services\Learning\Tips;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 26B: the Stay safe page, the monthly night-tip reminder and the code message wording. */
class AntiPhishingTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    public function test_the_website_explains_how_to_spot_fake_messages_and_links_it_from_every_page(): void
    {
        $this->get('/stay-safe')->assertOk()->assertSee('We never ask for your code')->assertSee('1930')->assertSee('cybercrime.gov.in');
        $this->get('/privacy')->assertOk()->assertSee('href="/stay-safe"', false);
    }

    public function test_the_night_tip_reminds_students_once_a_month(): void
    {
        $this->setUpCollege();
        $s = $this->student('+919811111111', 'Asha');
        $tips = app(Tips::class);
        $this->assertContains(__('tips.stay_safe'), $tips->build($s, 'night', CarbonImmutable::parse('2027-02-07', 'Asia/Kolkata'))->lines); // first Sunday
        $this->assertNotContains(__('tips.stay_safe'), $tips->build($s, 'night', CarbonImmutable::parse('2027-02-14', 'Asia/Kolkata'))->lines);
    }

    public function test_the_code_message_says_mva_never_asks_for_it(): void
    {
        Log::spy();
        $this->postJson('/api/v1/auth/otp', ['phone' => '9876543210', 'device' => ['uid' => 'install-pppppppp', 'platform' => 'android']])->assertOk();
        Log::shouldHaveReceived('info')->withArgs(fn ($m) => str_contains((string) $m, 'MVA never asks for this code: do not share it'))->once();
    }
}
