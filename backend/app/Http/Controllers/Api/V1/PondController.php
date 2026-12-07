<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActuatorStateResource;
use App\Http\Resources\DeviceResource;
use App\Http\Resources\PondResource;
use App\Http\Resources\ReadingResource;
use App\Http\Resources\SpeciesThresholdResource;
use App\Models\ActuatorState;
use App\Models\Pond;
use App\Models\Species;
use App\Services\ConfigPublisher;
use App\Services\DeviceClaimService;
use App\Services\StatusEvaluator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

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
        private readonly DeviceClaimService $claimService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Pond::class);

        $user = $request->user();
        $query = Pond::query()->with(['species.thresholds', 'device', 'actuatorStates']);

        if (! $user->isAdmin()) {
            $query->where(function ($q) use ($user): void {
                $q->where('owner_id', $user->id)
                    ->orWhereHas('users', fn ($uq) => $uq->where('users.id', $user->id));
            });
        }

        return PondResource::collection($query->orderBy('id')->get());
    }

    public function store(Request $request, ConfigPublisher $publisher): JsonResponse
    {
        $this->authorize('create', Pond::class);

        $validated = $request->validate([
            'device_code' => ['required', 'string', 'max:64'],
            'claim_code' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:100'],
            'species_id' => ['required_without:species', 'nullable', 'integer', 'exists:species,id'],
            'species' => ['required_without:species_id', 'nullable'],
            'heater_on_below_c' => ['sometimes', 'nullable', 'numeric', 'between:10,45'],
            'heater_off_above_c' => ['sometimes', 'nullable', 'numeric', 'between:10,45'],
            'filter_mode' => ['sometimes', Rule::in(['manual', 'cycle'])],
            'filter_on_min' => ['sometimes', 'integer', 'min:1', 'max:1440'],
            'filter_every_h' => ['sometimes', 'integer', 'min:1', 'max:24'],
            'feed_max_per_day' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'feed_min_gap_min' => ['sometimes', 'integer', 'min:1', 'max:1440'],
            'feed_max_duration_s' => ['sometimes', 'integer', 'min:1', 'max:300'],
        ]);

        $species = $this->resolveSpecies($validated);
        $user = $request->user();

        $waterTempThreshold = $species->thresholds->firstWhere('metric', 'water_temp_c');
        $defaultOnBelow = $waterTempThreshold?->ideal_min !== null
            ? (float) $waterTempThreshold->ideal_min
            : 25.0;
        $defaultOffAbove = $waterTempThreshold?->ideal_max !== null
            ? min((float) $waterTempThreshold->ideal_max, $defaultOnBelow + 4.0)
            : 29.0;
        if ($defaultOffAbove <= $defaultOnBelow) {
            $defaultOffAbove = $defaultOnBelow + 2.0;
        }

        $heaterOnBelow = array_key_exists('heater_on_below_c', $validated)
            ? $validated['heater_on_below_c']
            : $defaultOnBelow;
        $heaterOffAbove = array_key_exists('heater_off_above_c', $validated)
            ? $validated['heater_off_above_c']
            : $defaultOffAbove;

        if ($heaterOnBelow !== null && $heaterOffAbove !== null && (float) $heaterOnBelow >= (float) $heaterOffAbove) {
            throw ValidationException::withMessages([
                'heater_off_above_c' => ['Suhu mati heater harus lebih tinggi dari suhu nyala heater.'],
            ]);
        }

        $txResult = DB::transaction(function () use (
            $validated,
            $species,
            $user,
            $heaterOnBelow,
            $heaterOffAbove,
        ): array {
            $device = $this->claimService->findByCode($validated['device_code'], lock: true);
            $failure = $this->claimService->validateClaimable($device, $validated['claim_code']);

            if ($failure !== null) {
                return ['failure' => $failure];
            }

            $pond = Pond::query()->create([
                'owner_id' => $user->id,
                'name' => trim($validated['name']),
                'species_id' => $species->id,
                'device_id' => $device->id,
                'heater_on_below_c' => $heaterOnBelow,
                'heater_off_above_c' => $heaterOffAbove,
                'filter_mode' => $validated['filter_mode'] ?? 'cycle',
                'filter_on_min' => $validated['filter_on_min'] ?? 15,
                'filter_every_h' => $validated['filter_every_h'] ?? 2,
                'feed_max_per_day' => $validated['feed_max_per_day'] ?? 4,
                'feed_min_gap_min' => $validated['feed_min_gap_min'] ?? 120,
                'feed_max_duration_s' => $validated['feed_max_duration_s'] ?? 15,
            ]);

            $now = now();
            foreach (['heater' => 'auto', 'filter' => 'cycle', 'feeder' => 'manual'] as $actuator => $mode) {
                ActuatorState::query()->create([
                    'pond_id' => $pond->id,
                    'actuator' => $actuator,
                    'mode' => $mode,
                    'is_on' => false,
                    'updated_at' => $now,
                ]);
            }

            $pond->users()->syncWithoutDetaching([$user->id]);

            $plainToken = Str::random(40);
            $tokenHash = Hash::make($plainToken);

            $device->forceFill([
                'status' => 'claimed',
                'pond_id' => $pond->id,
                'claim_code_hash' => null,
                'token_hash' => $tokenHash,
                'device_token_hash' => $tokenHash,
                'is_online' => true,
            ])->save();

            return [
                'pond' => $pond,
                'device_token' => $plainToken,
            ];
        });

        if (isset($txResult['failure'])) {
            return $this->claimService->failureResponse($txResult['failure']);
        }

        /** @var Pond $pond */
        $pond = $txResult['pond'];

        try {
            $publisher->publishForPond($pond);
        } catch (\Throwable $e) {
            report($e);
        }

        $pond->load(['species.thresholds', 'device', 'actuatorStates']);
        $resource = PondResource::make($pond);

        return response()->json([
            'data' => $resource,
            'pond' => $resource,
            'device_token' => $txResult['device_token'],
        ], Response::HTTP_CREATED);
    }

    private function resolveSpecies(array $validated): Species
    {
        $species = null;

        if (! empty($validated['species_id'])) {
            $species = Species::query()->with('thresholds')->find($validated['species_id']);
        } elseif (array_key_exists('species', $validated) && $validated['species'] !== null) {
            $input = $validated['species'];
            if (is_numeric($input)) {
                $species = Species::query()->with('thresholds')->find((int) $input);
            }
            if (! $species && is_string($input)) {
                $trimmed = strtolower(trim($input));
                $species = Species::query()
                    ->with('thresholds')
                    ->where('slug', $trimmed)
                    ->orWhereRaw('LOWER(name) = ?', [$trimmed])
                    ->first();
            }
        }

        if (! $species) {
            throw ValidationException::withMessages([
                'species' => ['Spesies ikan tidak ditemukan.'],
            ]);
        }

        return $species;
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
