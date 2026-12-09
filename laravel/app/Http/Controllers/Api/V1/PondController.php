<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActuatorStateResource;
use App\Http\Resources\DeviceResource;
use App\Http\Resources\PondResource;
use App\Http\Resources\ReadingResource;
use App\Http\Resources\SpeciesThresholdResource;
use App\Models\ActuatorState;
use App\Models\Device;
use App\Models\Pond;
use App\Models\Species;
use App\Models\User;
use App\Services\ConfigPublisher;
use App\Services\StatusEvaluator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Pond::class);

        $user = $request->user();
        $ponds = Pond::query()
            ->accessibleBy($user)
            ->with(['species.thresholds', 'device', 'actuatorStates'])
            ->orderBy('id')
            ->get();

        return PondResource::collection($ponds);
    }

    public function store(Request $request, ConfigPublisher $publisher): JsonResponse
    {
        $this->authorize('create', Pond::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'species_id' => ['required_without:species', 'nullable', 'integer', 'exists:species,id'],
            'species' => ['required_without:species_id', 'nullable'],
            'device_id' => ['sometimes', 'nullable', 'integer', 'exists:devices,id'],
            'device_uid' => ['sometimes', 'nullable', 'string', 'max:64'],
            'claim_code' => ['sometimes', 'nullable', 'string', 'max:64'],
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

        $pond = DB::transaction(function () use (
            $validated,
            $species,
            $user,
            $heaterOnBelow,
            $heaterOffAbove,
        ): Pond {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $maxPonds = (int) config('tirtamina.max_ponds_per_user', 10);
            if (! $user->isAdmin() && $maxPonds > 0) {
                $ownedCount = Pond::query()->where('owner_id', $user->id)->count();
                if ($ownedCount >= $maxPonds) {
                    throw ValidationException::withMessages([
                        'pond' => ["Batas maksimal {$maxPonds} kolam per akun telah tercapai."],
                    ]);
                }
            }

            $device = $this->resolveBindableDevice($validated, $user);

            $pond = Pond::query()->create([
                'owner_id' => $user->id,
                'name' => trim($validated['name']),
                'species_id' => $species->id,
                'device_id' => $device?->id,
                'heater_on_below_c' => $heaterOnBelow,
                'heater_off_above_c' => $heaterOffAbove,
                'filter_mode' => $validated['filter_mode'] ?? 'cycle',
                'filter_on_min' => $validated['filter_on_min'] ?? 15,
                'filter_every_h' => $validated['filter_every_h'] ?? 2,
                'feed_max_per_day' => $validated['feed_max_per_day'] ?? 4,
                'feed_min_gap_min' => $validated['feed_min_gap_min'] ?? 120,
                'feed_max_duration_s' => $validated['feed_max_duration_s'] ?? 15,
            ]);

            if ($device) {
                $device->forceFill([
                    'status' => 'claimed',
                    'pond_id' => $pond->id,
                    'claim_code_hash' => null,
                ])->save();
            }

            $now = now();
            foreach (['heater' => 'auto', 'filter' => $pond->filter_mode, 'feeder' => 'manual'] as $actuator => $mode) {
                ActuatorState::query()->create([
                    'pond_id' => $pond->id,
                    'actuator' => $actuator,
                    'mode' => $mode,
                    'is_on' => false,
                    'updated_at' => $now,
                ]);
            }

            $pond->users()->syncWithoutDetaching([$user->id]);

            return $pond;
        });

        if ($pond->device_id !== null) {
            try {
                $publisher->publishForPond($pond);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $pond->load(['species.thresholds', 'device', 'actuatorStates']);
        $resource = PondResource::make($pond);

        return response()->json([
            'data' => $resource,
            'pond' => $resource,
        ], Response::HTTP_CREATED);
    }

    private function resolveBindableDevice(array $validated, User $user): ?Device
    {
        $hasDeviceId = ! empty($validated['device_id']);
        $rawUid = isset($validated['device_uid']) ? trim((string) $validated['device_uid']) : '';

        if (! $hasDeviceId && $rawUid === '') {
            return null;
        }

        $device = $hasDeviceId
            ? Device::query()->whereKey($validated['device_id'])->lockForUpdate()->first()
            : Device::query()
                ->where(function ($q) use ($rawUid): void {
                    $q->where('uid', $rawUid)->orWhere('device_code', $rawUid);
                })
                ->lockForUpdate()
                ->first();

        if (! $device) {
            throw ValidationException::withMessages([
                'device_uid' => ['Perangkat tidak ditemukan.'],
            ]);
        }

        if ($device->isClaimed() || Pond::query()->where('device_id', $device->id)->exists()) {
            throw ValidationException::withMessages([
                'device_id' => ['Perangkat ini sudah tertaut ke kolam lain.'],
                'device_uid' => ['Perangkat ini sudah tertaut ke kolam lain.'],
            ]);
        }

        if (! $user->isAdmin() && filled($device->claim_code_hash)) {
            $claimCode = trim((string) ($validated['claim_code'] ?? ''));
            if ($claimCode === '' || ! Hash::check($claimCode, $device->claim_code_hash)) {
                throw ValidationException::withMessages([
                    'claim_code' => ['Kode klaim perangkat tidak valid.'],
                ]);
            }
        }

        return $device;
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

    public function destroy(Pond $pond, ConfigPublisher $publisher): JsonResponse
    {
        $this->authorize('delete', $pond);

        $linkedDevices = Device::query()
            ->where('pond_id', $pond->id)
            ->when($pond->device_id, fn ($q) => $q->orWhere('id', $pond->device_id))
            ->get();

        DB::transaction(function () use ($pond, $linkedDevices): void {
            // Cascade delete pond-owned records via DB foreign keys and permanently remove linked device(s).
            $pond->delete();

            foreach ($linkedDevices as $device) {
                $device->delete();
            }
        });

        foreach ($linkedDevices as $device) {
            try {
                $publisher->clearForDevice($device);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'message' => 'Kolam berhasil dihapus.',
        ]);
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
