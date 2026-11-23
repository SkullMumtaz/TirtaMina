<?php

namespace Database\Factories;

use App\Models\ActuatorEvent;
use App\Models\Pond;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActuatorEvent>
 */
class ActuatorEventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pond_id' => Pond::factory(),
            'actuator' => 'heater',
            'state' => true,
            'source' => 'auto',
            'at' => now(),
        ];
    }
}
