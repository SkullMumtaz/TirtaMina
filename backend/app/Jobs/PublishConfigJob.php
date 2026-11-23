<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

class PublishConfigJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 15, 30];

    public function __construct(
        public readonly string $deviceUid,
        public readonly array $config,
    ) {}

    public function handle(): void
    {
        Http::baseUrl((string) config('services.node_red.url'))
            ->withHeaders([
                'X-NR-Secret' => (string) config('services.node_red.secret'),
            ])
            ->timeout(10)
            ->post('/nr/config', [
                'device_uid' => $this->deviceUid,
                'config' => $this->config,
            ])
            ->throw();
    }
}
