<?php

namespace App\Services;

use App\Jobs\PublishConfigJob;
use App\Models\Device;
use App\Models\Pond;
use Illuminate\Support\Facades\DB;

class ConfigPublisher
{
    public function buildConfig(Pond $pond, int $version): array
    {
        $pond->loadMissing(['species.thresholds', 'actuatorStates', 'feedSchedules']);

        $thresholdsByMetric = $pond->species?->thresholds->keyBy('metric') ?? collect();

        $thresholds = [];
        foreach (['ph', 'water_temp_c'] as $metric) {
            $row = $thresholdsByMetric->get($metric);
            $thresholds[$metric] = [
                'crit_min' => $row?->crit_min ?? 0,
                'ideal_min' => $row?->ideal_min ?? 0,
                'ideal_max' => $row?->ideal_max ?? 0,
                'crit_max' => $row?->crit_max ?? 0,
            ];
        }

        $levelRow = $thresholdsByMetric->get('water_level_cm');
        $thresholds['water_level_cm'] = [
            'crit_min' => $levelRow?->crit_min ?? 0,
        ];

        $heaterState = $pond->actuatorStates->firstWhere('actuator', 'heater');
        $filterState = $pond->actuatorStates->firstWhere('actuator', 'filter');

        $schedules = $pond->feedSchedules
            ->sortBy('id')
            ->values()
            ->map(fn ($s) => [
                'id' => $s->id,
                'time' => $s->time,
                'duration_s' => $s->duration_s,
                'days' => $s->days_mask,
                'active' => (bool) $s->is_active,
            ])
            ->all();

        return [
            'version' => $version,
            'telemetry_interval_s' => 30,
            'thresholds' => $thresholds,
            'heater' => [
                'mode' => $heaterState?->mode ?? 'auto',
                'on_below_c' => $pond->heater_on_below_c ?? 0,
                'off_above_c' => $pond->heater_off_above_c ?? 0,
            ],
            'filter' => [
                'mode' => $pond->filter_mode ?? ($filterState?->mode ?? 'cycle'),
                'on_min' => $pond->filter_on_min,
                'every_h' => $pond->filter_every_h,
            ],
            'feeder' => [
                'max_per_day' => $pond->feed_max_per_day,
                'min_gap_min' => $pond->feed_min_gap_min,
                'max_duration_s' => $pond->feed_max_duration_s,
                'schedules' => $schedules,
            ],
            'tz_offset_min' => 420,
        ];
    }

    public function publishForPond(Pond $pond): ?int
    {
        $pond->loadMissing('device');
        $device = $pond->device;

        if (! $device) {
            return null;
        }

        $version = DB::transaction(function () use ($device): int {
            $device->increment('config_version');

            return (int) $device->fresh()->config_version;
        });

        $config = $this->buildConfig($pond, $version);
        PublishConfigJob::dispatch($device->uid, $config);

        return $version;
    }

    public function clearForDevice(Device $device): void
    {
        $version = (int) $device->config_version + 1;

        PublishConfigJob::dispatch($device->uid, [
            'version' => $version,
            'telemetry_interval_s' => 30,
            'thresholds' => [
                'ph' => ['crit_min' => 0, 'ideal_min' => 0, 'ideal_max' => 0, 'crit_max' => 0],
                'water_temp_c' => ['crit_min' => 0, 'ideal_min' => 0, 'ideal_max' => 0, 'crit_max' => 0],
                'water_level_cm' => ['crit_min' => 0],
            ],
            'heater' => ['mode' => 'manual', 'on_below_c' => 0, 'off_above_c' => 0],
            'filter' => ['mode' => 'manual', 'on_min' => 0, 'every_h' => 0],
            'feeder' => [
                'max_per_day' => 0,
                'min_gap_min' => 0,
                'max_duration_s' => 0,
                'schedules' => [],
            ],
            'tz_offset_min' => 420,
        ]);
    }
}
