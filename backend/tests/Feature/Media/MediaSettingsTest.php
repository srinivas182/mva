<?php

namespace Tests\Feature\Media;

use App\Models\Integration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakesAiMedia;
use Tests\TestCase;

class MediaSettingsTest extends TestCase
{
    use FakesAiMedia, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAiMedia();
    }

    public function test_hq_connects_azure_then_switches_to_google(): void
    {
        $admin = User::factory()->hqAdmin()->create();
        $this->actingAs($admin)->get('/hq/media')->assertOk()->assertInertia(fn ($p) => $p->component('hq/media/settings')->where('defaultPresenter', "Kavya Ma'am"));

        $this->post('/hq/media/voice', ['provider' => 'azure', 'api_key' => 'azure-secret-1234', 'region' => 'centralindia', 'voice' => 'en-IN-NeerjaNeural', 'rate' => 0.95, 'activate' => true])
            ->assertRedirect();
        $azure = Integration::firstWhere('provider', 'azure');
        $this->assertTrue($azure->is_active);
        $this->assertSame('azure-secret-1234', $azure->credentials['api_key']);
        $this->assertStringNotContainsString('azure-secret', (string) \DB::table('integrations')->value('credentials'), 'key is encrypted at rest');

        $this->postJson("/hq/media/integrations/{$azure->id}/test-voice")->assertOk()->assertJson(['ok' => true, 'audio' => base64_encode('mp3')]);
        $this->assertTrue($azure->fresh()->last_check_ok);

        $this->post('/hq/media/voice', ['provider' => 'google', 'api_key' => 'g-key', 'voice' => 'en-IN-Neural2-A', 'activate' => true])->assertRedirect();
        $this->assertFalse($azure->fresh()->is_active);
        $this->assertSame('google', Integration::active(Integration::KIND_VOICE)->provider);

        // blank key keeps the stored one
        $this->post('/hq/media/voice', ['provider' => 'azure', 'api_key' => '', 'region' => 'centralindia', 'voice' => 'en-IN-PrabhatNeural', 'activate' => false])->assertRedirect();
        $this->assertSame('azure-secret-1234', $azure->fresh()->credentials['api_key']);
        $this->get('/hq/media')->assertInertia(fn ($p) => $p->where('voices.azure.key', '••••1234')->missing('voices.azure.credentials'));
    }

    public function test_failed_voice_test_is_reported(): void
    {
        $this->actingAs(User::factory()->hqAdmin()->create())
            ->post('/hq/media/voice', ['provider' => 'azure', 'api_key' => 'bad', 'region' => 'centralindia', 'voice' => 'en-IN-NeerjaNeural']);
        $azure = Integration::firstWhere('provider', 'azure');
        $this->postJson("/hq/media/integrations/{$azure->id}/test-voice")->assertJson(['ok' => false]);
        $this->assertFalse($azure->fresh()->last_check_ok);
        $this->assertStringContainsString('401', $azure->fresh()->last_check_message);
    }

    public function test_azure_needs_a_region_and_providers_are_limited(): void
    {
        $this->actingAs(User::factory()->hqAdmin()->create());
        $this->post('/hq/media/voice', ['provider' => 'azure', 'api_key' => 'k', 'voice' => 'v'])->assertSessionHasErrors('region');
        $this->post('/hq/media/voice', ['provider' => 'polly', 'api_key' => 'k', 'voice' => 'v'])->assertSessionHasErrors('provider');
    }

    public function test_presenter_defaults_to_kavya_and_lists_heygen_avatars(): void
    {
        $this->actingAs(User::factory()->hqAdmin()->create())
            ->post('/hq/media/avatar', ['api_key' => 'h', 'presenter_name' => '', 'avatar_id' => 'av1', 'use_for' => ['opening', 'summary']])->assertRedirect();
        $heygen = Integration::firstWhere('provider', 'heygen');
        $this->assertSame("Kavya Ma'am", $heygen->settings['presenter_name']);
        $this->postJson("/hq/media/integrations/{$heygen->id}/test-avatar")->assertJson(['ok' => true, 'avatars' => [['avatar_id' => 'av1']]]);
    }

    public function test_only_hq_can_change_settings(): void
    {
        $this->actingAs(User::factory()->expert(['Physics'])->create())->get('/hq/media')->assertForbidden();
    }
}
