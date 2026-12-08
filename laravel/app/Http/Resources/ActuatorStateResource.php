<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActuatorStateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'actuator' => $this->actuator,
            'mode' => $this->mode,
            'is_on' => $this->is_on,
            'updated_at' => $this->updated_at?->utc()->toIso8601String(),
        ];
    }
}
