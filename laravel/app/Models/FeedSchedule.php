<?php

namespace App\Models;

use Database\Factories\FeedScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeedSchedule extends Model
{
    /** @use HasFactory<FeedScheduleFactory> */
    use HasFactory;

    protected $fillable = [
        'pond_id',
        'time',
        'duration_s',
        'days_mask',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'duration_s' => 'integer',
            'days_mask' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function pond(): BelongsTo
    {
        return $this->belongsTo(Pond::class);
    }
}
