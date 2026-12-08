<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeedLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'pond_id' => $this->pond_id,
            'source' => $this->source,
            'duration_s' => $this->duration_s,
            'est_grams' => $this->est_grams,
            'result' => $this->result,
            'reason' => $this->reason,
            'fed_at' => $this->fed_at?->utc()->toIso8601String(),
            'command_id' => $this->command_id,
        ];
    }
}
