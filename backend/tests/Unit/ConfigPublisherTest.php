<?php

namespace Tests\Unit;

use App\Models\ActuatorState;
use App\Models\Device;
use App\Models\FeedSchedule;
use App\Models\Pond;
use App\Models\Species;
use App\Models\SpeciesThreshold;
use App\Services\ConfigPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConfigPublisherTest extends TestCase
{
    use RefreshDatabase;

    public function test_builds_full_config_and_publishes_to_node_red_with_bumped_version(): void
    {
        Config::set('services.node_red.url', 'http://127.0.0.1:1880');
        Config::set('services.node_red.secret', 'nr-test-secret');

        Http::fake([
            'http://127.0.0.1:1880/nr/config' => Http::response(['ok' => true], 200),
        ]);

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
        ]);

        $device = Device::factory()->create(['uid' => 'tm-nila-01', 'config_version' => 4]);
        $pond = Pond::factory()->create([
            'species_id' => $species->id,
            'device_id' => $device->id,
            'heater_on_below_c' => 25.0,
            'heater_off_above_c' => 29.0,
            'filter_mode' => 'cycle',
            'filter_on_min' => 15,
            'filter_every_h' => 2,
            'feed_max_per_day' => 4,
            'feed_min_gap_min' => 120,
            'feed_max_duration_s' => 15,
        ]);

        ActuatorState::factory()->create(['pond_id' => $pond->id, 'actuator' => 'heater', 'mode' => 'auto']);
        FeedSchedule::factory()->create(['pond_id' => $pond->id, 'time' => '07:30', 'duration_s' => 6, 'days_mask' => 127]);

        $publisher = app(ConfigPublisher::class);
        $version = $publisher->publishForPond($pond);

        $this->assertSame(5, $version);
        $this->assertSame(5, $device->fresh()->config_version);

        Http::assertSent(function ($request) {
            return $request->url() === 'http://127.0.0.1:1880/nr/config'
                && $request->hasHeader('X-NR-Secret', 'nr-test-secret')
                && $request['device_uid'] === 'tm-nila-01'
                && $request['config']['version'] === 5
                && $request['config']['tz_offset_min'] === 420
                && $request['config']['thresholds']['water_level_cm']['crit_min'] === 40.0
                && $request['config']['feeder']['schedules'][0]['time'] === '07:30';
        });
    }
}
