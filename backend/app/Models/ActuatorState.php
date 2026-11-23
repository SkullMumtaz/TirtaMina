<?php

namespace App\Models;

use Database\Factories\ActuatorStateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActuatorState extends Model
{
    /** @use HasFactory<ActuatorStateFactory> */
    use HasFactory;

    public const CREATED_AT = null;

    protected $fillable = [
        'pond_id',
        'actuator',
        'mode',
        'is_on',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'is_on' => 'boolean',
            'updated_at' => 'datetime',
        ];
    }

    public function pond(): BelongsTo
    {
        return $this->belongsTo(Pond::class);
    }
}
