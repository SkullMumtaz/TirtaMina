<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SpeciesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'is_verified' => $this->is_verified,
            'source_note' => $this->source_note,
            'thresholds' => SpeciesThresholdResource::collection($this->whenLoaded('thresholds')),
        ];
    }
}
