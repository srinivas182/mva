<?php

namespace Tests\Feature\Identity;

use App\Models\SharedDeviceMember;
use App\Models\Student;
use App\Models\StudentDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\BuildsCollege;
use Tests\TestCase;

/** Sprint 23F: shared tablets (switch with a PIN) and college lab computers (lab code, number and PIN). */
class SharedDevicesTest extends TestCase
{
    use BuildsCollege;
    use RefreshDatabase;

    private array $tablet = ['uid' => 'tablet-family-0001', 'platform' => 'android', 'model' => 'Lenovo Tab M8'];

    private array $lab = ['uid' => 'lab-computer-0001', 'platform' => 'web'];

    private function joinTablet(string $number, string $pin): array
    {
        $this->travel(13)->minutes();
        $c = $this->postJson('/api/v1/auth/otp', ['phone' => $number, 'device' => $this->tablet])->assertOk()->json();
        $code = Cache::get('dev-otp:'.'+91'.preg_replace('/\D/', '', $number));

        return $this->postJson('/api/v1/auth/verify', ['challenge_id' => $c['challenge_id'], 'code' => $code, 'device' => $this->tablet, 'shared' => true, 'pin' => $pin])->assertOk()->json();
    }

    public function test_siblings_share_a_tablet_switch_with_a_pin_and_keep_their_own_phones(): void
    {
        $this->travel(13)->minutes();
        // Asha already uses her own phone; joining the family tablet never signs that phone out.
        $c = $this->postJson('/api/v1/auth/otp', ['phone' => '9811111111', 'device' => ['uid' => 'asha-phone-0001', 'platform' => 'android']])->json();
        $own = $this->postJson('/api/v1/auth/verify', ['challenge_id' => $c['challenge_id'], 'code' => Cache::get('dev-otp:+919811111111'), 'device' => ['uid' => 'asha-phone-0001', 'platform' => 'android']])->json('token');

        $this->travel(13)->minutes();
        $c = $this->postJson('/api/v1/auth/otp', ['phone' => '9811111111', 'device' => $this->tablet])->json();
        $this->postJson('/api/v1/auth/verify', ['challenge_id' => $c['challenge_id'], 'code' => Cache::get('dev-otp:+919811111111'), 'device' => $this->tablet, 'shared' => true, 'pin' => '1234'])
            ->assertStatus(422)->assertJson(['code' => 'pin_easy']);
        $asha = $this->joinTablet('9811111111', '4826');
        $this->assertSame('family', $asha['mode']);
        Student::query()->where('phone', '+919811111111')->update(['name' => 'Asha Kumari']);
        $ravi = $this->joinTablet('9822222222', '7391');
        Student::query()->where('phone', '+919822222222')->update(['name' => 'Ravi']);

        $this->withToken($own)->getJson('/api/v1/me')->assertOk()->assertJson(['mode' => 'own']);
        $this->assertSame(1, StudentDevice::query()->whereNull('revoked_at')->count()); // the tablet is nobody's "own phone"
        $this->app['auth']->forgetGuards();
        $this->withToken($asha['token'])->getJson('/api/v1/me')->assertOk()->assertJson(['mode' => 'family']);

        // The picker shows short names only.
        $members = $this->postJson('/api/v1/auth/shared/members', ['device' => $this->tablet])->assertOk()->json('members');
        $this->assertEqualsCanonicalizing(['Asha K.', 'Ravi'], array_column($members, 'name'));
        $this->assertStringNotContainsString('98', json_encode($members));
        $ashaId = collect($members)->firstWhere('name', 'Asha K.')['id'];

        // Another device cannot switch in, and wrong PINs pause after five tries.
        $this->postJson('/api/v1/auth/shared/switch', ['device' => $this->lab, 'member_id' => $ashaId, 'pin' => '4826'])->assertNotFound();
        $this->postJson('/api/v1/auth/shared/switch', ['device' => $this->tablet, 'member_id' => $ashaId, 'pin' => '0000'])->assertStatus(422)->assertJson(['code' => 'pin_wrong']);
        $this->postJson('/api/v1/auth/shared/switch', ['device' => $this->tablet, 'member_id' => $ashaId, 'pin' => '4826'])->assertOk()->assertJson(['student' => ['name' => 'Asha Kumari']]);
        for ($i = 0; $i < 5; $i++) {
            $r = $this->postJson('/api/v1/auth/shared/switch', ['device' => $this->tablet, 'member_id' => $ashaId, 'pin' => '0000']);
        }
        $r->assertStatus(422);
        $this->postJson('/api/v1/auth/shared/switch', ['device' => $this->tablet, 'member_id' => $ashaId, 'pin' => '4826'])->assertStatus(423);
        $this->travel(16)->minutes();
        $this->postJson('/api/v1/auth/shared/switch', ['device' => $this->tablet, 'member_id' => $ashaId, 'pin' => '4826'])->assertOk();

        // Ravi leaves the tablet; his PIN and sign-in there end.
        $this->app['auth']->forgetGuards();
        $this->withToken($ravi['token'])->postJson('/api/v1/auth/shared/leave')->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(1, SharedDeviceMember::count());
    }

