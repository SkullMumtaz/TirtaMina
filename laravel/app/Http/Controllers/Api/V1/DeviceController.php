<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DeviceResource;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class DeviceController extends Controller
{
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
