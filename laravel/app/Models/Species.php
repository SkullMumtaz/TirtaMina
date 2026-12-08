<?php

namespace App\Models;

use Database\Factories\SpeciesFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Species extends Model
{
    /** @use HasFactory<SpeciesFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'is_verified',
        'source_note',
    ];

    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
        ];
    }

    public function thresholds(): HasMany
    {
        return $this->hasMany(SpeciesThreshold::class);
    }

    public function ponds(): HasMany
    {
        return $this->hasMany(Pond::class);
    }
}
