<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActuatorEventResource;
use App\Http\Resources\FeedLogResource;
use App\Models\Pond;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class PondActivityController extends Controller
{
    public function activity(Request $request, Pond $pond): AnonymousResourceCollection
    {
        $this->authorize('view', $pond);

        $validated = $request->validate([
            'actuator' => ['nullable', Rule::in(['heater', 'filter', 'feeder'])],
            'source' => ['nullable', Rule::in(['auto', 'manual', 'interlock', 'schedule'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $pond->actuatorEvents()
            ->orderByDesc('at')
            ->orderByDesc('id');

        if (isset($validated['actuator'])) {
            $query->where('actuator', $validated['actuator']);
        }
        if (isset($validated['source'])) {
            $query->where('source', $validated['source']);
        }

        return ActuatorEventResource::collection(
            $query->paginate((int) ($validated['per_page'] ?? 20))
        );
    }

    public function feedLogs(Request $request, Pond $pond): AnonymousResourceCollection
    {
        $this->authorize('view', $pond);

        $validated = $request->validate([
            'source' => ['nullable', Rule::in(['manual', 'schedule'])],
            'result' => ['nullable', Rule::in(['ok', 'failed', 'skipped'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $pond->feedLogs()
            ->orderByDesc('fed_at')
            ->orderByDesc('id');

        if (isset($validated['source'])) {
            $query->where('source', $validated['source']);
        }
        if (isset($validated['result'])) {
            $query->where('result', $validated['result']);
        }

        return FeedLogResource::collection(
            $query->paginate((int) ($validated['per_page'] ?? 20))
        );
    }
}