    public function test_lab_computers_sign_in_with_the_lab_code_number_and_pin_and_never_open_wellbeing(): void
    {
        $this->setUpCollege();
        $asha = $this->student('+919811111111', 'Asha Kumari');
        $outsider = $this->student('+919833333333', 'Not In Batch');
        $this->join($asha);

        $page = $this->actingAs($this->owner)->get('/partner/report')->assertOk();
        $code = $page->viewData('page')['props']['lab']['code'];
        $this->assertMatchesRegularExpression('/^LAB-[A-Z2-9]{3}-[A-Z2-9]{3}$/', $code);

        // The student sets a lab PIN in their own app, only for a college where they are in a batch.
        $this->app['auth']->forgetGuards();
        $this->withToken($asha->createToken('device:1', ['study'])->plainTextToken);
        $state = $this->getJson('/api/v1/lab')->assertOk()->json('colleges');
        $this->assertSame([['id' => $this->partner->id, 'name' => 'Sri Vidya PU College', 'pin_set' => false]], $state);
        $this->putJson('/api/v1/lab/pin', ['partner_id' => $this->partner->id, 'pin' => '5170'])->assertOk()->assertJsonPath('colleges.0.pin_set', true);
        $this->app['auth']->forgetGuards();
        $this->withToken($outsider->createToken('device:2', ['study'])->plainTextToken);
        $this->putJson('/api/v1/lab/pin', ['partner_id' => $this->partner->id, 'pin' => '5170'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        $this->postJson('/api/v1/auth/lab/check', ['lab_code' => strtolower($code)])->assertOk()->assertJson(['college' => 'Sri Vidya PU College']);
        $this->postJson('/api/v1/auth/lab/check', ['lab_code' => 'LAB-XXX-XXX'])->assertJsonValidationErrors('lab_code');
        $this->postJson('/api/v1/auth/lab/sign-in', ['lab_code' => $code, 'phone' => '9811111111', 'pin' => '9999', 'device' => $this->lab])->assertStatus(422)->assertJson(['code' => 'lab_unknown']);
        $this->postJson('/api/v1/auth/lab/sign-in', ['lab_code' => $code, 'phone' => '9833333333', 'pin' => '5170', 'device' => $this->lab])->assertStatus(422);
        $lab = $this->postJson('/api/v1/auth/lab/sign-in', ['lab_code' => $code, 'phone' => '9811111111', 'pin' => '5170', 'device' => $this->lab])->assertOk()
            ->assertJson(['mode' => 'lab', 'college' => 'Sri Vidya PU College', 'expires_in' => 10800])->json();

        $this->withToken($lab['token'])->getJson('/api/v1/me')->assertOk()->assertJson(['mode' => 'lab']);
        $this->getJson('/api/v1/wellbeing')->assertForbidden()->assertJson(['code' => 'lab_private'])->assertJsonPath('helplines.0.number', fn ($n) => $n !== ''); // help numbers still shown
        $this->putJson('/api/v1/lab/pin', ['partner_id' => $this->partner->id, 'pin' => '6281'])->assertForbidden(); // PINs change only on the student's own phone
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        // A new code stops the old one; the lab sign-in expires after 3 hours.
        $this->actingAs($this->owner)->post('/partner/report/lab-code')->assertRedirect();
        $this->postJson('/api/v1/auth/lab/check', ['lab_code' => $code])->assertJsonValidationErrors('lab_code');
        $this->assertSame(1, $this->actingAs($this->owner)->get('/partner/report')->viewData('page')['props']['lab']['week']);
        $this->travel(3)->hours();
        $this->travel(1)->minutes();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('sanctum');
        $this->withToken($lab['token'])->getJson('/api/v1/me')->assertUnauthorized();
    }
}
