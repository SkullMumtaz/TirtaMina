<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IngestAckRequest;
use App\Http\Requests\Api\V1\IngestEventRequest;
use App\Http\Requests\Api\V1\IngestStatusRequest;
use App\Http\Requests\Api\V1\IngestTelemetryRequest;
use App\Models\ActuatorEvent;
use App\Models\ActuatorState;
use App\Models\Command;
use App\Models\Device;
use App\Models\FeedLog;
use App\Models\Pond;
use App\Services\AlertService;
use App\Services\ReadingIngestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IngestController extends Controller
{
    public function __construct(
        private readonly ReadingIngestService $readingIngest,
        private readonly AlertService $alerts,
    ) {}

    public function heartbeat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_uid' => ['required_without:device_code', 'nullable', 'string', 'max:64'],
            'device_code' => ['required_without:device_uid', 'nullable', 'string', 'max:64'],
            'fw' => ['nullable', 'string', 'max:32'],
            'firmware' => ['nullable', 'string', 'max:32'],
            'rssi' => ['nullable', 'integer', 'between:-127,0'],
        ]);

        $identifier = trim((string) ($validated['device_uid'] ?? $validated['device_code'] ?? ''));
        $device = Device::query()
            ->where('uid', $identifier)
            ->orWhere('device_code', $identifier)
            ->first();

        if (! $device) {
            return response()->json(['message' => 'Perangkat tidak ditemukan.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $now = now();
        $firmware = $validated['fw'] ?? $validated['firmware'] ?? $device->firmware;
        $rssi = array_key_exists('rssi', $validated) && $validated['rssi'] !== null
            ? (int) $validated['rssi']
            : $device->rssi;

        $device->forceFill([
            'last_seen_at' => $now,
            'is_online' => true,
            'firmware' => $firmware,
            'rssi' => $rssi,
        ])->save();

        $pond = $device->pond;
        if ($pond instanceof Pond) {
            $this->alerts->resolve($pond->id, 'offline', null, $now);
        }

        return response()->json([
            'status' => 'ok',
            'device_uid' => $device->uid,
            'device_code' => $device->device_code ?? $device->uid,
            'is_online' => $device->is_online,
            'last_seen_at' => $device->last_seen_at?->utc()->toIso8601String(),
        ]);
    }

    public function telemetry(IngestTelemetryRequest $request): JsonResponse
    {
        $device = $this->findDevice($request->string('device_uid')->toString());
        $pond = $device->pond;

        if (! $pond instanceof Pond) {
            return response()->json(['message' => 'Perangkat belum ditautkan ke kolam.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $result = $this->readingIngest->ingest($device, $pond, $request->validated());

        return response()->json([
            'reading_id' => $result['reading']->id,
            'statuses' => $result['statuses'],
        ], Response::HTTP_CREATED);
    }

    public function events(IngestEventRequest $request): JsonResponse
    {
        $device = $this->findDevice($request->string('device_uid')->toString());
        $pond = $device->pond;

        if (! $pond instanceof Pond) {
            return response()->json(['message' => 'Perangkat belum ditautkan ke kolam.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $now = now();
        $at = $request->filled('at') ? $now->copy()->parse($request->input('at')) : $now;
        $type = $request->string('type')->toString();

        $device->forceFill(['last_seen_at' => $now, 'is_online' => true])->save();
        $this->alerts->resolve($pond->id, 'offline', null, $now);

        if ($type === 'feed') {
            $duration = (int) $request->input('duration_s');
            $result = $request->string('result')->toString();
            $estGrams = ($result === 'ok' && $pond->grams_per_second !== null)
                ? round($duration * $pond->grams_per_second, 2)
                : null;

            $log = FeedLog::query()->create([
                'pond_id' => $pond->id,
                'source' => $request->string('source')->toString(),
                'duration_s' => $duration,
                'est_grams' => $estGrams,
                'result' => $result,
                'reason' => $request->input('reason'),
                'fed_at' => $at,
                'command_id' => $request->input('command_id'),
            ]);

            if ($result === 'failed') {
                $this->alerts->open(
                    $pond->id,
                    'command_failed',
                    'feeder',
                    'warning',
                    null,
                    $request->input('reason') ?: 'Pemberian pakan gagal.',
                    $at,
                );
            }

            return response()->json(['feed_log_id' => $log->id], Response::HTTP_CREATED);
        }

        if ($type === 'actuator') {
            $actuator = $request->string('actuator')->toString();
            $state = $request->boolean('state');
            $source = $request->string('source')->toString();

            $event = ActuatorEvent::query()->create([
                'pond_id' => $pond->id,
                'actuator' => $actuator,
                'state' => $state,
                'source' => $source,
                'at' => $at,
            ]);

            ActuatorState::query()->updateOrCreate(
                ['pond_id' => $pond->id, 'actuator' => $actuator],
                ['is_on' => $state, 'updated_at' => $at],
            );

            if ($source === 'interlock') {
                $this->alerts->open(
                    $pond->id,
                    'interlock',
                    $actuator,
                    'warning',
                    null,
                    $request->input('reason') ?: "Interlock memaksa {$actuator} mati.",
                    $at,
                );
            }

            return response()->json(['actuator_event_id' => $event->id], Response::HTTP_CREATED);
        }

        // sensor_fault
        $sensor = $request->string('sensor')->toString();
        $metric = match ($sensor) {
            'water_temp' => 'water_temp_c',
            'level' => 'water_level_cm',
            default => $sensor,
        };

        $alert = $this->alerts->open(
            $pond->id,
            'sensor_fault',
            $metric,
            'danger',
            null,
            $request->input('reason') ?: "Sensor {$sensor} gagal dibaca.",
            $at,
        );

        return response()->json(['alert_id' => $alert->id], Response::HTTP_CREATED);
    }

    public function acks(IngestAckRequest $request): JsonResponse
    {
        $device = $this->findDevice($request->string('device_uid')->toString());
        $pond = $device->pond;

        if (! $pond instanceof Pond) {
            return response()->json(['message' => 'Perangkat belum ditautkan ke kolam.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $command = Command::query()
            ->where('id', $request->string('id')->toString())
            ->where('pond_id', $pond->id)
            ->first();

        if (! $command) {
            return response()->json(['message' => 'Perintah tidak ditemukan.'], Response::HTTP_NOT_FOUND);
        }

        $now = now();
        $ok = $request->boolean('ok');
        $reason = $request->input('reason');

        $command->forceFill([
            'status' => $ok ? 'acked' : 'failed',
            'reason' => $reason,
            'acked_at' => $now,
        ])->save();

        $device->forceFill(['last_seen_at' => $now, 'is_online' => true])->save();
        $this->alerts->resolve($pond->id, 'offline', null, $now);

        if (! $ok) {
            $this->alerts->open(
                $pond->id,
                'command_failed',
                $command->type,
                'warning',
                null,
                $reason ?: "Perintah {$command->type} gagal dieksekusi perangkat.",
                $now,
            );
        }

        return response()->json([
            'command_id' => $command->id,
            'status' => $command->status,
        ]);
    }

    public function status(IngestStatusRequest $request): JsonResponse
    {
        $device = $this->findDevice($request->string('device_uid')->toString());
        $status = $request->string('status')->toString();
        $isOnline = $status === 'online';
        $now = now();

        $device->forceFill([
            'is_online' => $isOnline,
            'last_seen_at' => $isOnline ? $now : $device->last_seen_at,
        ])->save();

        $pond = $device->pond;
        if ($pond instanceof Pond) {
            if ($isOnline) {
                $this->alerts->resolve($pond->id, 'offline', null, $now);
            } else {
                $this->alerts->open(
                    $pond->id,
                    'offline',
                    null,
                    'danger',
                    null,
                    "Perangkat {$device->name} offline.",
                    $now,
                );
            }
        }

        return response()->json([
            'device_uid' => $device->uid,
            'is_online' => $device->is_online,
        ]);
    }

    private function findDevice(string $identifier): Device
    {
        return Device::query()
            ->where('uid', $identifier)
            ->orWhere('device_code', $identifier)
            ->firstOrFail();
    }
}
