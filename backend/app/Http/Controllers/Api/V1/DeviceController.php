<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DeviceResource;
use App\Models\Device;
use App\Services\DeviceClaimService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class DeviceController extends Controller
{
    public function __construct(
        private readonly DeviceClaimService $claimService,
    ) {}

    public function verify(Request $request): JsonResponse
    {
        $this->authorize('verify', Device::class);

        $validated = $request->validate([
            'device_code' => ['required', 'string', 'max:64'],
            'claim_code' => ['required', 'string', 'max:64'],
        ]);

        $device = $this->claimService->findByCode($validated['device_code']);
        $failure = $this->claimService->validateClaimable($device, $validated['claim_code']);

        if ($failure !== null) {
            return $this->claimService->failureResponse($failure);
        }

        return response()->json([
            'ok' => true,
            'status' => 'ok',
            'message' => 'Perangkat terhubung dan siap diklaim.',
            'device' => [
                'device_code' => $device->device_code ?? $device->uid,
                'uid' => $device->uid,
                'name' => $device->name,
                'is_online' => (bool) $device->is_online,
                'last_seen_at' => $device->last_seen_at?->utc()->toIso8601String(),
            ],
        ]);
    }

    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Device::class);

        return DeviceResource::collection(Device::query()->orderBy('id')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Device::class);

        $validated = $request->validate([
            'uid' => ['required', 'string', 'max:64', 'alpha_dash', 'unique:devices,uid'],
            'name' => ['required', 'string', 'max:100'],
        ]);

        $plainToken = Str::random(40);

        $device = Device::query()->create([
            'uid' => $validated['uid'],
            'name' => $validated['name'],
            'token_hash' => Hash::make($plainToken),
            'is_online' => false,
            'config_version' => 1,
        ]);

        return response()->json([
            'data' => DeviceResource::make($device),
            'token' => $plainToken,
        ], Response::HTTP_CREATED);
    }

    public function rotateToken(Device $device): JsonResponse
    {
        $this->authorize('rotateToken', $device);

        $plainToken = Str::random(40);
        $device->forceFill(['token_hash' => Hash::make($plainToken)])->save();

        return response()->json([
            'data' => DeviceResource::make($device),
            'token' => $plainToken,
        ]);
    }
}
