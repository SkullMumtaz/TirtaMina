<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Pond;
use App\Models\Reading;
use App\Models\ReadingHourly;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduledCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_aggregate_hourly_command_creates_and_upserts_hourly_buckets(): void
    {
        $pond = Pond::factory()->create();
        $hourStart = now()->utc()->subHours(2)->startOfHour();

        Reading::factory()->create([
            'pond_id' => $pond->id,
            'ph' => 7.0,
            'water_temp_c' => 26.0,
            'recorded_at' => $hourStart->copy()->addMinutes(10),
        ]);
        Reading::factory()->create([
            'pond_id' => $pond->id,
            'ph' => 7.4,
            'water_temp_c' => 28.0,
            'recorded_at' => $hourStart->copy()->addMinutes(40),
        ]);

        $this->artisan('readings:aggregate-hourly')->assertSuccessful();

        $bucket = ReadingHourly::query()->where('pond_id', $pond->id)->firstOrFail();
        $this->assertSame(2, $bucket->sample_count);
        $this->assertSame(7.2, $bucket->ph_avg);
        $this->assertSame(7.0, $bucket->ph_min);
        $this->assertSame(7.4, $bucket->ph_max);
        $this->assertSame(27.0, $bucket->water_temp_c_avg);

        // Re-running is idempotent
        $this->artisan('readings:aggregate-hourly')->assertSuccessful();
        $this->assertSame(1, ReadingHourly::query()->where('pond_id', $pond->id)->count());
    }

    public function test_prune_command_deletes_old_raw_readings_only(): void
    {
        $pond = Pond::factory()->create();

        Reading::factory()->create(['pond_id' => $pond->id, 'recorded_at' => now()->subDays(31)]);
        Reading::factory()->create(['pond_id' => $pond->id, 'recorded_at' => now()->subDays(10)]);

        $this->artisan('readings:prune --days=30')->assertSuccessful();

        $this->assertSame(1, Reading::query()->where('pond_id', $pond->id)->count());
    }

    public function test_check_offline_command_marks_stale_devices_offline_and_opens_alert(): void
    {
        $staleDevice = Device::factory()->create([
            'is_online' => true,
            'last_seen_at' => now()->subSeconds(120),
        ]);
        $stalePond = Pond::factory()->create(['device_id' => $staleDevice->id]);

        $freshDevice = Device::factory()->create([
            'is_online' => true,
            'last_seen_at' => now()->subSeconds(20),
        ]);
        Pond::factory()->create(['device_id' => $freshDevice->id]);

        $this->artisan('devices:check-offline --seconds=90')->assertSuccessful();

        $this->assertFalse($staleDevice->fresh()->is_online);
        $this->assertTrue($freshDevice->fresh()->is_online);

        $this->assertDatabaseHas('alerts', [
            'pond_id' => $stalePond->id,
            'type' => 'offline',
            'severity' => 'danger',
            'resolved_at' => null,
        ]);
    }
}
