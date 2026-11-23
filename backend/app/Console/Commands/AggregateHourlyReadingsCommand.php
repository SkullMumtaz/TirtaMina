<?php

namespace App\Console\Commands;

use App\Models\Reading;
use App\Models\ReadingHourly;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AggregateHourlyReadingsCommand extends Command
{
    protected $signature = 'readings:aggregate-hourly {--hours=48 : Lookback window in hours (0 = all)}';

    protected $description = 'Aggregate raw sensor readings into readings_hourly buckets';

    public function handle(): int
    {
        $hours = (int) $this->option('hours');
        $driver = DB::getDriverName();
        $hourExpr = $driver === 'sqlite'
            ? "strftime('%Y-%m-%d %H:00:00', recorded_at)"
            : "DATE_FORMAT(recorded_at, '%Y-%m-%d %H:00:00')";

        $query = Reading::query()
            ->select([
                'pond_id',
                DB::raw("{$hourExpr} as hour_at"),
                DB::raw('COUNT(*) as sample_count'),
                DB::raw('AVG(ph) as ph_avg'),
                DB::raw('MIN(ph) as ph_min'),
                DB::raw('MAX(ph) as ph_max'),
                DB::raw('AVG(water_temp_c) as water_temp_c_avg'),
                DB::raw('MIN(water_temp_c) as water_temp_c_min'),
                DB::raw('MAX(water_temp_c) as water_temp_c_max'),
                DB::raw('AVG(air_temp_c) as air_temp_c_avg'),
                DB::raw('MIN(air_temp_c) as air_temp_c_min'),
                DB::raw('MAX(air_temp_c) as air_temp_c_max'),
                DB::raw('AVG(humidity_pct) as humidity_pct_avg'),
                DB::raw('MIN(humidity_pct) as humidity_pct_min'),
                DB::raw('MAX(humidity_pct) as humidity_pct_max'),
                DB::raw('AVG(water_level_cm) as water_level_cm_avg'),
                DB::raw('MIN(water_level_cm) as water_level_cm_min'),
                DB::raw('MAX(water_level_cm) as water_level_cm_max'),
            ])
            ->groupBy('pond_id', DB::raw($hourExpr));

        if ($hours > 0) {
            $query->where('recorded_at', '>=', now()->utc()->subHours($hours)->startOfHour());
        }

        $rows = $query->get()->map(fn ($r) => [
            'pond_id' => $r->pond_id,
            'hour_at' => $r->hour_at,
            'sample_count' => (int) $r->sample_count,
            'ph_avg' => $r->ph_avg === null ? null : round((float) $r->ph_avg, 4),
            'ph_min' => $r->ph_min === null ? null : (float) $r->ph_min,
            'ph_max' => $r->ph_max === null ? null : (float) $r->ph_max,
            'water_temp_c_avg' => $r->water_temp_c_avg === null ? null : round((float) $r->water_temp_c_avg, 4),
            'water_temp_c_min' => $r->water_temp_c_min === null ? null : (float) $r->water_temp_c_min,
            'water_temp_c_max' => $r->water_temp_c_max === null ? null : (float) $r->water_temp_c_max,
            'air_temp_c_avg' => $r->air_temp_c_avg === null ? null : round((float) $r->air_temp_c_avg, 4),
            'air_temp_c_min' => $r->air_temp_c_min === null ? null : (float) $r->air_temp_c_min,
            'air_temp_c_max' => $r->air_temp_c_max === null ? null : (float) $r->air_temp_c_max,
            'humidity_pct_avg' => $r->humidity_pct_avg === null ? null : round((float) $r->humidity_pct_avg, 4),
            'humidity_pct_min' => $r->humidity_pct_min === null ? null : (float) $r->humidity_pct_min,
            'humidity_pct_max' => $r->humidity_pct_max === null ? null : (float) $r->humidity_pct_max,
            'water_level_cm_avg' => $r->water_level_cm_avg === null ? null : round((float) $r->water_level_cm_avg, 4),
            'water_level_cm_min' => $r->water_level_cm_min === null ? null : (float) $r->water_level_cm_min,
            'water_level_cm_max' => $r->water_level_cm_max === null ? null : (float) $r->water_level_cm_max,
        ])->all();

        if ($rows !== []) {
            ReadingHourly::query()->upsert(
                $rows,
                ['pond_id', 'hour_at'],
                [
                    'sample_count',
                    'ph_avg', 'ph_min', 'ph_max',
                    'water_temp_c_avg', 'water_temp_c_min', 'water_temp_c_max',
                    'air_temp_c_avg', 'air_temp_c_min', 'air_temp_c_max',
                    'humidity_pct_avg', 'humidity_pct_min', 'humidity_pct_max',
                    'water_level_cm_avg', 'water_level_cm_min', 'water_level_cm_max',
                ],
            );
        }

        $this->info('Aggregated '.count($rows).' hourly bucket(s).');

        return self::SUCCESS;
    }
}
