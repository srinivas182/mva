<?php

namespace Tests\Feature\Media;

use App\Models\AppSetting;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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
        $this->actingAs($admin)->get('/hq/media')->assertOk()->assertInertia(fn ($p) => $p->component('hq/media/settings')->where('providers', fn ($p) => array_key_first($p->all()) === 'sarvam')->missing('avatar')); // Sprint 27: Sarvam first, no presenter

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

    /** Sprint 27: Sarvam with a model and an English and a Kannada voice; both can be played. */
    public function test_hq_connects_sarvam_with_model_and_kannada_voice(): void
    {
        $this->actingAs(User::factory()->hqAdmin()->create())->get('/hq/media')
            ->assertInertia(fn ($p) => $p->where('kannada.per_minute', 2.55)); // nothing connected: the recommended Sarvam v3 price
        $this->post('/hq/media/voice', ['provider' => 'sarvam', 'api_key' => 'kkkk9876', 'model' => 'bulbul:v4-flash', 'voice' => 'shubh', 'voice_kn' => 'shreya', 'activate' => true])
            ->assertRedirect()->assertSessionHasNoErrors();
        $sarvam = Integration::active(Integration::KIND_VOICE);
        $this->assertSame(['sarvam', 'bulbul:v4-flash', 'shubh', 'shreya'], [$sarvam->provider, $sarvam->settings['model'], $sarvam->settings['voice'], $sarvam->settings['voice_kn']]);

        $this->postJson("/hq/media/integrations/{$sarvam->id}/test-voice", ['lang' => 'kn'])->assertJson(['ok' => true]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/voice/test')
            && $r['provider'] === 'sarvam' && $r['language'] === 'kn-IN' && $r['voice'] === 'shreya' && $r['model'] === 'bulbul:v4-flash' && str_contains($r['text'], 'ಕಣಾದ'));
        $this->post('/hq/media/voice', ['provider' => 'sarvam', 'api_key' => '', 'model' => 'bulbul:v9', 'voice' => 'shubh'])->assertSessionHasErrors('model');
        $this->get('/hq/media')->assertInertia(fn ($p) => $p->where('kannada.per_minute', 1.7)->where('kannadaDefaults.sarvam', 'shreya'));
    }

    public function test_the_stored_heygen_key_is_deleted_by_the_migration(): void
    {
        \DB::table('integrations')->insert(['kind' => 'avatar', 'provider' => 'heygen', 'credentials' => encrypt(json_encode(['api_key' => 'h'])), 'settings' => '{}', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        AppSetting::put('teachers.media', ['physics' => ['voice' => 'shubh', 'avatar_id' => 'av1', 'heygen_voice_id' => 'x']]);
        (require database_path('migrations/2027_01_03_100001_remove_heygen_presenter.php'))->up();
        $this->assertSame(0, \DB::table('integrations')->where('kind', 'avatar')->count());
        AppSetting::forgetMemo();
        $this->assertSame(['physics' => ['voice' => 'shubh']], AppSetting::get('teachers.media'));
    }

    public function test_only_hq_can_change_settings(): void
    {
        $this->actingAs(User::factory()->expert(['Physics'])->create())->get('/hq/media')->assertForbidden();
    }
}
