<?php

namespace App\Console\Commands;

use App\Models\Reading;
use Illuminate\Console\Command;

class PruneReadingsCommand extends Command
{
    protected $signature = 'readings:prune {--days=30 : Delete raw readings older than N days}';

    protected $description = 'Prune raw readings older than retention period';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->utc()->subDays($days);

        $deleted = Reading::query()
            ->where('recorded_at', '<', $cutoff)
            ->delete();

        $this->info("Pruned {$deleted} raw reading(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
