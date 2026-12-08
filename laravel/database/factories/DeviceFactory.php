<?php

namespace Database\Factories;

use App\Models\Device;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'uid' => fn (array $attributes): string => is_string($attributes['device_code'] ?? null)
                ? $attributes['device_code']
                : 'tm-'.Str::lower(Str::random(8)),
            'device_code' => null,
            'name' => 'ESP32 '.fake()->word(),
            'token_hash' => null,
            'device_token_hash' => null,
            'claim_code_hash' => null,
            'status' => 'unclaimed',
            'pond_id' => null,
            'last_seen_at' => null,
            'firmware' => '0.1.0',
            'rssi' => -60,
            'is_online' => false,
            'config_version' => 1,
        ];
    }
}
