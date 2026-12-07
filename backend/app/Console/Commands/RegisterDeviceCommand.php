<?php

namespace App\Console\Commands;

use App\Models\Device;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class RegisterDeviceCommand extends Command
{
    protected $signature = 'device:register
        {device_code : Unique device code for the ESP32 controller}
        {--name= : Optional display name for the device}';

    protected $description = 'Register an unclaimed device and issue a one-time claim code';

    public function handle(): int
    {
        $deviceCode = trim((string) $this->argument('device_code'));
        $rawName = trim((string) ($this->option('name') ?? ''));

        $validator = Validator::make([
            'device_code' => $deviceCode,
            'name' => $rawName,
        ], [
            'device_code' => ['required', 'string', 'max:64', 'alpha_dash'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $existing = Device::query()
            ->where('device_code', $deviceCode)
            ->orWhere('uid', $deviceCode)
            ->first();

        if ($existing && $existing->isClaimed()) {
            $this->error("Perangkat '{$deviceCode}' sudah diklaim.");

            return self::FAILURE;
        }

        $claimCode = $this->generateClaimCode();
        $name = $rawName !== '' ? $rawName : ($existing?->name ?: "Unit {$deviceCode}");

        if ($existing) {
            $existing->forceFill([
                'uid' => $deviceCode,
                'device_code' => $deviceCode,
                'name' => $name,
                'claim_code_hash' => Hash::make($claimCode),
                'status' => 'unclaimed',
                'pond_id' => null,
            ])->save();
            $device = $existing;
        } else {
            $device = Device::query()->create([
                'uid' => $deviceCode,
                'device_code' => $deviceCode,
                'name' => $name,
                'claim_code_hash' => Hash::make($claimCode),
                'status' => 'unclaimed',
                'pond_id' => null,
                'is_online' => false,
                'config_version' => 1,
            ]);
        }

        $this->info('Device registered successfully.');
        $this->line("Device Code: {$device->device_code}");
        $this->line("Name: {$device->name}");
        $this->line("Status: {$device->status}");
        $this->line("Claim Code: {$claimCode}");
        $this->warn('Simpan kode klaim ini sekarang — kode hanya ditampilkan satu kali.');

        return self::SUCCESS;
    }

    private function generateClaimCode(int $length = 8): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $maxIndex = strlen($alphabet) - 1;
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, $maxIndex)];
        }

        return $code;
    }
}
