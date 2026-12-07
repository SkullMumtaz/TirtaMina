<?php

namespace App\Services;

use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class DeviceClaimService
{
    public const HEARTBEAT_WINDOW_SECONDS = 60;

    public function findByCode(string $deviceCode, bool $lock = false): ?Device
    {
        $normalized = trim($deviceCode);
        if ($normalized === '') {
            return null;
        }

        $query = Device::query()->where(function ($q) use ($normalized): void {
            $q->where('device_code', $normalized)
                ->orWhere('uid', $normalized);
        });

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    /**
     * Validate that the device exists, is unclaimed, matches the one-time claim code,
     * and has sent a heartbeat within the allowed freshness window.
     *
     * @return array{reason: string, field: string, message: string}|null
     */
    public function validateClaimable(?Device $device, string $claimCode): ?array
    {
        if (! $device) {
            return [
                'reason' => 'invalid_code',
                'field' => 'device_code',
                'message' => 'Kode perangkat atau kode klaim tidak valid.',
            ];
        }

        if ($device->isClaimed()) {
            return [
                'reason' => 'already_claimed',
                'field' => 'device_code',
                'message' => 'Perangkat ini sudah diklaim ke kolam lain.',
            ];
        }

        $normalizedClaimCode = trim($claimCode);
        if ($normalizedClaimCode === '' || ! $device->claim_code_hash || ! Hash::check($normalizedClaimCode, $device->claim_code_hash)) {
            return [
                'reason' => 'invalid_code',
                'field' => 'claim_code',
                'message' => 'Kode perangkat atau kode klaim tidak valid.',
            ];
        }

        if (! $device->isRecentlySeen(self::HEARTBEAT_WINDOW_SECONDS)) {
            return [
                'reason' => 'device_offline',
                'field' => 'device_code',
                'message' => 'Perangkat sedang offline atau belum mengirim sinyal dalam 60 detik terakhir. Pastikan perangkat menyala dan terhubung ke internet.',
            ];
        }

        return null;
    }

    /**
     * @param array{reason: string, field: string, message: string} $failure
     */
    public function failureResponse(array $failure): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => $failure['reason'],
            'reason' => $failure['reason'],
            'message' => $failure['message'],
            'errors' => [
                $failure['field'] => [$failure['message']],
            ],
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
