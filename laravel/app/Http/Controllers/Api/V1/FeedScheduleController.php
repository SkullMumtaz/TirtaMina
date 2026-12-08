<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\FeedScheduleResource;
use App\Models\FeedSchedule;
use App\Models\Pond;
use App\Services\ConfigPublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class FeedScheduleController extends Controller
{
    public function index(Pond $pond): AnonymousResourceCollection
    {
        $this->authorize('view', $pond);

        return FeedScheduleResource::collection(
            $pond->feedSchedules()->orderBy('time')->orderBy('id')->get()
        );
    }

    public function store(Request $request, Pond $pond, ConfigPublisher $publisher): JsonResponse
    {
        $this->authorize('control', $pond);

        $validated = $request->validate([
            'time' => ['required', 'date_format:H:i'],
            'duration_s' => ['required', 'integer', 'min:1', 'max:'.$pond->feed_max_duration_s],
            'days_mask' => ['sometimes', 'integer', 'min:0', 'max:127'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $schedule = $pond->feedSchedules()->create([
            'time' => $validated['time'],
            'duration_s' => $validated['duration_s'],
            'days_mask' => $validated['days_mask'] ?? 127,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $publisher->publishForPond($pond);

        return FeedScheduleResource::make($schedule)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(Request $request, Pond $pond, FeedSchedule $schedule, ConfigPublisher $publisher): FeedScheduleResource
    {
        $this->authorize('control', $pond);

        if ($schedule->pond_id !== $pond->id) {
            abort(404);
        }

        $validated = $request->validate([
            'time' => ['sometimes', 'date_format:H:i'],
            'duration_s' => ['sometimes', 'integer', 'min:1', 'max:'.$pond->feed_max_duration_s],
            'days_mask' => ['sometimes', 'integer', 'min:0', 'max:127'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $schedule->fill($validated)->save();

        $publisher->publishForPond($pond);

        return FeedScheduleResource::make($schedule);
    }

    public function destroy(Pond $pond, FeedSchedule $schedule, ConfigPublisher $publisher): JsonResponse
    {
        $this->authorize('control', $pond);

        if ($schedule->pond_id !== $pond->id) {
            abort(404);
        }

        $schedule->delete();
        $publisher->publishForPond($pond);

        return response()->json(['message' => 'Jadwal pakan berhasil dihapus.']);
    }
}
