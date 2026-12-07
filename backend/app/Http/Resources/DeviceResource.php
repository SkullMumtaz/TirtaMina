<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeviceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uid' => $this->uid,
            'device_code' => $this->device_code ?? $this->uid,
            'name' => $this->name,
            'status' => $this->status ?? ($this->pond_id !== null ? 'claimed' : 'unclaimed'),
            'pond_id' => $this->pond_id,
            'is_online' => $this->is_online,
            'last_seen_at' => $this->last_seen_at?->utc()->toIso8601String(),
            'firmware' => $this->firmware,
            'rssi' => $this->rssi,
            'config_version' => $this->config_version,
        ];
    }
}
