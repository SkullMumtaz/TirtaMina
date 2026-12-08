<?php

namespace Database\Factories;

use App\Models\Species;
use App\Models\SpeciesThreshold;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SpeciesThreshold>
 */
class SpeciesThresholdFactory extends Factory
{
    public function definition(): array
    {
        return [
            'species_id' => Species::factory(),
            'metric' => 'ph',
            'crit_min' => 5.5,
            'ideal_min' => 6.5,
            'ideal_max' => 8.5,
            'crit_max' => 9.5,
        ];
    }
}
