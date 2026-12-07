<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AlertResource;
use App\Models\Alert;
use App\Models\Pond;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AlertController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'pond_id' => ['nullable', 'integer', 'exists:ponds,id'],
            'severity' => ['nullable', Rule::in(['info', 'warning', 'danger'])],
            'type' => ['nullable', Rule::in(['threshold', 'offline', 'sensor_fault', 'command_failed', 'interlock'])],
            'unread' => ['nullable', Rule::in(['0', '1', 'true', 'false', 0, 1, true, false])],
            'open' => ['nullable', Rule::in(['0', '1', 'true', 'false', 0, 1, true, false])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $user = $request->user();
        $query = Alert::query()->with('pond');

        if (isset($validated['pond_id'])) {
            $pond = Pond::query()->findOrFail($validated['pond_id']);
            $this->authorize('view', $pond);
            $query->where('pond_id', $pond->id);
        } elseif (! $user->isAdmin()) {
            $pondIds = Pond::query()
                ->where('owner_id', $user->id)
                ->orWhereHas('users', fn ($q) => $q->where('users.id', $user->id))
                ->pluck('ponds.id');
            $query->whereIn('pond_id', $pondIds);
        }

        $unreadCount = (clone $query)->where('is_read', false)->count();

        if (isset($validated['severity'])) {
            $query->where('severity', $validated['severity']);
        }
        if (isset($validated['type'])) {
            $query->where('type', $validated['type']);
        }
        if (array_key_exists('unread', $validated) && $validated['unread'] !== null) {
            $query->where('is_read', ! $request->boolean('unread'));
        }
        if ($request->boolean('open')) {
            $query->whereNull('resolved_at');
        }

        $paginator = $query
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        return AlertResource::collection($paginator)->additional([
            'meta' => ['unread_count' => $unreadCount],
        ]);
    }

    public function markRead(Alert $alert): AlertResource
    {
        $this->authorize('view', $alert->pond);

        if (! $alert->is_read) {
            $alert->forceFill(['is_read' => true])->save();
        }

        return AlertResource::make($alert->load('pond'));
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pond_id' => ['nullable', 'integer', 'exists:ponds,id'],
        ]);

        $user = $request->user();
        $query = Alert::query()->where('is_read', false);

        if (isset($validated['pond_id'])) {
            $pond = Pond::query()->findOrFail($validated['pond_id']);
            $this->authorize('view', $pond);
            $query->where('pond_id', $pond->id);
        } elseif (! $user->isAdmin()) {
            $pondIds = Pond::query()
                ->where('owner_id', $user->id)
                ->orWhereHas('users', fn ($q) => $q->where('users.id', $user->id))
                ->pluck('ponds.id');
            $query->whereIn('pond_id', $pondIds);
        }

        $updated = $query->update(['is_read' => true]);

        return response()->json(['updated' => $updated]);
    }
}
