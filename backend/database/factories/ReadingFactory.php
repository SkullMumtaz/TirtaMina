<?php

namespace Database\Factories;

use App\Models\Pond;
use App\Models\Reading;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reading>
 */
class ReadingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pond_id' => Pond::factory(),
            'ph' => 7.2,
            'water_temp_c' => 27.5,
            'air_temp_c' => 30.0,
            'humidity_pct' => 70.0,
            'water_level_cm' => 80.0,
            'recorded_at' => now(),
        ];
    }
}
