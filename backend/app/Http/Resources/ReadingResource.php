<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReadingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'pond_id' => $this->pond_id,
            'ph' => $this->ph,
            'water_temp_c' => $this->water_temp_c,
            'air_temp_c' => $this->air_temp_c,
            'humidity_pct' => $this->humidity_pct,
            'water_level_cm' => $this->water_level_cm,
            'recorded_at' => $this->recorded_at?->utc()->toIso8601String(),
        ];
    }
}
