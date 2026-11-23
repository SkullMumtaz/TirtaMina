<?php

namespace App\Services;

use App\Jobs\SendCommandJob;
use App\Models\Alert;
use App\Models\Command;
use App\Models\FeedLog;
use App\Models\Pond;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommandService
{
    public function sendActuatorCommand(Pond $pond, User $user, string $actuator, string $action): Command
    {
        $pond->loadMissing(['device', 'species.thresholds']);

        if (! $pond->device) {
            throw ValidationException::withMessages([
                'device' => ['Kolam belum terhubung ke perangkat ESP32.'],
            ]);
        }

        if ($action === 'on') {
            $this->assertInterlocksAllowOn($pond, $actuator);
        }

        $command = Command::query()->create([
            'pond_id' => $pond->id,
            'user_id' => $user->id,
            'type' => $actuator,
            'payload' => ['action' => $action],
            'status' => 'pending',
            'created_at' => now(),
        ]);

        SendCommandJob::dispatch($command->id);

        return $command;
    }

    public function sendFeedCommand(Pond $pond, User $user, int $durationSeconds): Command
    {
        $command = DB::transaction(function () use ($pond, $user, $durationSeconds): Command {
            // Serialize per-pond feed cap and min-gap checks across concurrent requests.
            $lockedPond = Pond::query()->with('device')->lockForUpdate()->findOrFail($pond->id);

            if (! $lockedPond->device) {
                throw ValidationException::withMessages([
                    'device' => ['Kolam belum terhubung ke perangkat ESP32.'],
                ]);
            }

            if ($durationSeconds > $lockedPond->feed_max_duration_s) {
                throw ValidationException::withMessages([
                    'duration_s' => ["Durasi melebihi batas maksimum ({$lockedPond->feed_max_duration_s} detik)."],
                ]);
            }

            $wibStartUtc = now('Asia/Jakarta')->startOfDay()->utc();
            $wibEndUtc = now('Asia/Jakarta')->endOfDay()->utc();

            $fedTodayCount = FeedLog::query()
                ->where('pond_id', $lockedPond->id)
                ->where('result', 'ok')
                ->whereBetween('fed_at', [$wibStartUtc, $wibEndUtc])
                ->count();

            $inflightFeedCount = Command::query()
                ->where('pond_id', $lockedPond->id)
                ->where('type', 'feed')
                ->whereIn('status', ['pending', 'sent'])
                ->whereBetween('created_at', [$wibStartUtc, $wibEndUtc])
                ->count();

            if (($fedTodayCount + $inflightFeedCount) >= $lockedPond->feed_max_per_day) {
                throw ValidationException::withMessages([
                    'feed' => ["Batas pemberian pakan harian ({$lockedPond->feed_max_per_day}x) sudah tercapai."],
                ]);
            }

            $gapCutoff = now()->subMinutes($lockedPond->feed_min_gap_min);

            $recentFeed = FeedLog::query()
                ->where('pond_id', $lockedPond->id)
                ->where('result', 'ok')
                ->where('fed_at', '>', $gapCutoff)
                ->exists();

            $recentCommand = Command::query()
                ->where('pond_id', $lockedPond->id)
                ->where('type', 'feed')
                ->whereIn('status', ['pending', 'sent', 'acked'])
                ->where('created_at', '>', $gapCutoff)
                ->exists();

            if ($recentFeed || $recentCommand) {
                throw ValidationException::withMessages([
                    'feed' => ["Jeda minimum antar pemberian pakan ({$lockedPond->feed_min_gap_min} menit) belum terpenuhi."],
                ]);
            }

            return Command::query()->create([
                'pond_id' => $lockedPond->id,
                'user_id' => $user->id,
                'type' => 'feed',
                'payload' => [
                    'action' => 'feed',
                    'duration_s' => $durationSeconds,
                ],
                'status' => 'pending',
                'created_at' => now(),
            ]);
        });

        SendCommandJob::dispatch($command->id);

        return $command;
    }

    private function assertInterlocksAllowOn(Pond $pond, string $actuator): void
    {
        $latest = $pond->readings()->latest('recorded_at')->latest('id')->first();
        $thresholds = $pond->species?->thresholds->keyBy('metric') ?? collect();

        $levelCritMin = $thresholds->get('water_level_cm')?->crit_min;
        $levelFault = Alert::query()
            ->where('pond_id', $pond->id)
            ->where('type', 'sensor_fault')
            ->where('metric', 'water_level_cm')
            ->whereNull('resolved_at')
            ->exists();

        if ($levelFault || ! $latest || $latest->water_level_cm === null) {
            throw ValidationException::withMessages([
                'interlock' => ['Interlock aktif: tinggi air tidak diketahui atau sensor level bermasalah.'],
            ]);
        }

        if ($levelCritMin !== null && $latest->water_level_cm < $levelCritMin) {
            throw ValidationException::withMessages([
                'interlock' => ["Interlock aktif: tinggi air ({$latest->water_level_cm} cm) di bawah batas kritis ({$levelCritMin} cm)."],
            ]);
        }

        if ($actuator === 'heater') {
            $tempFault = Alert::query()
                ->where('pond_id', $pond->id)
                ->where('type', 'sensor_fault')
                ->where('metric', 'water_temp_c')
                ->whereNull('resolved_at')
                ->exists();

            if ($tempFault || $latest->water_temp_c === null) {
                throw ValidationException::withMessages([
                    'interlock' => ['Interlock aktif: sensor suhu air bermasalah atau data tidak tersedia.'],
                ]);
            }

            $tempCritMax = $thresholds->get('water_temp_c')?->crit_max;
            if ($tempCritMax !== null && $latest->water_temp_c >= $tempCritMax) {
                throw ValidationException::withMessages([
                    'interlock' => ["Interlock aktif: suhu air ({$latest->water_temp_c}°C) mencapai atau melebihi batas kritis atas ({$tempCritMax}°C)."],
                ]);
            }
        }
    }
}
