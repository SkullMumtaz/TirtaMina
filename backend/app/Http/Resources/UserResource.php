<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'avatar_url' => $this->avatar_url,
            'pond_ids' => $this->whenLoaded('ponds', fn () => $this->ponds->pluck('id')->values()->all()),
            'ponds' => $this->whenLoaded('ponds', fn () => $this->ponds->map(fn ($pond) => [
                'id' => $pond->id,
                'name' => $pond->name,
            ])->values()->all()),
        ];
    }
}
