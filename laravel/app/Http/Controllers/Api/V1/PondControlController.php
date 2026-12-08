<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActuatorStateResource;
use App\Http\Resources\CommandResource;
use App\Http\Resources\PondResource;
use App\Models\ActuatorState;
use App\Models\Pond;
use App\Services\CommandService;
use App\Services\ConfigPublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class PondControlController extends Controller
{
    public function actuators(Pond $pond): AnonymousResourceCollection
    {
        $this->authorize('view', $pond);

        return ActuatorStateResource::collection(
            $pond->actuatorStates()->orderBy('actuator')->get()
        );
    }

    public function updateActuator(Request $request, Pond $pond, string $type, ConfigPublisher $publisher): ActuatorStateResource
    {
        $this->authorize('control', $pond);

        if (! in_array($type, ['heater', 'filter'], true)) {
            abort(404);
        }

        if ($type === 'heater' && $request->hasAny(['heater_on_below_c', 'heater_off_above_c'])) {
            $this->authorize('updateSafetyLimits', $pond);
        }

        $rules = $type === 'heater'
            ? [
                'mode' => ['required', Rule::in(['auto', 'manual'])],
                'heater_on_below_c' => ['sometimes', 'numeric', 'between:10,45'],
                'heater_off_above_c' => ['sometimes', 'numeric', 'between:10,45'],
            ]
            : [
                'mode' => ['required', Rule::in(['manual', 'cycle'])],
                'filter_on_min' => ['sometimes', 'integer', 'min:1', 'max:1440'],
                'filter_every_h' => ['sometimes', 'integer', 'min:1', 'max:24'],
            ];

        $validated = $request->validate($rules);

        if ($type === 'heater') {
            $effectiveOn = $validated['heater_on_below_c'] ?? $pond->heater_on_below_c;
            $effectiveOff = $validated['heater_off_above_c'] ?? $pond->heater_off_above_c;

            if ($effectiveOn !== null && $effectiveOff !== null && (float) $effectiveOn >= (float) $effectiveOff) {
                throw ValidationException::withMessages([
                    'heater_off_above_c' => ['Suhu mati heater harus lebih tinggi dari suhu nyala heater.'],
                ]);
            }

            $pond->fill(array_intersect_key($validated, array_flip(['heater_on_below_c', 'heater_off_above_c'])))->save();
        } else {
            $pond->fill(array_merge(
                ['filter_mode' => $validated['mode']],
                array_intersect_key($validated, array_flip(['filter_on_min', 'filter_every_h']))
            ))->save();
        }

        $state = ActuatorState::query()->updateOrCreate(
            ['pond_id' => $pond->id, 'actuator' => $type],
            ['mode' => $validated['mode'], 'updated_at' => now()],
        );

        $publisher->publishForPond($pond);

        return ActuatorStateResource::make($state);
    }

    public function sendActuatorCommand(Request $request, Pond $pond, string $type, CommandService $commands): JsonResponse
    {
        $this->authorize('control', $pond);

        if (! in_array($type, ['heater', 'filter'], true)) {
            abort(404);
        }

        $validated = $request->validate([
            'action' => ['required', Rule::in(['on', 'off', 'auto'])],
        ]);

        $command = $commands->sendActuatorCommand($pond, $request->user(), $type, $validated['action']);

        return CommandResource::make($command)
            ->response()
            ->setStatusCode(Response::HTTP_ACCEPTED);
    }

    public function feed(Request $request, Pond $pond, CommandService $commands): JsonResponse
    {
        $this->authorize('control', $pond);

        $validated = $request->validate([
            'duration_s' => ['required', 'integer', 'min:1', 'max:300'],
        ]);

        $command = $commands->sendFeedCommand($pond, $request->user(), (int) $validated['duration_s']);

        return CommandResource::make($command)
            ->response()
            ->setStatusCode(Response::HTTP_ACCEPTED);
    }

    public function calibrateFeeder(Request $request, Pond $pond): PondResource
    {
        $this->authorize('control', $pond);

        $validated = $request->validate([
            'test_duration_s' => ['required', 'integer', 'min:1', 'max:300'],
            'weighed_grams' => ['required', 'numeric', 'gt:0', 'max:50000'],
        ]);

        $gramsPerSecond = round(((float) $validated['weighed_grams']) / ((int) $validated['test_duration_s']), 4);

        $pond->forceFill([
            'grams_per_second' => $gramsPerSecond,
            'calibrated_at' => now(),
        ])->save();

        return PondResource::make($pond->load(['species.thresholds', 'device', 'actuatorStates']));
    }
}
