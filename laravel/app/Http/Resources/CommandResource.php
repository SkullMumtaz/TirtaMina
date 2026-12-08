<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommandResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'pond_id' => $this->pond_id,
            'user_id' => $this->user_id,
            'type' => $this->type,
            'payload' => $this->payload,
            'status' => $this->status,
            'reason' => $this->reason,
            'created_at' => $this->created_at?->utc()->toIso8601String(),
            'sent_at' => $this->sent_at?->utc()->toIso8601String(),
            'acked_at' => $this->acked_at?->utc()->toIso8601String(),
        ];
    }
}
