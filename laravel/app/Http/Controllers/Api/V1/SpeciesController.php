<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SpeciesResource;
use App\Http\Resources\SpeciesThresholdResource;
use App\Models\Species;
use App\Models\SpeciesThreshold;
use App\Services\ConfigPublisher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SpeciesController extends Controller
{
    private const PHYSICAL_RANGES = [
        'ph' => [0.0, 14.0],
        'water_temp_c' => [-5.0, 60.0],
        'water_level_cm' => [0.0, 1000.0],
    ];

    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Species::class);

        return SpeciesResource::collection(
            Species::query()->with('thresholds')->orderBy('id')->get()
        );
    }

    public function thresholds(Species $species): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Species::class);

        return SpeciesThresholdResource::collection(
            $species->thresholds()->orderBy('metric')->get()
        );
    }

    public function updateThresholds(Request $request, Species $species, ConfigPublisher $publisher): SpeciesResource
    {
        $this->authorize('updateThresholds', $species);

        $validated = $request->validate([
            'is_verified' => ['sometimes', 'boolean'],
            'source_note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'thresholds' => ['required', 'array', 'min:1'],
            'thresholds.*.metric' => ['required', 'distinct', Rule::in(['ph', 'water_temp_c', 'water_level_cm'])],
            'thresholds.*.crit_min' => ['nullable', 'numeric'],
            'thresholds.*.ideal_min' => ['nullable', 'numeric'],
            'thresholds.*.ideal_max' => ['nullable', 'numeric'],
            'thresholds.*.crit_max' => ['nullable', 'numeric'],
        ]);

        foreach ($validated['thresholds'] as $idx => $row) {
            [$physMin, $physMax] = self::PHYSICAL_RANGES[$row['metric']];
            $ordered = [];

            foreach (['crit_min', 'ideal_min', 'ideal_max', 'crit_max'] as $bound) {
                $val = $row[$bound] ?? null;
                if ($val === null) {
                    continue;
                }
                $num = (float) $val;
                if ($num < $physMin || $num > $physMax) {
                    throw ValidationException::withMessages([
                        "thresholds.{$idx}.{$bound}" => ["Nilai {$bound} untuk {$row['metric']} harus di antara {$physMin} dan {$physMax}."],
                    ]);
                }
                $ordered[$bound] = $num;
            }

            $prev = null;
            foreach ($ordered as $bound => $num) {
                if ($prev !== null && $num < $prev) {
                    throw ValidationException::withMessages([
                        "thresholds.{$idx}.{$bound}" => ["Urutan ambang {$row['metric']} tidak valid (harus crit_min <= ideal_min <= ideal_max <= crit_max)."],
                    ]);
                }
                $prev = $num;
            }
        }

        DB::transaction(function () use ($species, $validated): void {
            if (array_key_exists('is_verified', $validated) || array_key_exists('source_note', $validated)) {
                $species->fill([
                    'is_verified' => $validated['is_verified'] ?? $species->is_verified,
                    'source_note' => array_key_exists('source_note', $validated) ? $validated['source_note'] : $species->source_note,
                ])->save();
            }

            foreach ($validated['thresholds'] as $row) {
                SpeciesThreshold::query()->updateOrCreate(
                    ['species_id' => $species->id, 'metric' => $row['metric']],
                    [
                        'crit_min' => $row['crit_min'] ?? null,
                        'ideal_min' => $row['ideal_min'] ?? null,
                        'ideal_max' => $row['ideal_max'] ?? null,
                        'crit_max' => $row['crit_max'] ?? null,
                    ],
                );
            }
        });

        $species->load(['thresholds', 'ponds.device', 'ponds.actuatorStates', 'ponds.feedSchedules']);
        foreach ($species->ponds as $pond) {
            $pond->setRelation('species', $species);
            $publisher->publishForPond($pond);
        }

        return SpeciesResource::make($species);
    }
}
