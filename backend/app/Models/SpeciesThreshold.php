<?php

namespace App\Models;

use Database\Factories\SpeciesThresholdFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpeciesThreshold extends Model
{
    /** @use HasFactory<SpeciesThresholdFactory> */
    use HasFactory;

    protected $fillable = [
        'species_id',
        'metric',
        'crit_min',
        'ideal_min',
        'ideal_max',
        'crit_max',
    ];

    protected function casts(): array
    {
        return [
            'crit_min' => 'float',
            'ideal_min' => 'float',
            'ideal_max' => 'float',
            'crit_max' => 'float',
        ];
    }

    public function species(): BelongsTo
    {
        return $this->belongsTo(Species::class);
    }
}
