<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Command;
use App\Models\Device;
use App\Models\Pond;
use App\Models\Reading;
use App\Models\Species;
use App\Models\SpeciesThreshold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class IngestTest extends TestCase
{
    use RefreshDatabase;

    private string $bridgeToken = 'test-ingest-bridge-secret';

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.ingest.bridge_token', $this->bridgeToken);
    }

    private function createPondWithDeviceAndThresholds(): array
    {
        $species = Species::factory()->create();
        SpeciesThreshold::factory()->create([
            'species_id' => $species->id,
            'metric' => 'ph',
            'crit_min' => 5.5,
            'ideal_min' => 6.5,
            'ideal_max' => 8.5,
            'crit_max' => 9.5,
        ]);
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

        $device = Device::factory()->create(['uid' => 'tm-test-01']);
        $pond = Pond::factory()->create([
            'species_id' => $species->id,
            'device_id' => $device->id,
            'grams_per_second' => 2.5,
            'calibrated_at' => now(),
        ]);

        return [$device, $pond];
    }

    public function test_ingest_requires_valid_bridge_token(): void
    {
        [$device] = $this->createPondWithDeviceAndThresholds();

        $this->postJson('/api/v1/ingest/telemetry', ['device_uid' => $device->uid])
            ->assertUnauthorized();

        $this->withToken('wrong-token')
            ->postJson('/api/v1/ingest/telemetry', ['device_uid' => $device->uid])
            ->assertUnauthorized();

        Config::set('services.ingest.bridge_token', '');
        $this->withToken($this->bridgeToken)
            ->postJson('/api/v1/ingest/telemetry', ['device_uid' => $device->uid])
            ->assertUnauthorized();
    }

    public function test_telemetry_stores_reading_updates_device_and_manages_alerts(): void
    {
        [$device, $pond] = $this->createPondWithDeviceAndThresholds();

        // Out-of-ideal pH (warning) -> opens threshold alert
        $this->withToken($this->bridgeToken)
            ->postJson('/api/v1/ingest/telemetry', [
                'device_uid' => $device->uid,
                'ph' => 6.0,
                'water_temp_c' => 28.0,
                'air_temp_c' => 31.0,
                'humidity_pct' => 70.0,
                'water_level_cm' => 80.0,
                'actuators' => ['heater' => false, 'filter' => true, 'feeder_busy' => false],
                'rssi' => -55,
                'fw' => '0.2.0',
            ])
            ->assertCreated()
            ->assertJsonPath('statuses.ph', 'warning')
            ->assertJsonPath('statuses.water_temp_c', 'normal')
            ->assertJsonPath('statuses.water_level_cm', 'normal');

        $device->refresh();
        $this->assertTrue($device->is_online);
        $this->assertNotNull($device->last_seen_at);
        $this->assertSame(-55, $device->rssi);
        $this->assertSame('0.2.0', $device->firmware);

        $this->assertDatabaseHas('actuator_states', [
            'pond_id' => $pond->id,
            'actuator' => 'filter',
            'is_on' => true,
        ]);

        $this->assertDatabaseHas('alerts', [
            'pond_id' => $pond->id,
            'type' => 'threshold',
            'metric' => 'ph',
            'severity' => 'warning',
            'resolved_at' => null,
        ]);

        // Normal pH -> resolves threshold alert
        $this->withToken($this->bridgeToken)
            ->postJson('/api/v1/ingest/telemetry', [
                'device_uid' => $device->uid,
                'ph' => 7.2,
                'water_temp_c' => 28.0,
                'water_level_cm' => 80.0,
            ])
            ->assertCreated()
            ->assertJsonPath('statuses.ph', 'normal');

        $this->assertSame(
            0,
            Alert::query()->where('pond_id', $pond->id)->where('type', 'threshold')->whereNull('resolved_at')->count()
        );
    }

    public function test_telemetry_nullifies_out_of_physical_range_metrics_and_opens_sensor_fault(): void
    {
        [$device, $pond] = $this->createPondWithDeviceAndThresholds();

        $this->withToken($this->bridgeToken)
            ->postJson('/api/v1/ingest/telemetry', [
                'device_uid' => $device->uid,
                'ph' => 19.5,
                'water_temp_c' => -127.0,
                'air_temp_c' => 30.0,
                'humidity_pct' => 65.0,
                'water_level_cm' => 75.0,
                'sensors_ok' => ['ph' => true, 'water_temp' => false, 'dht' => true, 'level' => false],
            ])
            ->assertCreated()
            ->assertJsonPath('statuses.ph', 'unknown')
            ->assertJsonPath('statuses.water_temp_c', 'unknown')
            ->assertJsonPath('statuses.water_level_cm', 'unknown');

        $reading = Reading::query()->firstOrFail();
        $this->assertNull($reading->ph);
        $this->assertNull($reading->water_temp_c);
        $this->assertNull($reading->water_level_cm);
        $this->assertSame(30.0, $reading->air_temp_c);
        $this->assertSame(65.0, $reading->humidity_pct);

        $this->assertDatabaseHas('alerts', [
            'pond_id' => $pond->id,
            'type' => 'sensor_fault',
            'metric' => 'water_temp_c',
            'resolved_at' => null,
        ]);
    }

    public function test_events_ingest_handles_feed_actuator_and_sensor_fault(): void
    {
        [$device, $pond] = $this->createPondWithDeviceAndThresholds();

        $this->withToken($this->bridgeToken)
            ->postJson('/api/v1/ingest/events', [
                'device_uid' => $device->uid,
                'type' => 'feed',
                'source' => 'schedule',
                'duration_s' => 6,
                'result' => 'ok',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('feed_logs', [
            'pond_id' => $pond->id,
            'source' => 'schedule',
            'duration_s' => 6,
            'est_grams' => 15.0,
            'result' => 'ok',
        ]);

        $this->withToken($this->bridgeToken)
            ->postJson('/api/v1/ingest/events', [
                'device_uid' => $device->uid,
                'type' => 'actuator',
                'actuator' => 'heater',
                'state' => false,
                'source' => 'interlock',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('actuator_events', [
            'pond_id' => $pond->id,
            'actuator' => 'heater',
            'state' => false,
            'source' => 'interlock',
        ]);

        $this->assertDatabaseHas('alerts', [
            'pond_id' => $pond->id,
            'type' => 'interlock',
            'metric' => 'heater',
        ]);

        $this->withToken($this->bridgeToken)
            ->postJson('/api/v1/ingest/events', [
                'device_uid' => $device->uid,
                'type' => 'sensor_fault',
                'sensor' => 'water_temp',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('alerts', [
            'pond_id' => $pond->id,
            'type' => 'sensor_fault',
            'metric' => 'water_temp_c',
        ]);
    }

    public function test_acks_and_status_endpoints_update_commands_and_device_online_state(): void
    {
        [$device, $pond] = $this->createPondWithDeviceAndThresholds();
        $command = Command::factory()->create([
            'pond_id' => $pond->id,
            'type' => 'heater',
            'status' => 'sent',
        ]);

        $this->withToken($this->bridgeToken)
            ->postJson('/api/v1/ingest/acks', [
                'device_uid' => $device->uid,
                'id' => $command->id,
                'ok' => false,
                'reason' => 'Interlock active',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'failed');

        $this->assertDatabaseHas('alerts', [
            'pond_id' => $pond->id,
            'type' => 'command_failed',
            'metric' => 'heater',
        ]);

        $this->withToken($this->bridgeToken)
            ->postJson('/api/v1/ingest/status', [
                'device_uid' => $device->uid,
                'status' => 'offline',
            ])
            ->assertOk()
            ->assertJsonPath('is_online', false);

        $this->assertDatabaseHas('alerts', [
            'pond_id' => $pond->id,
            'type' => 'offline',
            'resolved_at' => null,
        ]);

        $this->withToken($this->bridgeToken)
            ->postJson('/api/v1/ingest/status', [
                'device_uid' => $device->uid,
                'status' => 'online',
            ])
            ->assertOk()
            ->assertJsonPath('is_online', true);

        $this->assertSame(
            0,
            Alert::query()->where('pond_id', $pond->id)->where('type', 'offline')->whereNull('resolved_at')->count()
        );
    }

    public function test_ingest_is_rate_limited(): void
    {
        [$device] = $this->createPondWithDeviceAndThresholds();

        for ($i = 0; $i < 120; $i++) {
            $this->withToken($this->bridgeToken)
                ->postJson('/api/v1/ingest/status', [
                    'device_uid' => $device->uid,
                    'status' => 'online',
                ])
                ->assertOk();
        }

        $this->withToken($this->bridgeToken)
            ->postJson('/api/v1/ingest/status', [
                'device_uid' => $device->uid,
                'status' => 'online',
            ])
            ->assertStatus(429);
    }
}
