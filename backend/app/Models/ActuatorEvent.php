<?php

namespace App\Models;

use Database\Factories\ActuatorEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActuatorEvent extends Model
{
    /** @use HasFactory<ActuatorEventFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'pond_id',
        'actuator',
        'state',
        'source',
        'at',
    ];

    protected function casts(): array
    {
        return [
            'state' => 'boolean',
            'at' => 'datetime',
        ];
    }

    public function pond(): BelongsTo
    {
        return $this->belongsTo(Pond::class);
    }
}
