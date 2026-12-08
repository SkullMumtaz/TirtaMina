<?php

namespace App\Console\Commands;

use App\Models\Command as CommandModel;
use App\Services\AlertService;
use Illuminate\Console\Command;

class TimeoutCommandsCommand extends Command
{
    protected $signature = 'commands:timeout {--seconds=30 : Timeout threshold in seconds}';

    protected $description = 'Mark pending or sent commands older than N seconds as timeout';

    public function handle(AlertService $alerts): int
    {
        $seconds = max(1, (int) $this->option('seconds'));
        $now = now();
        $cutoff = $now->copy()->subSeconds($seconds);

        $stale = CommandModel::query()
            ->whereIn('status', ['pending', 'sent'])
            ->where('created_at', '<', $cutoff)
            ->get();

        foreach ($stale as $cmd) {
            $cmd->forceFill([
                'status' => 'timeout',
                'reason' => "Timeout menunggu konfirmasi perangkat (> {$seconds} dtk).",
            ])->save();

            $alerts->open(
                $cmd->pond_id,
                'command_failed',
                $cmd->type,
                'warning',
                null,
                "Perintah {$cmd->type} timeout (> {$seconds} dtk).",
                $now,
            );
        }

        $this->info('Timed out '.$stale->count().' command(s).');

        return self::SUCCESS;
    }
}
