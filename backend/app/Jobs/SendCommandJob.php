<?php

namespace App\Jobs;

use App\Models\Command;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Throwable;

class SendCommandJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [2, 5, 10];

    public function __construct(
        public readonly string $commandId,
    ) {}

    public function handle(): void
    {
        $command = Command::query()->with('pond.device')->find($this->commandId);

        if (! $command || ! in_array($command->status, ['pending', 'sent'], true)) {
            return;
        }

        $device = $command->pond?->device;
        if (! $device) {
            $command->forceFill([
                'status' => 'failed',
                'reason' => 'Device not linked to pond.',
            ])->save();

            return;
        }

        $payload = array_merge([
            'id' => $command->id,
            'type' => $command->type,
        ], $command->payload ?? []);

        Http::baseUrl((string) config('services.node_red.url'))
            ->withHeaders([
                'X-NR-Secret' => (string) config('services.node_red.secret'),
            ])
            ->timeout(10)
            ->post('/nr/cmd', [
                'device_uid' => $device->uid,
                'command' => $payload,
            ])
            ->throw();

        $command->forceFill([
            'status' => 'sent',
            'sent_at' => now(),
        ])->save();
    }

    public function failed(Throwable $exception): void
    {
        $command = Command::query()->find($this->commandId);

        if ($command && $command->status === 'pending') {
            $command->forceFill([
                'status' => 'failed',
                'reason' => $exception->getMessage(),
            ])->save();
        }
    }
}
