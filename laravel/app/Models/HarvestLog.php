<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HarvestLog extends Model
{
    protected $fillable = [
        'pond_id',
        'user_id',
        'harvested_at',
        'fish_count',
        'total_weight_kg',
        'price_per_kg',
        'total_revenue',
        'buyer_name',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'harvested_at' => 'date:Y-m-d',
            'fish_count' => 'integer',
            'total_weight_kg' => 'float',
            'price_per_kg' => 'integer',
            'total_revenue' => 'integer',
        ];
    }

    public function pond(): BelongsTo
    {
        return $this->belongsTo(Pond::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
