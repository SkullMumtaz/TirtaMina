<?php

namespace App\Http\Middleware;

use App\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class EnsureIngestBridgeToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $provided = $request->bearerToken();
        if (! is_string($provided) || $provided === '') {
            return response()->json(['message' => 'Tidak terotorisasi.'], Response::HTTP_UNAUTHORIZED);
        }

        $expected = config('services.ingest.bridge_token');
        if (is_string($expected) && $expected !== '' && hash_equals($expected, $provided)) {
            return $next($request);
        }

        $deviceIdentifier = trim((string) ($request->input('device_uid') ?? $request->input('device_code') ?? ''));
        if ($deviceIdentifier !== '') {
            $device = Device::query()
                ->where('uid', $deviceIdentifier)
                ->orWhere('device_code', $deviceIdentifier)
                ->first();

            if ($device && $this->matchesDeviceCredential($device, $provided)) {
                $request->attributes->set('authenticated_device', $device);

                return $next($request);
            }
        }

        return response()->json(['message' => 'Tidak terotorisasi.'], Response::HTTP_UNAUTHORIZED);
    }

    private function matchesDeviceCredential(Device $device, string $provided): bool
    {
        $tokenHash = $device->device_token_hash ?: $device->token_hash;
        if (is_string($tokenHash) && $tokenHash !== '' && Hash::check($provided, $tokenHash)) {
            return true;
        }

        return ! $device->isClaimed()
            && is_string($device->claim_code_hash)
            && $device->claim_code_hash !== ''
            && Hash::check($provided, $device->claim_code_hash);
    }
}
