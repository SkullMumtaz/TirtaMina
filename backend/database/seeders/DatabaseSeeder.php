<?php

namespace Database\Seeders;

use App\Models\ActuatorState;
use App\Models\Device;
use App\Models\Pond;
use App\Models\Species;
use App\Models\SpeciesThreshold;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // PLACEHOLDER THRESHOLDS ONLY (is_verified = false).
        // Do NOT treat these ranges as verified aquaculture standards;
        // update via Settings once the team verifies official references.
        $speciesSeed = [
            [
                'slug' => 'nila',
                'name' => 'Nila',
                'source_note' => 'PLACEHOLDER — belum diverifikasi tim.',
                'thresholds' => [
                    'ph' => ['crit_min' => 5.5, 'ideal_min' => 6.5, 'ideal_max' => 8.5, 'crit_max' => 9.5],
                    'water_temp_c' => ['crit_min' => 20.0, 'ideal_min' => 25.0, 'ideal_max' => 30.0, 'crit_max' => 34.0],
                    'water_level_cm' => ['crit_min' => 40.0, 'ideal_min' => 60.0, 'ideal_max' => 100.0, 'crit_max' => 120.0],
                ],
            ],
            [
                'slug' => 'gurami',
                'name' => 'Gurami',
                'source_note' => 'PLACEHOLDER — belum diverifikasi tim.',
                'thresholds' => [
                    'ph' => ['crit_min' => 5.5, 'ideal_min' => 6.5, 'ideal_max' => 8.0, 'crit_max' => 9.0],
                    'water_temp_c' => ['crit_min' => 22.0, 'ideal_min' => 25.0, 'ideal_max' => 30.0, 'crit_max' => 33.0],
                    'water_level_cm' => ['crit_min' => 45.0, 'ideal_min' => 65.0, 'ideal_max' => 105.0, 'crit_max' => 125.0],
                ],
            ],
            [
                'slug' => 'lele',
                'name' => 'Lele',
                'source_note' => 'PLACEHOLDER — belum diverifikasi tim.',
                'thresholds' => [
                    'ph' => ['crit_min' => 5.5, 'ideal_min' => 6.5, 'ideal_max' => 8.5, 'crit_max' => 9.5],
                    'water_temp_c' => ['crit_min' => 20.0, 'ideal_min' => 25.0, 'ideal_max' => 30.0, 'crit_max' => 34.0],
                    'water_level_cm' => ['crit_min' => 40.0, 'ideal_min' => 60.0, 'ideal_max' => 100.0, 'crit_max' => 120.0],
                ],
            ],
            [
                'slug' => 'ikan-hias',
                'name' => 'Ikan Hias',
                'source_note' => 'PLACEHOLDER — belum diverifikasi tim.',
                'thresholds' => [
                    'ph' => ['crit_min' => 5.5, 'ideal_min' => 6.5, 'ideal_max' => 7.8, 'crit_max' => 8.8],
                    'water_temp_c' => ['crit_min' => 20.0, 'ideal_min' => 24.0, 'ideal_max' => 28.0, 'crit_max' => 32.0],
                    'water_level_cm' => ['crit_min' => 25.0, 'ideal_min' => 35.0, 'ideal_max' => 60.0, 'crit_max' => 80.0],
                ],
            ],
        ];

        $speciesBySlug = [];
        foreach ($speciesSeed as $item) {
            $species = Species::query()->updateOrCreate(
                ['slug' => $item['slug']],
                [
                    'name' => $item['name'],
                    'is_verified' => false, // PLACEHOLDER until team verifies
                    'source_note' => $item['source_note'],
                ],
            );

            foreach ($item['thresholds'] as $metric => $range) {
                SpeciesThreshold::query()->updateOrCreate(
                    ['species_id' => $species->id, 'metric' => $metric],
                    $range,
                );
            }

            $speciesBySlug[$item['slug']] = $species;
        }

        $deviceNila = Device::query()->updateOrCreate(
            ['uid' => 'tm-nila-01'],
            ['name' => 'ESP32 Kolam Nila', 'is_online' => false, 'config_version' => 1],
        );

        $deviceGurami = Device::query()->updateOrCreate(
            ['uid' => 'tm-gurami-01'],
            ['name' => 'ESP32 Kolam Gurami', 'is_online' => false, 'config_version' => 1],
        );

        $pondNila = Pond::query()->updateOrCreate(
            ['device_id' => $deviceNila->id],
            [
                'name' => 'Kolam Nila 1',
                'species_id' => $speciesBySlug['nila']->id,
                'heater_on_below_c' => 25.0,
                'heater_off_above_c' => 29.0,
                'filter_mode' => 'cycle',
                'filter_on_min' => 15,
                'filter_every_h' => 2,
                'feed_max_per_day' => 4,
                'feed_min_gap_min' => 120,
                'feed_max_duration_s' => 15,
            ],
        );

        $pondGurami = Pond::query()->updateOrCreate(
            ['device_id' => $deviceGurami->id],
            [
                'name' => 'Kolam Gurami 1',
                'species_id' => $speciesBySlug['gurami']->id,
                'heater_on_below_c' => 25.0,
                'heater_off_above_c' => 29.0,
                'filter_mode' => 'cycle',
                'filter_on_min' => 15,
                'filter_every_h' => 2,
                'feed_max_per_day' => 4,
                'feed_min_gap_min' => 120,
                'feed_max_duration_s' => 15,
            ],
        );

        if (app()->environment('local')) {
            $admin = User::query()->updateOrCreate(
                ['email' => 'admin@tirtamina.local'],
                [
                    'name' => 'Admin Tirta Mina',
                    'password' => Hash::make('password'),
                    'role' => 'admin',
                ],
            );

            $operator = User::query()->updateOrCreate(
                ['email' => 'operator@tirtamina.local'],
                [
                    'name' => 'Operator Kolam',
                    'password' => Hash::make('password'),
                    'role' => 'operator',
                ],
            );

            $operator->ponds()->syncWithoutDetaching([$pondNila->id, $pondGurami->id]);
            $admin->ponds()->syncWithoutDetaching([$pondNila->id, $pondGurami->id]);
        } else {
            $this->command?->line('Skipping demo users outside local environment. Use "php artisan user:create" to provision accounts.');
        }

        foreach ([$pondNila, $pondGurami] as $pond) {
            foreach (['heater' => 'auto', 'filter' => 'cycle', 'feeder' => 'manual'] as $actuator => $mode) {
                ActuatorState::query()->firstOrCreate(
                    ['pond_id' => $pond->id, 'actuator' => $actuator],
                    ['mode' => $mode, 'is_on' => false, 'updated_at' => now()],
                );
            }
        }
    }
}
