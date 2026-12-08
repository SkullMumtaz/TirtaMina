<?php

namespace Tests\Unit;

use App\Models\SpeciesThreshold;
use App\Services\StatusEvaluator;
use PHPUnit\Framework\TestCase;

class StatusEvaluatorTest extends TestCase
{
    private StatusEvaluator $evaluator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->evaluator = new StatusEvaluator;
    }

    public function test_boundaries_for_full_threshold_range(): void
    {
        $threshold = new SpeciesThreshold([
            'metric' => 'ph',
            'crit_min' => 5.5,
            'ideal_min' => 6.5,
            'ideal_max' => 8.5,
            'crit_max' => 9.5,
        ]);

        // Danger below crit_min
        $this->assertSame('danger', $this->evaluator->evaluate('ph', 5.49, $threshold));

        // Warning inside [crit_min, ideal_min)
        $this->assertSame('warning', $this->evaluator->evaluate('ph', 5.5, $threshold));
        $this->assertSame('warning', $this->evaluator->evaluate('ph', 6.49, $threshold));

        // Normal inside [ideal_min, ideal_max]
        $this->assertSame('normal', $this->evaluator->evaluate('ph', 6.5, $threshold));
        $this->assertSame('normal', $this->evaluator->evaluate('ph', 7.5, $threshold));
        $this->assertSame('normal', $this->evaluator->evaluate('ph', 8.5, $threshold));

        // Warning inside (ideal_max, crit_max]
        $this->assertSame('warning', $this->evaluator->evaluate('ph', 8.51, $threshold));
        $this->assertSame('warning', $this->evaluator->evaluate('ph', 9.5, $threshold));

        // Danger above crit_max
        $this->assertSame('danger', $this->evaluator->evaluate('ph', 9.51, $threshold));
    }

    public function test_partial_threshold_with_only_crit_min(): void
    {
        $threshold = new SpeciesThreshold([
            'metric' => 'water_level_cm',
            'crit_min' => 40.0,
            'ideal_min' => null,
            'ideal_max' => null,
            'crit_max' => null,
        ]);

        $this->assertSame('danger', $this->evaluator->evaluate('water_level_cm', 39.9, $threshold));
        $this->assertSame('normal', $this->evaluator->evaluate('water_level_cm', 40.0, $threshold));
        $this->assertSame('normal', $this->evaluator->evaluate('water_level_cm', 95.0, $threshold));
    }

    public function test_returns_unknown_for_null_non_finite_missing_threshold_or_informational_metric(): void
    {
        $threshold = new SpeciesThreshold([
            'metric' => 'ph',
            'crit_min' => 5.5,
            'ideal_min' => 6.5,
            'ideal_max' => 8.5,
            'crit_max' => 9.5,
        ]);

        $this->assertSame('unknown', $this->evaluator->evaluate('ph', null, $threshold));
        $this->assertSame('unknown', $this->evaluator->evaluate('ph', NAN, $threshold));
        $this->assertSame('unknown', $this->evaluator->evaluate('ph', INF, $threshold));
        $this->assertSame('unknown', $this->evaluator->evaluate('ph', 7.0, null));
        $this->assertSame('unknown', $this->evaluator->evaluate('air_temp_c', 30.0, $threshold));
        $this->assertSame('unknown', $this->evaluator->evaluate('ph', 7.0, new SpeciesThreshold(['metric' => 'ph'])));
    }
}
