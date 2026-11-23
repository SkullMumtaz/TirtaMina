<?php

namespace App\Models;

use Database\Factories\DeviceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Device extends Model
{
    /** @use HasFactory<DeviceFactory> */
    use HasFactory;

    protected $fillable = [
        'uid',
        'name',
        'token_hash',
        'last_seen_at',
        'firmware',
        'rssi',
        'is_online',
        'config_version',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'rssi' => 'integer',
            'is_online' => 'boolean',
            'config_version' => 'integer',
        ];
    }

    public function pond(): HasOne
    {
        return $this->hasOne(Pond::class);
    }
}
