<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Models\Pond;
use App\Services\ReadingIngestService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SimulateTelemetryCommand extends Command
{
    protected $signature = 'tirtamina:simulate
                            {pond_id? : ID kolam tertentu (kosongkan untuk menjalankan semua kolam)}
                            {--interval=5 : Jeda pengiriman data dalam detik}';

    protected $description = 'Menjalankan simulasi data telemetri ESP32 secara real-time untuk semua kolam';

    public function handle(ReadingIngestService $ingestService): int
    {
        $pondId = $this->argument('pond_id');
        $ponds = $pondId
            ? Pond::query()->with('device')->where('id', $pondId)->get()
            : Pond::query()->with('device')->get();

        if ($ponds->isEmpty()) {
            $this->error('Belum ada kolam di database. Buat kolam dulu lewat web!');
            return self::FAILURE;
        }

        $states = [];

        foreach ($ponds as $pond) {
            $device = $pond->device;
            if (! $device) {
                $device = Device::query()->create([
                    'uid' => 'SIM-ESP32-' . $pond->id . '-' . Str::upper(Str::random(4)),
                    'name' => 'Virtual ESP32 (' . $pond->name . ')',
                    'token_hash' => hash('sha256', Str::random(40)),
                    'status' => 'claimed',
                ]);
                $pond->update(['device_id' => $device->id]);
                $this->info("Perangkat ESP32 virtual otomatis ditautkan ke: {$pond->name}");
            }

            $states[$pond->id] = [
                'pond' => $pond,
                'device' => $device,
                'ph' => 7.20,
                'water_temp_c' => 27.5,
                'air_temp_c' => 29.0,
                'humidity_pct' => 78.0,
                'water_level_cm' => 80.0,
            ];
        }

        $interval = max(2, (int) $this->option('interval'));
        $this->info('Memulai simulasi sensor untuk ' . count($states) . " kolam setiap {$interval} detik...");
        $this->warn('Tekan Ctrl + C di terminal kapan saja untuk menghentikan simulasi.');

        while (true) {
            foreach ($states as $id => &$state) {
                $state['ph'] = round(max(6.2, min(8.6, $state['ph'] + (mt_rand(-8, 8) / 100))), 2);
                $state['water_temp_c'] = round(max(24.0, min(31.5, $state['water_temp_c'] + (mt_rand(-3, 3) / 10))), 1);
                $state['air_temp_c'] = round(max(26.0, min(35.0, $state['air_temp_c'] + (mt_rand(-4, 4) / 10))), 1);
                $state['humidity_pct'] = round(max(60.0, min(95.0, $state['humidity_pct'] + (mt_rand(-10, 10) / 10))), 1);
                $state['water_level_cm'] = round(max(55.0, min(98.0, $state['water_level_cm'] + (mt_rand(-5, 5) / 10))), 1);

                $state['device']->update(['last_seen_at' => now()]);

                $ingestService->ingest($state['device'], $state['pond'], [
                    'recorded_at' => now()->toIso8601String(),
                    'ph' => $state['ph'],
                    'water_temp_c' => $state['water_temp_c'],
                    'air_temp_c' => $state['air_temp_c'],
                    'humidity_pct' => $state['humidity_pct'],
                    'water_level_cm' => $state['water_level_cm'],
                ]);

                $this->line(sprintf(
                    '[%s] #%d %s | pH: %.2f | Air: %.1f°C | Tinggi: %.1f cm',
                    now()->format('H:i:s'),
                    $state['pond']->id,
                    $state['pond']->name,
                    $state['ph'],
                    $state['water_temp_c'],
                    $state['water_level_cm']
                ));
            }
            unset($state);

            sleep($interval);
        }
    }
}
