<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Command;
use App\Models\Device;
use App\Models\FeedLog;
use App\Models\Pond;
use App\Models\Reading;
use App\Models\Species;
use App\Models\SpeciesThreshold;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ControlApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.node_red.url', 'http://127.0.0.1:1880');
        Config::set('services.node_red.secret', 'nr-test-secret');
        Config::set('services.ingest.bridge_token', 'ingest-secret');

        Http::fake([
            'http://127.0.0.1:1880/*' => Http::response(['ok' => true], 202),
        ]);
    }

    private function setupPond(): array
    {
        $species = Species::factory()->create();
        SpeciesThreshold::factory()->create([
            'species_id' => $species->id,
            'metric' => 'water_temp_c',
            'crit_min' => 20.0,
            'ideal_min' => 25.0,
            'ideal_max' => 30.0,
            'crit_max' => 34.0,
        ]);
        SpeciesThreshold::factory()->create([
            'species_id' => $species->id,
            'metric' => 'water_level_cm',
            'crit_min' => 40.0,
            'ideal_min' => 60.0,
            'ideal_max' => 100.0,
            'crit_max' => 120.0,
        ]);

        $device = Device::factory()->create(['uid' => 'tm-ctrl-01', 'is_online' => true]);
        $pond = Pond::factory()->create([
            'species_id' => $species->id,
            'device_id' => $device->id,
            'feed_max_per_day' => 2,
            'feed_min_gap_min' => 60,
            'feed_max_duration_s' => 15,
        ]);

        $operator = User::factory()->operator()->create();
        $operator->ponds()->attach($pond->id);
        $admin = User::factory()->admin()->create();

        return compact('species', 'device', 'pond', 'operator', 'admin');
    }

    public function test_interlocks_reject_unsafe_heater_and_filter_on_commands(): void
    {
        ['pond' => $pond, 'operator' => $operator] = $this->setupPond();

        // 1. Low water level blocks both heater ON and filter ON
        Reading::factory()->create([
            'pond_id' => $pond->id,
            'water_temp_c' => 26.0,
            'water_level_cm' => 30.0,
            'recorded_at' => now(),
        ]);

        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/actuators/heater/command", ['action' => 'on'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['interlock']);

        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/actuators/filter/command", ['action' => 'on'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['interlock']);

        // OFF is still allowed during interlock
        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/actuators/heater/command", ['action' => 'off'])
            ->assertAccepted();

        // 2. High water temp >= crit_max blocks heater ON
        Reading::factory()->create([
            'pond_id' => $pond->id,
            'water_temp_c' => 34.0,
            'water_level_cm' => 80.0,
            'recorded_at' => now()->addSecond(),
        ]);

        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/actuators/heater/command", ['action' => 'on'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['interlock']);

        // 3. Water temp sensor fault blocks heater ON
        Reading::factory()->create([
            'pond_id' => $pond->id,
            'water_temp_c' => 26.0,
            'water_level_cm' => 80.0,
            'recorded_at' => now()->addSeconds(2),
        ]);
        Alert::factory()->create([
            'pond_id' => $pond->id,
            'type' => 'sensor_fault',
            'metric' => 'water_temp_c',
            'resolved_at' => null,
        ]);

        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/actuators/heater/command", ['action' => 'on'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['interlock']);
    }

    public function test_command_lifecycle_from_dispatch_to_ack_and_timeout(): void
    {
        ['device' => $device, 'pond' => $pond, 'operator' => $operator] = $this->setupPond();

        Reading::factory()->create([
            'pond_id' => $pond->id,
            'water_temp_c' => 26.0,
            'water_level_cm' => 80.0,
            'recorded_at' => now(),
        ]);

        $res = $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/actuators/heater/command", ['action' => 'on'])
            ->assertAccepted();

        $commandId = $res->json('data.id');

        Http::assertSent(fn ($r) => $r->url() === 'http://127.0.0.1:1880/nr/cmd'
            && $r['device_uid'] === $device->uid
            && $r['command']['id'] === $commandId
            && $r['command']['action'] === 'on');

        $this->actingAs($operator, 'sanctum')
            ->getJson("/api/v1/commands/{$commandId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'sent');

        $this->withToken('ingest-secret')
            ->postJson('/api/v1/ingest/acks', [
                'device_uid' => $device->uid,
                'id' => $commandId,
                'ok' => true,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'acked');

        // Timeout test
        $staleCmd = Command::factory()->create([
            'pond_id' => $pond->id,
            'status' => 'sent',
            'created_at' => now()->subSeconds(35),
        ]);

        $this->artisan('commands:timeout --seconds=30')->assertSuccessful();
        $this->assertSame('timeout', $staleCmd->fresh()->status);
    }

    public function test_feed_limits_calibration_and_schedule_crud(): void
    {
        $this->travelTo(now('Asia/Jakarta')->startOfDay()->addHours(10));
        ['pond' => $pond, 'operator' => $operator] = $this->setupPond();

        // Exceeds max_duration_s (15)
        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/feed", ['duration_s' => 20])
            ->assertUnprocessable();

        // Valid feed
        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/feed", ['duration_s' => 6])
            ->assertAccepted();

        // Min gap rejection
        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/feed", ['duration_s' => 6])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['feed']);

        // Exceeds daily max
        $this->travel(70)->minutes();
        FeedLog::factory()->create(['pond_id' => $pond->id, 'result' => 'ok', 'fed_at' => now()->subMinutes(65)]);
        FeedLog::factory()->create(['pond_id' => $pond->id, 'result' => 'ok', 'fed_at' => now()->subMinutes(62)]);

        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/feed", ['duration_s' => 6])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['feed']);

        // Calibration
        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/feeder/calibration", [
                'test_duration_s' => 10,
                'weighed_grams' => 35,
            ])
            ->assertOk()
            ->assertJsonPath('data.grams_per_second', 3.5);

        // Schedule CRUD publishes config
        $sched = $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/feed-schedules", [
                'time' => '08:00',
                'duration_s' => 8,
                'days_mask' => 127,
            ])
            ->assertCreated();

        $sid = $sched->json('data.id');

        $this->actingAs($operator, 'sanctum')
            ->patchJson("/api/v1/ponds/{$pond->id}/feed-schedules/{$sid}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->actingAs($operator, 'sanctum')
            ->deleteJson("/api/v1/ponds/{$pond->id}/feed-schedules/{$sid}")
            ->assertOk();

        Http::assertSent(fn ($r) => $r->url() === 'http://127.0.0.1:1880/nr/config');
    }

    public function test_admin_species_thresholds_and_device_token_management(): void
    {
        ['species' => $species, 'device' => $device, 'pond' => $pond, 'operator' => $operator, 'admin' => $admin] = $this->setupPond();

        $this->actingAs($operator, 'sanctum')
            ->putJson("/api/v1/species/{$species->id}/thresholds", [
                'thresholds' => [['metric' => 'ph', 'crit_min' => 5, 'ideal_min' => 6.5, 'ideal_max' => 8.5, 'crit_max' => 9.5]],
            ])
            ->assertForbidden();

        $prevVersion = $device->config_version;
        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/species/{$species->id}/thresholds", [
                'is_verified' => true,
                'source_note' => 'SNI verified',
                'thresholds' => [['metric' => 'ph', 'crit_min' => 5.5, 'ideal_min' => 6.5, 'ideal_max' => 8.5, 'crit_max' => 9.5]],
            ])
            ->assertOk()
            ->assertJsonPath('data.is_verified', true);

        $this->assertGreaterThan($prevVersion, $device->fresh()->config_version);

        // Device creation & token rotation (token shown once)
        $created = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/devices', ['uid' => 'tm-new-01', 'name' => 'ESP32 Baru'])
            ->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'uid', 'name'], 'token']);

        $newDeviceId = $created->json('data.id');
        $firstToken = $created->json('token');
        $newDevice = Device::query()->findOrFail($newDeviceId);
        $this->assertTrue(Hash::check($firstToken, $newDevice->token_hash));

        $rotated = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/devices/{$newDeviceId}/rotate-token")
            ->assertOk()
            ->assertJsonStructure(['data', 'token']);

        $this->assertNotSame($firstToken, $rotated->json('token'));
        $this->assertTrue(Hash::check($rotated->json('token'), $newDevice->fresh()->token_hash));
    }

    public function test_actuator_and_feed_commands_are_throttled_per_pond(): void
    {
        ['species' => $species, 'pond' => $pond, 'operator' => $operator] = $this->setupPond();

        $otherDevice = Device::factory()->create(['uid' => 'tm-ctrl-02', 'is_online' => true]);
        $otherPond = Pond::factory()->create([
            'species_id' => $species->id,
            'device_id' => $otherDevice->id,
        ]);
        $operator->ponds()->attach($otherPond->id);

        for ($i = 0; $i < 4; $i++) {
            $this->actingAs($operator, 'sanctum')
                ->postJson("/api/v1/ponds/{$pond->id}/actuators/heater/command", ['action' => 'off'])
                ->assertStatus(202);
        }

        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/feed", ['duration_s' => 5])
            ->assertStatus(202);

        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/feed", ['duration_s' => 5])
            ->assertStatus(429);

        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$pond->id}/actuators/heater/command", ['action' => 'off'])
            ->assertStatus(429);

        $this->actingAs($operator, 'sanctum')
            ->postJson("/api/v1/ponds/{$otherPond->id}/actuators/heater/command", ['action' => 'off'])
            ->assertStatus(202);
    }
}
