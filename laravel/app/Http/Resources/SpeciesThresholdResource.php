<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SpeciesThresholdResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'metric' => $this->metric,
            'crit_min' => $this->crit_min,
            'ideal_min' => $this->ideal_min,
            'ideal_max' => $this->ideal_max,
            'crit_max' => $this->crit_max,
        ];
    }
}
