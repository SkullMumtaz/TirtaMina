<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PondResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'owner_id' => $this->owner_id,
            'name' => $this->name,
            'species_id' => $this->species_id,
            'device_id' => $this->device_id,
            'heater_on_below_c' => $this->heater_on_below_c,
            'heater_off_above_c' => $this->heater_off_above_c,
            'filter_mode' => $this->filter_mode,
            'filter_on_min' => $this->filter_on_min,
            'filter_every_h' => $this->filter_every_h,
            'feed_max_per_day' => $this->feed_max_per_day,
            'feed_min_gap_min' => $this->feed_min_gap_min,
            'feed_max_duration_s' => $this->feed_max_duration_s,
            'grams_per_second' => $this->grams_per_second,
            'calibrated_at' => $this->calibrated_at?->utc()->toIso8601String(),
            'species' => SpeciesResource::make($this->whenLoaded('species')),
            'device' => DeviceResource::make($this->whenLoaded('device')),
            'actuator_states' => ActuatorStateResource::collection($this->whenLoaded('actuatorStates')),
        ];
    }
}
