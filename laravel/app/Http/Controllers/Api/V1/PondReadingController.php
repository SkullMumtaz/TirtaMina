<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Pond;
use App\Models\Reading;
use App\Models\ReadingHourly;
use App\Support\CsvSanitizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PondReadingController extends Controller
{
    private const ALL_METRICS = ['ph', 'water_temp_c', 'air_temp_c', 'humidity_pct', 'water_level_cm'];

    private const DEFAULT_LIMIT = 500;

    private const MAX_LIMIT = 1000;

    private const MAX_INTERVAL_BUCKETS = 10081;

    public function index(Request $request, Pond $pond): JsonResponse
    {
        $this->authorize('view', $pond);

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'interval' => ['nullable', Rule::in(['raw', 'hour', 'day', '1m', '5m', '15m', '30m', '60m'])],
            'metrics' => ['nullable', 'string'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_INTERVAL_BUCKETS],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $metrics = $this->parseMetrics($validated['metrics'] ?? null);
        $interval = $validated['interval'] ?? 'raw';
        if ($interval === 'raw' && (int) ($validated['limit'] ?? self::DEFAULT_LIMIT) > self::MAX_LIMIT) {
            throw ValidationException::withMessages([
                'limit' => ['Batas data mentah adalah '.self::MAX_LIMIT.' pembacaan.'],
            ]);
        }
        $to = isset($validated['to']) ? Carbon::parse($validated['to'])->utc() : now()->utc();
        $from = isset($validated['from']) ? Carbon::parse($validated['from'])->utc() : $to->copy()->subHours(24);
        $limit = (int) ($validated['limit'] ?? self::DEFAULT_LIMIT);

        if ($interval === 'raw' && isset($validated['per_page'])) {
            $paginator = Reading::query()
                ->where('pond_id', $pond->id)
                ->whereBetween('recorded_at', [$from, $to])
                ->select(array_merge(['id', 'recorded_at'], $metrics))
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->paginate((int) $validated['per_page']);

            $items = $paginator->getCollection()->map(function (Reading $row) use ($metrics): array {
                $item = ['recorded_at' => $row->recorded_at?->utc()->toIso8601String()];
                foreach ($metrics as $m) {
                    $item[$m] = $row->{$m};
                }

                return $item;
            });

            return response()->json([
                'data' => $items,
                'meta' => [
                    'interval' => 'raw',
                    'from' => $from->toIso8601String(),
                    'to' => $to->toIso8601String(),
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ]);
        }

        if ($interval === 'raw') {
            $rows = Reading::query()
                ->where('pond_id', $pond->id)
                ->whereBetween('recorded_at', [$from, $to])
                ->select(array_merge(['id', 'recorded_at'], $metrics))
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->limit($limit + 1)
                ->get();

            $truncated = $rows->count() > $limit;
            $series = $rows->take($limit)->reverse()->values()->map(function (Reading $row) use ($metrics): array {
                $item = ['recorded_at' => $row->recorded_at?->utc()->toIso8601String()];
                foreach ($metrics as $m) {
                    $item[$m] = $row->{$m};
                }

                return $item;
            });

            return response()->json([
                'data' => $series,
                'meta' => [
                    'interval' => 'raw',
                    'from' => $from->toIso8601String(),
                    'to' => $to->toIso8601String(),
                    'limit' => $limit,
                    'truncated' => $truncated,
                ],
            ]);
        }

        if (in_array($interval, ['1m', '5m', '15m', '30m', '60m'], true)) {
            $bucketSeconds = (int) $interval * 60;
            $rows = Reading::query()
                ->where('pond_id', $pond->id)
                ->whereBetween('recorded_at', [$from, $to])
                ->select(array_merge(['recorded_at'], $metrics))
                ->orderBy('recorded_at')
                ->get();

            $buckets = [];
            foreach ($rows as $row) {
                $bucketTimestamp = intdiv($row->recorded_at->getTimestamp(), $bucketSeconds) * $bucketSeconds;
                $buckets[$bucketTimestamp] ??= [
                    'values' => array_fill_keys($metrics, []),
                    'sample_count' => 0,
                ];
                $buckets[$bucketTimestamp]['sample_count']++;
                foreach ($metrics as $metric) {
                    if ($row->{$metric} !== null) {
                        $buckets[$bucketTimestamp]['values'][$metric][] = (float) $row->{$metric};
                    }
                }
            }

            $truncated = count($buckets) > $limit;
            $series = array_slice($buckets, 0, $limit, true);
            $series = collect($series)->map(function (array $bucket, int $timestamp) use ($metrics): array {
                $item = [
                    'recorded_at' => Carbon::createFromTimestampUTC($timestamp)->toIso8601String(),
                    'sample_count' => $bucket['sample_count'],
                ];
                foreach ($metrics as $metric) {
                    $values = $bucket['values'][$metric];
                    $item[$metric] = count($values)
                        ? round(array_sum($values) / count($values), 4)
                        : null;
                }

                return $item;
            })->values();

            return response()->json([
                'data' => $series,
                'meta' => [
                    'interval' => $interval,
                    'from' => $from->toIso8601String(),
                    'to' => $to->toIso8601String(),
                    'limit' => $limit,
                    'truncated' => $truncated,
                ],
            ]);
        }

        if ($interval === 'hour') {
            $rows = ReadingHourly::query()
                ->where('pond_id', $pond->id)
                ->whereBetween('hour_at', [$from, $to])
                ->orderByDesc('hour_at')
                ->limit($limit + 1)
                ->get();

            $truncated = $rows->count() > $limit;
            $series = $rows->take($limit)->reverse()->values()->map(function (ReadingHourly $row) use ($metrics): array {
                $item = [
                    'recorded_at' => $row->hour_at?->utc()->toIso8601String(),
                    'sample_count' => $row->sample_count,
                ];
                foreach ($metrics as $m) {
                    $item[$m] = $row->{"{$m}_avg"};
                    $item["{$m}_min"] = $row->{"{$m}_min"};
                    $item["{$m}_max"] = $row->{"{$m}_max"};
                }

                return $item;
            });

            return response()->json([
                'data' => $series,
                'meta' => [
                    'interval' => 'hour',
                    'from' => $from->toIso8601String(),
                    'to' => $to->toIso8601String(),
                    'limit' => $limit,
                    'truncated' => $truncated,
                ],
            ]);
        }

        // interval === 'day'
        $selects = [
            DB::raw('DATE(hour_at) as day_date'),
            DB::raw('SUM(sample_count) as sample_count'),
        ];
        foreach ($metrics as $m) {
            $selects[] = DB::raw("SUM({$m}_avg * sample_count) / NULLIF(SUM(CASE WHEN {$m}_avg IS NOT NULL THEN sample_count ELSE 0 END), 0) as {$m}_avg");
            $selects[] = DB::raw("MIN({$m}_min) as {$m}_min");
            $selects[] = DB::raw("MAX({$m}_max) as {$m}_max");
        }

        $rows = ReadingHourly::query()
            ->where('pond_id', $pond->id)
            ->whereBetween('hour_at', [$from, $to])
            ->select($selects)
            ->groupBy(DB::raw('DATE(hour_at)'))
            ->orderByDesc('day_date')
            ->limit($limit + 1)
            ->get();

        $truncated = $rows->count() > $limit;
        $series = $rows->take($limit)->reverse()->values()->map(function ($row) use ($metrics): array {
            $item = [
                'recorded_at' => Carbon::parse($row->day_date, 'UTC')->startOfDay()->toIso8601String(),
                'sample_count' => (int) $row->sample_count,
            ];
            foreach ($metrics as $m) {
                $item[$m] = $row->{"{$m}_avg"} === null ? null : round((float) $row->{"{$m}_avg"}, 4);
                $item["{$m}_min"] = $row->{"{$m}_min"} === null ? null : (float) $row->{"{$m}_min"};
                $item["{$m}_max"] = $row->{"{$m}_max"} === null ? null : (float) $row->{"{$m}_max"};
            }

            return $item;
        });

        return response()->json([
            'data' => $series,
            'meta' => [
                'interval' => 'day',
                'from' => $from->toIso8601String(),
                'to' => $to->toIso8601String(),
                'limit' => $limit,
                'truncated' => $truncated,
            ],
        ]);
    }

    public function export(Request $request, Pond $pond): StreamedResponse
    {
        $this->authorize('view', $pond);

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'metrics' => ['nullable', 'string'],
        ]);

        $metrics = $this->parseMetrics($validated['metrics'] ?? null);
        $from = isset($validated['from']) ? Carbon::parse($validated['from'])->utc() : null;
        $to = isset($validated['to']) ? Carbon::parse($validated['to'])->utc() : null;

        $filename = sprintf('tirta-mina-kolam-%d-%s.csv', $pond->id, now('Asia/Jakarta')->format('Ymd-His'));

        return response()->streamDownload(function () use ($pond, $metrics, $from, $to): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_map([CsvSanitizer::class, 'cell'], array_merge(['recorded_at_utc', 'recorded_at_wib'], $metrics)));

            $query = Reading::query()
                ->where('pond_id', $pond->id)
                ->select(array_merge(['id', 'recorded_at'], $metrics))
                ->orderBy('recorded_at')
                ->orderBy('id');

            if ($from) {
                $query->where('recorded_at', '>=', $from);
            }
            if ($to) {
                $query->where('recorded_at', '<=', $to);
            }

            $query->chunk(500, function ($rows) use ($out, $metrics): void {
                foreach ($rows as $row) {
                    $utc = $row->recorded_at->copy()->utc();
                    $wib = $row->recorded_at->copy()->timezone('Asia/Jakarta');

                    $line = [
                        CsvSanitizer::cell($utc->toIso8601String()),
                        CsvSanitizer::cell($wib->format('Y-m-d H:i:s')),
                    ];
                    foreach ($metrics as $m) {
                        $line[] = CsvSanitizer::cell($row->{$m});
                    }

                    fputcsv($out, $line);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return list<string>
     */
    private function parseMetrics(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return self::ALL_METRICS;
        }

        $requested = array_values(array_unique(array_filter(array_map('trim', explode(',', $raw)))));

        foreach ($requested as $metric) {
            if (! in_array($metric, self::ALL_METRICS, true)) {
                throw ValidationException::withMessages([
                    'metrics' => ['Pilihan metrik sensor tidak valid.'],
                ]);
            }
        }

        return $requested;
    }
}
