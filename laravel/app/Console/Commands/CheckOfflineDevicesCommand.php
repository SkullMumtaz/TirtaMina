<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Models\Pond;
use App\Services\AlertService;
use Illuminate\Console\Command;

class CheckOfflineDevicesCommand extends Command
{
    protected $signature = 'devices:check-offline {--seconds=90 : Offline threshold in seconds (default 3x 30s interval)}';

    protected $description = 'Mark devices offline when telemetry is stale and open offline alerts';

    public function handle(AlertService $alerts): int
    {
        $seconds = max(1, (int) $this->option('seconds'));
        $now = now();
        $cutoff = $now->copy()->subSeconds($seconds);

        $staleDevices = Device::query()
            ->with('pond')
            ->where('is_online', true)
            ->where(function ($q) use ($cutoff): void {
                $q->whereNull('last_seen_at')
                    ->orWhere('last_seen_at', '<', $cutoff);
            })
            ->get();

        foreach ($staleDevices as $device) {
            $device->forceFill(['is_online' => false])->save();

            if ($device->pond instanceof Pond) {
                $alerts->open(
                    $device->pond->id,
                    'offline',
                    null,
                    'danger',
                    null,
                    "Perangkat {$device->name} offline (tidak ada data > {$seconds} dtk).",
                    $now,
                );
            }
        }

        $this->info('Marked '.$staleDevices->count().' device(s) offline.');

        return self::SUCCESS;
    }
}
