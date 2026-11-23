<?php

namespace Database\Factories;

use App\Models\ActuatorState;
use App\Models\Pond;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActuatorState>
 */
class ActuatorStateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pond_id' => Pond::factory(),
            'actuator' => 'heater',
            'mode' => 'auto',
            'is_on' => false,
            'updated_at' => now(),
        ];
    }
}
