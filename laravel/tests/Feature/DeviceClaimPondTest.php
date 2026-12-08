<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Pond;
use App\Models\Species;
use App\Models\SpeciesThreshold;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeviceClaimPondTest extends TestCase
{
    use RefreshDatabase;

    private function createSpeciesWithThresholds(string $slug = 'nila', string $name = 'Nila'): Species
    {
        $species = Species::factory()->create([
            'slug' => $slug,
            'name' => $name,
            'is_verified' => false,
        ]);

        SpeciesThreshold::query()->create([
            'species_id' => $species->id,
            'metric' => 'ph',
            'crit_min' => 5.5,
            'ideal_min' => 6.5,
            'ideal_max' => 8.5,
            'crit_max' => 9.5,
        ]);

        SpeciesThreshold::query()->create([
            'species_id' => $species->id,
            'metric' => 'water_temp_c',
            'crit_min' => 20.0,
            'ideal_min' => 25.0,
            'ideal_max' => 30.0,
            'crit_max' => 34.0,
        ]);

        SpeciesThreshold::query()->create([
            'species_id' => $species->id,
            'metric' => 'water_level_cm',
            'crit_min' => 40.0,
            'ideal_min' => 60.0,
            'ideal_max' => 100.0,
            'crit_max' => 120.0,
        ]);

        return $species;
    }

    private function registerDeviceAndExtractClaimCode(string $deviceCode, string $name = 'ESP32 Baru'): string
    {
        $exitCode = Artisan::call('device:register', [
            'device_code' => $deviceCode,
            '--name' => $name,
        ]);

        $this->assertSame(0, $exitCode);

        $output = Artisan::output();
        $this->assertMatchesRegularExpression('/Claim Code:\s*([A-Z0-9]{6,})/', $output);
        preg_match('/Claim Code:\s*([A-Z0-9]{6,})/', $output, $matches);

        return $matches[1];
    }

    public function test_artisan_device_register_creates_unclaimed_device_and_prints_claim_code_once(): void
    {
        $claimCode = $this->registerDeviceAndExtractClaimCode('tm-claim-01', 'Unit Uji 01');

        $device = Device::query()->where('device_code', 'tm-claim-01')->firstOrFail();

        $this->assertSame('tm-claim-01', $device->uid);
        $this->assertSame('Unit Uji 01', $device->name);
        $this->assertSame('unclaimed', $device->status);
        $this->assertNull($device->pond_id);
        $this->assertNotNull($device->claim_code_hash);
        $this->assertNotSame($claimCode, $device->claim_code_hash);
        $this->assertTrue(Hash::check($claimCode, $device->claim_code_hash));

        // Reject re-registering an already claimed device.
        $pond = Pond::factory()->create(['device_id' => $device->id]);
        $device->forceFill(['status' => 'claimed', 'pond_id' => $pond->id])->save();

        $this->artisan('device:register', ['device_code' => 'tm-claim-01'])
            ->assertExitCode(1);
    }

    public function test_verify_device_succeeds_when_unclaimed_code_matches_and_online_within_60s(): void
    {
        $claimCode = $this->registerDeviceAndExtractClaimCode('tm-verify-ok');
        $device = Device::query()->where('device_code', 'tm-verify-ok')->firstOrFail();
        $device->forceFill([
            'is_online' => true,
            'last_seen_at' => now()->subSeconds(30),
        ])->save();

        $user = User::factory()->user()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/devices/verify', [
                'device_code' => 'tm-verify-ok',
                'claim_code' => $claimCode,
            ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('device.device_code', 'tm-verify-ok');

        // Verify MUST NOT claim the device or clear claim_code_hash.
        $device->refresh();
        $this->assertSame('unclaimed', $device->status);
        $this->assertNull($device->pond_id);
        $this->assertNotNull($device->claim_code_hash);
        $this->assertSame(0, Pond::query()->count());
    }

    public function test_verify_device_fails_with_wrong_claim_code(): void
    {
        $this->registerDeviceAndExtractClaimCode('tm-wrong-code');
        Device::query()->where('device_code', 'tm-wrong-code')->update([
            'is_online' => true,
            'last_seen_at' => now(),
        ]);

        $user = User::factory()->user()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/devices/verify', [
                'device_code' => 'tm-wrong-code',
                'claim_code' => 'SALAH999',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('reason', 'invalid_code');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/devices/verify', [
                'device_code' => 'tm-tidak-ada',
                'claim_code' => 'ANYCODE1',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('reason', 'invalid_code');
    }

    public function test_verify_device_fails_when_already_claimed(): void
    {
        $claimCode = $this->registerDeviceAndExtractClaimCode('tm-already-claimed');
        $device = Device::query()->where('device_code', 'tm-already-claimed')->firstOrFail();
        $pond = Pond::factory()->create(['device_id' => $device->id]);
        $device->forceFill([
            'status' => 'claimed',
            'pond_id' => $pond->id,
            'claim_code_hash' => null,
            'is_online' => true,
            'last_seen_at' => now(),
        ])->save();

        $user = User::factory()->user()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/devices/verify', [
                'device_code' => 'tm-already-claimed',
                'claim_code' => $claimCode,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('reason', 'already_claimed');
    }

    public function test_verify_device_fails_when_device_offline_or_stale(): void
    {
        $claimCode = $this->registerDeviceAndExtractClaimCode('tm-offline-01');
        $user = User::factory()->user()->create();

        // Never seen
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/devices/verify', [
                'device_code' => 'tm-offline-01',
                'claim_code' => $claimCode,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('reason', 'device_offline');

        // Stale heartbeat (> 60s ago)
        Device::query()->where('device_code', 'tm-offline-01')->update([
            'last_seen_at' => now()->subSeconds(61),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/devices/verify', [
                'device_code' => 'tm-offline-01',
                'claim_code' => $claimCode,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('reason', 'device_offline');
    }

    public function test_create_pond_claims_device_binds_owner_and_issues_one_time_token(): void
    {
        Http::fake();

        $species = $this->createSpeciesWithThresholds('nila', 'Nila');
        $claimCode = $this->registerDeviceAndExtractClaimCode('tm-claim-pond-1', 'Controller 1');
        $device = Device::query()->where('device_code', 'tm-claim-pond-1')->firstOrFail();
        $device->forceFill([
            'is_online' => true,
            'last_seen_at' => now()->subSeconds(10),
        ])->save();

        $user = User::factory()->user()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/ponds', [
                'device_code' => 'tm-claim-pond-1',
                'claim_code' => $claimCode,
                'name' => 'Kolam Mandiri 1',
                'species' => 'nila',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Kolam Mandiri 1')
            ->assertJsonPath('data.owner_id', $user->id)
            ->assertJsonPath('data.species_id', $species->id)
            ->assertJsonPath('data.heater_on_below_c', 25)
            ->assertJsonPath('data.heater_off_above_c', 29);

        $plainToken = $response->json('device_token');
        $pondId = $response->json('data.id');

        $this->assertIsString($plainToken);
        $this->assertSame(40, strlen($plainToken));

        $device->refresh();
        $this->assertSame('claimed', $device->status);
        $this->assertSame($pondId, $device->pond_id);
        $this->assertNull($device->claim_code_hash);
        $this->assertTrue(Hash::check($plainToken, $device->device_token_hash));
        $this->assertTrue(Hash::check($plainToken, $device->token_hash));

        $this->assertDatabaseHas('user_pond', [
            'user_id' => $user->id,
            'pond_id' => $pondId,
        ]);

        // Creating user (role "user") can view & update non-safety fields on their pond,
        // list species, and still cannot access admin device endpoints or safety limits.
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/ponds')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pondId);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/species')->assertOk();
        $this->actingAs($user, 'sanctum')->getJson("/api/v1/ponds/{$pondId}/latest")->assertOk();
        $this->actingAs($user, 'sanctum')->patchJson("/api/v1/ponds/{$pondId}", [
            'name' => 'Kolam Mandiri Update',
        ])->assertOk()->assertJsonPath('data.name', 'Kolam Mandiri Update');

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/devices')->assertForbidden();
        $this->actingAs($user, 'sanctum')->patchJson("/api/v1/ponds/{$pondId}", [
            'feed_max_per_day' => 10,
        ])->assertForbidden();
    }

    public function test_create_pond_fails_with_wrong_code_already_claimed_or_offline(): void
    {
        $species = $this->createSpeciesWithThresholds();
        $user = User::factory()->user()->create();

        // 1. Wrong claim code
        $this->registerDeviceAndExtractClaimCode('tm-err-wrong');
        Device::query()->where('device_code', 'tm-err-wrong')->update([
            'is_online' => true,
            'last_seen_at' => now(),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/ponds', [
                'device_code' => 'tm-err-wrong',
                'claim_code' => 'BADCODE1',
                'name' => 'Kolam Gagal',
                'species_id' => $species->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'invalid_code');

        // 2. Offline device
        $offlineClaim = $this->registerDeviceAndExtractClaimCode('tm-err-offline');
        Device::query()->where('device_code', 'tm-err-offline')->update([
            'last_seen_at' => now()->subSeconds(120),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/ponds', [
                'device_code' => 'tm-err-offline',
                'claim_code' => $offlineClaim,
                'name' => 'Kolam Offline',
                'species_id' => $species->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'device_offline');

        // 3. Already claimed device
        $claimedCode = $this->registerDeviceAndExtractClaimCode('tm-err-claimed');
        $claimedDevice = Device::query()->where('device_code', 'tm-err-claimed')->firstOrFail();
        $existingPond = Pond::factory()->create(['device_id' => $claimedDevice->id, 'species_id' => $species->id]);
        $claimedDevice->forceFill([
            'status' => 'claimed',
            'pond_id' => $existingPond->id,
            'claim_code_hash' => null,
            'last_seen_at' => now(),
        ])->save();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/ponds', [
                'device_code' => 'tm-err-claimed',
                'claim_code' => $claimedCode,
                'name' => 'Kolam Duplikat',
                'species_id' => $species->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'already_claimed');

        $this->assertSame(1, Pond::query()->count());
    }

    public function test_heartbeat_and_ingest_authenticate_with_device_token_and_update_last_seen_at(): void
    {
        Http::fake();

        $species = $this->createSpeciesWithThresholds();
        $claimCode = $this->registerDeviceAndExtractClaimCode('tm-hb-device');
        $user = User::factory()->user()->create();

        // Unclaimed device sends heartbeat using its claim code (or bridge token) before user verifies.
        $this->withToken($claimCode)
            ->postJson('/api/devices/heartbeat', [
                'device_code' => 'tm-hb-device',
                'fw' => '1.2.0',
                'rssi' => -55,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('is_online', true);

        $device = Device::query()->where('device_code', 'tm-hb-device')->firstOrFail();
        $this->assertNotNull($device->last_seen_at);
        $this->assertTrue($device->is_online);

        // User creates the pond and receives the one-time device token.
        $createRes = $this->actingAs($user, 'sanctum')
            ->postJson('/api/ponds', [
                'device_code' => 'tm-hb-device',
                'claim_code' => $claimCode,
                'name' => 'Kolam Heartbeat',
                'species_id' => $species->id,
            ])
            ->assertCreated();

        $deviceToken = $createRes->json('device_token');
        $pondId = $createRes->json('data.id');

        // Old claim code must no longer authenticate after claiming.
        $this->withToken($claimCode)
            ->postJson('/api/devices/heartbeat', [
                'device_code' => 'tm-hb-device',
            ])
            ->assertUnauthorized();

        // Wrong token fails.
        $this->withToken('invalid-device-token')
            ->postJson('/api/v1/ingest/telemetry', [
                'device_code' => 'tm-hb-device',
                'ph' => 7.2,
            ])
            ->assertUnauthorized();

        // Issued device token authenticates telemetry and updates last_seen_at.
        $this->travel(30)->seconds();
        $telemetryTime = now();

        $this->withToken($deviceToken)
            ->postJson('/api/v1/ingest/telemetry', [
                'device_code' => 'tm-hb-device',
                'ph' => 7.2,
                'water_temp_c' => 27.5,
                'air_temp_c' => 29.0,
                'humidity_pct' => 75.0,
                'water_level_cm' => 80.0,
            ])
            ->assertCreated();

        $device->refresh();
        $this->assertGreaterThanOrEqual($telemetryTime->timestamp, $device->last_seen_at->timestamp);
        $this->assertDatabaseHas('readings', [
            'pond_id' => $pondId,
            'ph' => 7.2,
            'water_temp_c' => 27.5,
        ]);

        // Issued device token also authenticates heartbeat endpoint.
        $this->travel(15)->seconds();
        $hbTime = now();

        $this->withToken($deviceToken)
            ->postJson('/api/devices/heartbeat', [
                'device_code' => 'tm-hb-device',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $device->refresh();
        $this->assertGreaterThanOrEqual($hbTime->timestamp, $device->last_seen_at->timestamp);
    }

    public function test_verify_and_create_endpoints_are_rate_limited(): void
    {
        $user = User::factory()->user()->create();

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($user, 'sanctum')
                ->postJson('/api/devices/verify', [
                    'device_code' => 'missing-device',
                    'claim_code' => 'WRONGCODE',
                ])
                ->assertUnprocessable();
        }

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/devices/verify', [
                'device_code' => 'missing-device',
                'claim_code' => 'WRONGCODE',
            ])
            ->assertTooManyRequests();
    }
}
