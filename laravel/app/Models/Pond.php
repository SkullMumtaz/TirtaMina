<?php

namespace App\Models;

use Database\Factories\PondFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pond extends Model
{
    /** @use HasFactory<PondFactory> */
    use HasFactory;

    protected $fillable = [
        'owner_id',
        'name',
        'species_id',
        'device_id',
        'heater_on_below_c',
        'heater_off_above_c',
        'filter_mode',
        'filter_on_min',
        'filter_every_h',
        'feed_max_per_day',
        'feed_min_gap_min',
        'feed_max_duration_s',
        'grams_per_second',
        'calibrated_at',
    ];

    protected function casts(): array
    {
        return [
            'heater_on_below_c' => 'float',
            'heater_off_above_c' => 'float',
            'filter_on_min' => 'integer',
            'filter_every_h' => 'integer',
            'feed_max_per_day' => 'integer',
            'feed_min_gap_min' => 'integer',
            'feed_max_duration_s' => 'integer',
            'grams_per_second' => 'float',
            'calibrated_at' => 'datetime',
        ];
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user): void {
            $q->where('ponds.owner_id', $user->id)
                ->orWhereHas('users', fn (Builder $uq) => $uq->where('users.id', $user->id));
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function species(): BelongsTo
    {
        return $this->belongsTo(Species::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_pond');
    }

    public function readings(): HasMany
    {
        return $this->hasMany(Reading::class);
    }

    public function hourlyReadings(): HasMany
    {
        return $this->hasMany(ReadingHourly::class);
    }

    public function actuatorStates(): HasMany
    {
        return $this->hasMany(ActuatorState::class);
    }

    public function actuatorEvents(): HasMany
    {
        return $this->hasMany(ActuatorEvent::class);
    }

    public function commands(): HasMany
    {
        return $this->hasMany(Command::class);
    }

    public function feedSchedules(): HasMany
    {
        return $this->hasMany(FeedSchedule::class);
    }

    public function feedLogs(): HasMany
    {
        return $this->hasMany(FeedLog::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }
}
