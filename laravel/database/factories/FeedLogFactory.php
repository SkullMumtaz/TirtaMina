<?php

namespace Database\Factories;

use App\Models\FeedLog;
use App\Models\Pond;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeedLog>
 */
class FeedLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pond_id' => Pond::factory(),
            'source' => 'manual',
            'duration_s' => 6,
            'est_grams' => null,
            'result' => 'ok',
            'reason' => null,
            'fed_at' => now(),
            'command_id' => null,
        ];
    }
}
