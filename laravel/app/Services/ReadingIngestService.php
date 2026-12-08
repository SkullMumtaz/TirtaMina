<?php

namespace App\Services;

use App\Models\ActuatorState;
use App\Models\Device;
use App\Models\Pond;
use App\Models\Reading;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class ReadingIngestService
{
    public const PHYSICAL_BOUNDS = [
        'ph' => ['min' => 0.0, 'max' => 14.0, 'sensor' => 'ph'],
        'water_temp_c' => ['min' => -5.0, 'max' => 60.0, 'sensor' => 'water_temp'],
        'air_temp_c' => ['min' => -10.0, 'max' => 70.0, 'sensor' => 'dht'],
        'humidity_pct' => ['min' => 0.0, 'max' => 100.0, 'sensor' => 'dht'],
        'water_level_cm' => ['min' => 0.0, 'max' => null, 'sensor' => 'level'],
    ];

    private const METRIC_LABELS = [
        'ph' => 'pH air',
        'water_temp_c' => 'Suhu air',
        'air_temp_c' => 'Suhu udara',
        'humidity_pct' => 'Kelembapan udara',
        'water_level_cm' => 'Tinggi air',
    ];

    public function __construct(
        private readonly StatusEvaluator $evaluator,
        private readonly AlertService $alerts,
    ) {}

    /**
     * @return array{reading: Reading, statuses: array<string, string>}
     */
    public function ingest(Device $device, Pond $pond, array $payload): array
    {
        return DB::transaction(function () use ($device, $pond, $payload): array {
            $now = now();
            $recordedAt = isset($payload['recorded_at']) ? now()->parse($payload['recorded_at']) : $now;
            $sensorsOk = $payload['sensors_ok'] ?? [];

            $clean = [];
            $faultedSensors = [];
            $healthySensors = [];

            foreach (self::PHYSICAL_BOUNDS as $metric => $spec) {
                $sensorKey = $spec['sensor'];
                $sensorFlag = array_key_exists($sensorKey, $sensorsOk) ? (bool) $sensorsOk[$sensorKey] : true;
                $raw = $payload[$metric] ?? null;
                $val = $raw === null ? null : (float) $raw;

                $inRange = $val === null || (
                    is_finite($val)
                    && $val >= $spec['min']
                    && ($spec['max'] === null || $val <= $spec['max'])
                );

                if (! $sensorFlag || ! $inRange) {
                    $clean[$metric] = null;
                    $faultedSensors[$metric] = $val;
                } else {
                    $clean[$metric] = $val;
                    if ($val !== null) {
                        $healthySensors[] = $metric;
                    }
                }
            }

            $reading = Reading::query()->create([
                'pond_id' => $pond->id,
                'ph' => $clean['ph'],
                'water_temp_c' => $clean['water_temp_c'],
                'air_temp_c' => $clean['air_temp_c'],
                'humidity_pct' => $clean['humidity_pct'],
                'water_level_cm' => $clean['water_level_cm'],
                'recorded_at' => $recordedAt,
            ]);

            $device->forceFill([
                'last_seen_at' => $now,
                'is_online' => true,
                'rssi' => $payload['rssi'] ?? $device->rssi,
                'firmware' => $payload['fw'] ?? $device->firmware,
            ])->save();

            $this->alerts->resolve($pond->id, 'offline', null, $now);

            foreach ($faultedSensors as $metric => $badValue) {
                $label = self::METRIC_LABELS[$metric] ?? $metric;
                $this->alerts->open(
                    $pond->id,
                    'sensor_fault',
                    $metric,
                    'danger',
                    $badValue !== null && is_finite($badValue) ? $badValue : null,
                    "Sensor {$label} bermasalah atau di luar rentang fisik.",
                    $now,
                );
            }

            foreach ($healthySensors as $metric) {
                $this->alerts->resolve($pond->id, 'sensor_fault', $metric, $now);
            }

            if (isset($payload['actuators']) && is_array($payload['actuators'])) {
                $this->syncActuatorStates($pond, $payload['actuators'], $now);
            }

            $pond->loadMissing('species.thresholds');
            $thresholds = $pond->species?->thresholds->keyBy('metric') ?? collect();

            $statuses = $this->evaluator->evaluateAll($clean, $thresholds);

            foreach ($statuses as $metric => $status) {
                if ($status === 'normal') {
                    $this->alerts->resolve($pond->id, 'threshold', $metric, $now);
                } elseif ($status === 'warning' || $status === 'danger') {
                    $label = self::METRIC_LABELS[$metric] ?? $metric;
                    $val = $clean[$metric];
                    $severityLabel = $status === 'danger' ? 'Bahaya' : 'Waspada';
                    $this->alerts->open(
                        $pond->id,
                        'threshold',
                        $metric,
                        $status,
                        $val,
                        "{$label} berstatus {$severityLabel} ({$val}).",
                        $now,
                    );
                }
            }

            return [
                'reading' => $reading,
                'statuses' => $statuses,
            ];
        });
    }

    private function syncActuatorStates(Pond $pond, array $actuators, CarbonInterface $now): void
    {
        $map = [
            'heater' => $actuators['heater'] ?? null,
            'filter' => $actuators['filter'] ?? null,
            'feeder' => $actuators['feeder_busy'] ?? null,
        ];

        foreach ($map as $actuator => $state) {
            if ($state === null) {
                continue;
            }

            ActuatorState::query()->updateOrCreate(
                ['pond_id' => $pond->id, 'actuator' => $actuator],
                ['is_on' => (bool) $state, 'updated_at' => $now],
            );
        }
    }
}
