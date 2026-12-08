<?php

namespace Database\Factories;

use App\Models\FeedSchedule;
use App\Models\Pond;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeedSchedule>
 */
class FeedScheduleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pond_id' => Pond::factory(),
            'time' => '07:30',
            'duration_s' => 6,
            'days_mask' => 127,
            'is_active' => true,
        ];
    }
}
