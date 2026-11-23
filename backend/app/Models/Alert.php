<?php

namespace App\Models;

use Database\Factories\AlertFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alert extends Model
{
    /** @use HasFactory<AlertFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'pond_id',
        'type',
        'metric',
        'severity',
        'value',
        'message',
        'is_read',
        'opened_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'is_read' => 'boolean',
            'opened_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function pond(): BelongsTo
    {
        return $this->belongsTo(Pond::class);
    }
}
