<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\Pond;
use App\Models\Species;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pond>
 */
class PondFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Kolam '.fake()->word(),
            'species_id' => Species::factory(),
            'device_id' => Device::factory(),
            'heater_on_below_c' => 25.0,
            'heater_off_above_c' => 29.0,
            'filter_mode' => 'cycle',
            'filter_on_min' => 15,
            'filter_every_h' => 2,
            'feed_max_per_day' => 4,
            'feed_min_gap_min' => 120,
            'feed_max_duration_s' => 15,
            'grams_per_second' => null,
            'calibrated_at' => null,
        ];
    }
}
