<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActuatorEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'pond_id' => $this->pond_id,
            'actuator' => $this->actuator,
            'state' => $this->state,
            'source' => $this->source,
            'at' => $this->at?->utc()->toIso8601String(),
        ];
    }
}
