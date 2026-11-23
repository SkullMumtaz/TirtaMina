<?php

namespace Database\Factories;

use App\Models\Command;
use App\Models\Pond;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Command>
 */
class CommandFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pond_id' => Pond::factory(),
            'user_id' => User::factory(),
            'type' => 'heater',
            'payload' => ['action' => 'on'],
            'status' => 'pending',
            'reason' => null,
            'created_at' => now(),
            'sent_at' => null,
            'acked_at' => null,
        ];
    }
}
