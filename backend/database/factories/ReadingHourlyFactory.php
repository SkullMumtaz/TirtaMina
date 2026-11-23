<?php

namespace Database\Factories;

use App\Models\Pond;
use App\Models\ReadingHourly;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReadingHourly>
 */
class ReadingHourlyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pond_id' => Pond::factory(),
            'hour_at' => now()->startOfHour(),
            'ph_avg' => 7.2,
            'ph_min' => 7.0,
            'ph_max' => 7.4,
            'water_temp_c_avg' => 27.5,
            'water_temp_c_min' => 27.0,
            'water_temp_c_max' => 28.0,
            'air_temp_c_avg' => 30.0,
            'air_temp_c_min' => 29.0,
            'air_temp_c_max' => 31.0,
            'humidity_pct_avg' => 70.0,
            'humidity_pct_min' => 65.0,
            'humidity_pct_max' => 75.0,
            'water_level_cm_avg' => 80.0,
            'water_level_cm_min' => 79.0,
            'water_level_cm_max' => 81.0,
            'sample_count' => 120,
        ];
    }
}
