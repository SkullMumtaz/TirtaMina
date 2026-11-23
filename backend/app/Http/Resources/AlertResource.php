<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AlertResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'pond_id' => $this->pond_id,
            'pond_name' => $this->whenLoaded('pond', fn () => $this->pond?->name),
            'type' => $this->type,
            'metric' => $this->metric,
            'severity' => $this->severity,
            'value' => $this->value,
            'message' => $this->message,
            'is_read' => $this->is_read,
            'opened_at' => $this->opened_at?->utc()->toIso8601String(),
            'resolved_at' => $this->resolved_at?->utc()->toIso8601String(),
        ];
    }
}
