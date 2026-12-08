<?php

namespace App\Services;

use App\Models\SpeciesThreshold;
use Illuminate\Support\Collection;

class StatusEvaluator
{
    public const EVALUATED_METRICS = ['ph', 'water_temp_c', 'water_level_cm'];

    /**
     * Evaluate a single metric against a species threshold row.
     * Returns one of: normal, warning, danger, unknown.
     */
    public function evaluate(string $metric, ?float $value, ?SpeciesThreshold $threshold): string
    {
        if (! in_array($metric, self::EVALUATED_METRICS, true)) {
            return 'unknown';
        }

        if ($value === null || ! is_finite($value) || $threshold === null) {
            return 'unknown';
        }

        $hasAnyBound = $threshold->crit_min !== null
            || $threshold->ideal_min !== null
            || $threshold->ideal_max !== null
            || $threshold->crit_max !== null;

        if (! $hasAnyBound) {
            return 'unknown';
        }

        if ($threshold->crit_min !== null && $value < $threshold->crit_min) {
            return 'danger';
        }

        if ($threshold->crit_max !== null && $value > $threshold->crit_max) {
            return 'danger';
        }

        if ($threshold->ideal_min !== null && $value < $threshold->ideal_min) {
            return 'warning';
        }

        if ($threshold->ideal_max !== null && $value > $threshold->ideal_max) {
            return 'warning';
        }

        return 'normal';
    }

    /**
     * Evaluate all thresholded metrics from a reading-like array or model.
     *
     * @param  Collection<string, SpeciesThreshold>  $thresholdsByMetric
     * @return array<string, string>
     */
    public function evaluateAll(array $values, Collection $thresholdsByMetric): array
    {
        $statuses = [];

        foreach (self::EVALUATED_METRICS as $metric) {
            $raw = $values[$metric] ?? null;
            $val = $raw === null ? null : (float) $raw;
            $statuses[$metric] = $this->evaluate($metric, $val, $thresholdsByMetric->get($metric));
        }

        return $statuses;
    }
}
