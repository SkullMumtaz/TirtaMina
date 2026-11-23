<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeedScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'pond_id' => $this->pond_id,
            'time' => $this->time,
            'duration_s' => $this->duration_s,
            'days_mask' => $this->days_mask,
            'is_active' => $this->is_active,
        ];
    }
}
