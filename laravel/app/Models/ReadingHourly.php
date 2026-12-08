<?php

namespace App\Models;

use Database\Factories\ReadingHourlyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReadingHourly extends Model
{
    /** @use HasFactory<ReadingHourlyFactory> */
    use HasFactory;

    protected $table = 'readings_hourly';

    public $timestamps = false;

    protected $fillable = [
        'pond_id',
        'hour_at',
        'ph_avg',
        'ph_min',
        'ph_max',
        'water_temp_c_avg',
        'water_temp_c_min',
        'water_temp_c_max',
        'air_temp_c_avg',
        'air_temp_c_min',
        'air_temp_c_max',
        'humidity_pct_avg',
        'humidity_pct_min',
        'humidity_pct_max',
        'water_level_cm_avg',
        'water_level_cm_min',
        'water_level_cm_max',
        'sample_count',
    ];

    protected function casts(): array
    {
        return [
            'hour_at' => 'datetime',
            'ph_avg' => 'float',
            'ph_min' => 'float',
            'ph_max' => 'float',
            'water_temp_c_avg' => 'float',
            'water_temp_c_min' => 'float',
            'water_temp_c_max' => 'float',
            'air_temp_c_avg' => 'float',
            'air_temp_c_min' => 'float',
            'air_temp_c_max' => 'float',
            'humidity_pct_avg' => 'float',
            'humidity_pct_min' => 'float',
            'humidity_pct_max' => 'float',
            'water_level_cm_avg' => 'float',
            'water_level_cm_min' => 'float',
            'water_level_cm_max' => 'float',
            'sample_count' => 'integer',
        ];
    }

    public function pond(): BelongsTo
    {
        return $this->belongsTo(Pond::class);
    }
}
