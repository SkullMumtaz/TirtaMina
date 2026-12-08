<?php

namespace App\Models;

use Database\Factories\DeviceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Device extends Model
{
    /** @use HasFactory<DeviceFactory> */
    use HasFactory;

    protected $fillable = [
        'uid',
        'device_code',
        'name',
        'token_hash',
        'claim_code_hash',
        'device_token_hash',
        'status',
        'pond_id',
        'last_seen_at',
        'firmware',
        'rssi',
        'is_online',
        'config_version',
    ];

    protected $hidden = [
        'token_hash',
        'claim_code_hash',
        'device_token_hash',
    ];

    protected static function booted(): void
    {
        static::saving(function (Device $device): void {
            $deviceCodeDirty = $device->isDirty('device_code') && filled($device->device_code);
            $uidDirty = $device->isDirty('uid') && filled($device->uid);

            if ($deviceCodeDirty && (! $uidDirty || blank($device->uid))) {
                $device->uid = $device->device_code;
            } elseif ($uidDirty && (! $deviceCodeDirty || blank($device->device_code))) {
                $device->device_code = $device->uid;
            }

            if ($device->isDirty('device_token_hash')) {
                $device->token_hash = $device->device_token_hash;
            } elseif ($device->isDirty('token_hash') || ($device->token_hash !== null && $device->device_token_hash === null)) {
                $device->device_token_hash = $device->token_hash;
            }
        });
    }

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
        return $this->hasOne(Pond::class, 'device_id');
    }

    public function belongsToPond(): BelongsTo
    {
        return $this->belongsTo(Pond::class, 'pond_id');
    }

    public function isRecentlySeen(int $withinSeconds = 60): bool
    {
        return $this->last_seen_at !== null
            && $this->last_seen_at->greaterThanOrEqualTo(now()->subSeconds($withinSeconds));
    }

    public function isClaimed(): bool
    {
        return $this->status === 'claimed'
            || $this->pond_id !== null
            || $this->pond()->exists();
    }
}
