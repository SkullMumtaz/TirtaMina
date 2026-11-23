<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActuatorStateResource;
use App\Http\Resources\DeviceResource;
use App\Http\Resources\PondResource;
use App\Http\Resources\ReadingResource;
use App\Http\Resources\SpeciesThresholdResource;
use App\Models\Pond;
use App\Services\ConfigPublisher;
use App\Services\StatusEvaluator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PondController extends Controller
{
    private const SAFETY_LIMIT_FIELDS = [
        'species_id',
        'heater_on_below_c',
        'heater_off_above_c',
        'feed_max_per_day',
        'feed_min_gap_min',
        'feed_max_duration_s',
    ];

    public function __construct(
        private readonly StatusEvaluator $evaluator,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Pond::class);

        $user = $request->user();
        $query = Pond::query()->with(['species.thresholds', 'device', 'actuatorStates']);

        if (! $user->isAdmin()) {
            $query->whereHas('users', fn ($q) => $q->where('users.id', $user->id));
        }

        return PondResource::collection($query->orderBy('id')->get());
    }

    public function show(Pond $pond): PondResource
    {
        $this->authorize('view', $pond);

        $pond->load(['species.thresholds', 'device', 'actuatorStates']);

        return PondResource::make($pond);
    }

    public function update(Request $request, Pond $pond, ConfigPublisher $publisher): PondResource
    {
        $this->authorize('update', $pond);

        if ($request->hasAny(self::SAFETY_LIMIT_FIELDS)) {
            $this->authorize('updateSafetyLimits', $pond);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'species_id' => ['sometimes', 'integer', 'exists:species,id'],
            'heater_on_below_c' => ['sometimes', 'nullable', 'numeric', 'between:10,45'],
            'heater_off_above_c' => ['sometimes', 'nullable', 'numeric', 'between:10,45'],
            'filter_mode' => ['sometimes', Rule::in(['manual', 'cycle'])],
            'filter_on_min' => ['sometimes', 'integer', 'min:1', 'max:1440'],
            'filter_every_h' => ['sometimes', 'integer', 'min:1', 'max:24'],
            'feed_max_per_day' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'feed_min_gap_min' => ['sometimes', 'integer', 'min:1', 'max:1440'],
            'feed_max_duration_s' => ['sometimes', 'integer', 'min:1', 'max:300'],
        ]);

        $effectiveOn = array_key_exists('heater_on_below_c', $validated)
            ? $validated['heater_on_below_c']
            : $pond->heater_on_below_c;
        $effectiveOff = array_key_exists('heater_off_above_c', $validated)
            ? $validated['heater_off_above_c']
            : $pond->heater_off_above_c;

        if ($effectiveOn !== null && $effectiveOff !== null && (float) $effectiveOn >= (float) $effectiveOff) {
            throw ValidationException::withMessages([
                'heater_off_above_c' => ['Suhu mati heater harus lebih tinggi dari suhu nyala heater.'],
            ]);
        }

        $pond->fill($validated)->save();

        $publisher->publishForPond($pond);

        $pond->load(['species.thresholds', 'device', 'actuatorStates']);

        return PondResource::make($pond);
    }

    public function latest(Pond $pond): JsonResponse
    {
        $this->authorize('view', $pond);

        $pond->load(['species.thresholds', 'device', 'actuatorStates']);

        $reading = $pond->readings()
            ->latest('recorded_at')
            ->latest('id')
            ->first();

        $thresholdsByMetric = $pond->species?->thresholds->keyBy('metric') ?? collect();

        $statuses = $this->evaluator->evaluateAll(
            $reading ? $reading->only(StatusEvaluator::EVALUATED_METRICS) : [],
            $thresholdsByMetric,
        );

        $thresholds = $thresholdsByMetric->mapWithKeys(
            fn ($t, $metric) => [$metric => SpeciesThresholdResource::make($t)]
        );

        $actuators = $pond->actuatorStates->mapWithKeys(
            fn ($a) => [$a->actuator => ActuatorStateResource::make($a)]
        );

        $unreadAlerts = $pond->alerts()->where('is_read', false)->count();

        return response()->json([
            'pond' => PondResource::make($pond),
            'reading' => $reading ? ReadingResource::make($reading) : null,
            'statuses' => $statuses,
            'thresholds' => $thresholds,
            'actuators' => $actuators,
            'device' => $pond->device ? DeviceResource::make($pond->device) : null,
            'unread_alerts_count' => $unreadAlerts,
        ]);
    }
}
