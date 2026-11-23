<?php

namespace Database\Factories;

use App\Models\Alert;
use App\Models\Pond;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Alert>
 */
class AlertFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pond_id' => Pond::factory(),
            'type' => 'threshold',
            'metric' => 'ph',
            'severity' => 'warning',
            'value' => 6.0,
            'message' => 'pH di luar rentang ideal.',
            'is_read' => false,
            'opened_at' => now(),
            'resolved_at' => null,
        ];
    }
}
