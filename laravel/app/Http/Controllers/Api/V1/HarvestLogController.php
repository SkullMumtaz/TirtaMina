<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\HarvestLog;
use App\Models\Pond;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HarvestLogController extends Controller
{
    public function index(Request $request, Pond $pond): JsonResponse
    {
        $this->authorize('view', $pond);

        $logs = HarvestLog::query()
            ->where('pond_id', $pond->id)
            ->with('user:id,name')
            ->orderByDesc('harvested_at')
            ->orderByDesc('id')
            ->get();

        $summary = [
            'total_harvests' => $logs->count(),
            'total_fish_count' => (int) $logs->sum('fish_count'),
            'total_weight_kg' => round((float) $logs->sum('total_weight_kg'), 2),
            'total_revenue' => (int) $logs->sum('total_revenue'),
        ];

        return response()->json([
            'data' => $logs,
            'summary' => $summary,
        ]);
    }

    public function store(Request $request, Pond $pond): JsonResponse
    {
        $this->authorize('control', $pond);

        $validated = $request->validate([
            'harvested_at' => ['required', 'date'],
            'fish_count' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'total_weight_kg' => ['required', 'numeric', 'min:0.1', 'max:100000'],
            'price_per_kg' => ['required', 'integer', 'min:0', 'max:100000000'],
            'buyer_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $totalRevenue = (int) round((float) $validated['total_weight_kg'] * (int) $validated['price_per_kg']);

        $log = HarvestLog::query()->create([
            'pond_id' => $pond->id,
            'user_id' => $request->user()?->id,
            'harvested_at' => $validated['harvested_at'],
            'fish_count' => $validated['fish_count'] ?? null,
            'total_weight_kg' => $validated['total_weight_kg'],
            'price_per_kg' => $validated['price_per_kg'],
            'total_revenue' => $totalRevenue,
            'buyer_name' => $validated['buyer_name'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        $log->load('user:id,name');

        return response()->json([
            'message' => 'Catatan panen berhasil disimpan.',
            'data' => $log,
        ], 201);
    }

    public function destroy(Pond $pond, HarvestLog $harvestLog): JsonResponse
    {
        $this->authorize('control', $pond);

        if ((int) $harvestLog->pond_id !== (int) $pond->id) {
            abort(404);
        }

        $harvestLog->delete();

        return response()->json([
            'message' => 'Catatan panen berhasil dihapus.',
        ]);
    }
}
