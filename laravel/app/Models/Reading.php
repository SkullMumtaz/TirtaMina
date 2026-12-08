<?php

namespace App\Models;

use Database\Factories\ReadingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reading extends Model
{
    /** @use HasFactory<ReadingFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'pond_id',
        'ph',
        'water_temp_c',
        'air_temp_c',
        'humidity_pct',
        'water_level_cm',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'ph' => 'float',
            'water_temp_c' => 'float',
            'air_temp_c' => 'float',
            'humidity_pct' => 'float',
            'water_level_cm' => 'float',
            'recorded_at' => 'datetime',
        ];
    }

    public function pond(): BelongsTo
    {
        return $this->belongsTo(Pond::class);
    }
}
