<?php

namespace Tests\Feature;

use App\Models\ActuatorEvent;
use App\Models\ActuatorState;
use App\Models\Alert;
use App\Models\Device;
use App\Models\FeedLog;
use App\Models\Pond;
use App\Models\Reading;
use App\Models\ReadingHourly;
use App\Models\Species;
use App\Models\SpeciesThreshold;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReadApiTest extends TestCase
{
    use RefreshDatabase;

    private function seedTwoPonds(): array
    {
        $species = Species::factory()->create(['name' => 'Nila', 'slug' => 'nila']);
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

        $d1 = Device::factory()->create(['uid' => 'tm-1', 'is_online' => true, 'last_seen_at' => now()]);
        $d2 = Device::factory()->create(['uid' => 'tm-2', 'is_online' => false]);

        $p1 = Pond::factory()->create(['name' => 'Kolam 1', 'species_id' => $species->id, 'device_id' => $d1->id]);
        $p2 = Pond::factory()->create(['name' => 'Kolam 2', 'species_id' => $species->id, 'device_id' => $d2->id]);

        $operator = User::factory()->operator()->create();
        $operator->ponds()->attach($p1->id);

        $admin = User::factory()->admin()->create();

        return compact('species', 'p1', 'p2', 'operator', 'admin');
    }

    public function test_operator_only_sees_assigned_ponds_and_admin_sees_all(): void
    {
        ['p1' => $p1, 'p2' => $p2, 'operator' => $operator, 'admin' => $admin] = $this->seedTwoPonds();

        $this->actingAs($operator, 'sanctum')
            ->getJson('/api/v1/ponds')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $p1->id);

        $this->actingAs($operator, 'sanctum')
            ->getJson("/api/v1/ponds/{$p2->id}")
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/ponds')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_latest_returns_reading_statuses_thresholds_actuators_device_and_unread_count(): void
    {
        ['p1' => $p1, 'operator' => $operator] = $this->seedTwoPonds();

        Reading::factory()->create([
            'pond_id' => $p1->id,
            'ph' => 6.0,
            'water_temp_c' => 27.5,
            'recorded_at' => now()->subMinute(),
        ]);

        ActuatorState::factory()->create([
            'pond_id' => $p1->id,
            'actuator' => 'heater',
            'mode' => 'auto',
            'is_on' => true,
        ]);

        Alert::factory()->create(['pond_id' => $p1->id, 'is_read' => false]);
        Alert::factory()->create(['pond_id' => $p1->id, 'is_read' => true]);

        $this->actingAs($operator, 'sanctum')
            ->getJson("/api/v1/ponds/{$p1->id}/latest")
            ->assertOk()
            ->assertJsonPath('reading.ph', 6)
            ->assertJsonPath('statuses.ph', 'warning')
            ->assertJsonPath('statuses.water_temp_c', 'normal')
            ->assertJsonPath('thresholds.ph.ideal_min', 6.5)
            ->assertJsonPath('actuators.heater.is_on', true)
            ->assertJsonPath('device.is_online', true)
            ->assertJsonPath('unread_alerts_count', 1);
    }

    public function test_readings_supports_raw_cap_hour_day_and_metrics_filter(): void
    {
        ['p1' => $p1, 'operator' => $operator] = $this->seedTwoPonds();

        foreach (range(1, 5) as $i) {
            Reading::factory()->create([
                'pond_id' => $p1->id,
                'ph' => 7.0 + $i * 0.1,
                'water_temp_c' => 27.0,
                'recorded_at' => now()->subMinutes(10 - $i),
            ]);
        }

        $res = $this->actingAs($operator, 'sanctum')
            ->getJson("/api/v1/ponds/{$p1->id}/readings?interval=raw&metrics=ph&limit=3")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.truncated', true);

        $this->assertArrayNotHasKey('water_temp_c', $res->json('data.0'));

        ReadingHourly::factory()->create([
            'pond_id' => $p1->id,
            'hour_at' => now()->utc()->startOfDay()->addHours(1),
            'ph_avg' => 7.1,
            'ph_min' => 7.0,
            'ph_max' => 7.2,
            'sample_count' => 10,
        ]);
        ReadingHourly::factory()->create([
            'pond_id' => $p1->id,
            'hour_at' => now()->utc()->startOfDay()->addHours(2),
            'ph_avg' => 7.5,
            'ph_min' => 7.4,
            'ph_max' => 7.6,
            'sample_count' => 10,
        ]);

        $fromParam = urlencode(now()->utc()->startOfDay()->toIso8601String());

        $this->actingAs($operator, 'sanctum')
            ->getJson("/api/v1/ponds/{$p1->id}/readings?interval=hour&metrics=ph&from={$fromParam}")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($operator, 'sanctum')
            ->getJson("/api/v1/ponds/{$p1->id}/readings?interval=day&metrics=ph&from={$fromParam}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ph', 7.3)
            ->assertJsonPath('data.0.sample_count', 20);
    }

    public function test_readings_returns_averages_for_selected_minute_intervals(): void
    {
        ['p1' => $p1, 'operator' => $operator] = $this->seedTwoPonds();

        Reading::factory()->create([
            'pond_id' => $p1->id,
            'ph' => 7.0,
            'water_temp_c' => 28.0,
            'recorded_at' => '2026-11-14 08:01:00',
        ]);
        Reading::factory()->create([
            'pond_id' => $p1->id,
            'ph' => 8.0,
            'water_temp_c' => null,
            'recorded_at' => '2026-11-14 08:14:00',
        ]);
        Reading::factory()->create([
            'pond_id' => $p1->id,
            'ph' => 9.0,
            'water_temp_c' => 30.0,
            'recorded_at' => '2026-11-14 08:15:00',
        ]);

        $from = urlencode('2026-11-14T08:00:00Z');
        $to = urlencode('2026-11-14T08:30:00Z');

        $this->actingAs($operator, 'sanctum')
            ->getJson("/api/v1/ponds/{$p1->id}/readings?interval=15m&metrics=ph,water_temp_c&from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.interval', '15m')
            ->assertJsonPath('data.0.ph', 7.5)
            ->assertJsonPath('data.0.water_temp_c', 28)
            ->assertJsonPath('data.0.sample_count', 2)
            ->assertJsonPath('data.1.ph', 9)
            ->assertJsonPath('data.1.sample_count', 1);
    }

    public function test_readings_export_streams_csv_with_utc_and_wib_columns(): void
    {
        ['p1' => $p1, 'operator' => $operator] = $this->seedTwoPonds();

        Reading::factory()->create([
            'pond_id' => $p1->id,
            'ph' => 7.2,
            'water_temp_c' => 28.4,
            'recorded_at' => '2026-11-14 01:00:00',
        ]);

        $response = $this->actingAs($operator, 'sanctum')
            ->get("/api/v1/ponds/{$p1->id}/readings/export?metrics=ph,water_temp_c");

        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('recorded_at_utc,recorded_at_wib,ph,water_temp_c', $csv);
        $this->assertStringContainsString('2026-11-14T01:00:00+00:00,"2026-11-14 08:00:00",7.2,28.4', $csv);
    }

    public function test_activity_feed_logs_alerts_and_species_endpoints(): void
    {
        ['p1' => $p1, 'p2' => $p2, 'operator' => $operator] = $this->seedTwoPonds();

        ActuatorEvent::factory()->create(['pond_id' => $p1->id, 'actuator' => 'heater', 'source' => 'auto']);
        FeedLog::factory()->create(['pond_id' => $p1->id, 'source' => 'manual', 'duration_s' => 5]);
        $a1 = Alert::factory()->create(['pond_id' => $p1->id, 'severity' => 'danger', 'is_read' => false]);
        Alert::factory()->create(['pond_id' => $p2->id, 'severity' => 'danger', 'is_read' => false]);

        $this->actingAs($operator, 'sanctum')
            ->getJson("/api/v1/ponds/{$p1->id}/activity")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($operator, 'sanctum')
            ->getJson("/api/v1/ponds/{$p1->id}/feed-logs")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($operator, 'sanctum')
            ->getJson('/api/v1/alerts?unread=1&severity=danger')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $a1->id)
            ->assertJsonPath('meta.unread_count', 1);

        $this->actingAs($operator, 'sanctum')
            ->patchJson("/api/v1/alerts/{$a1->id}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        Alert::factory()->create(['pond_id' => $p1->id, 'is_read' => false]);
        $this->actingAs($operator, 'sanctum')
            ->postJson('/api/v1/alerts/read-all')
            ->assertOk()
            ->assertJsonPath('updated', 1);

        $this->actingAs($operator, 'sanctum')
            ->getJson('/api/v1/species')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
