<?php

namespace App\Services;

use App\Models\Alert;
use Carbon\CarbonInterface;

class AlertService
{
    public const COOLDOWN_MINUTES = 10;

    /**
     * Open an alert with dedupe + 10-min cooldown + escalation support.
     */
    public function open(
        int $pondId,
        string $type,
        ?string $metric,
        string $severity,
        ?float $value,
        string $message,
        ?CarbonInterface $at = null,
    ): Alert {
        $now = $at ?? now();

        $existingOpen = Alert::query()
            ->where('pond_id', $pondId)
            ->where('type', $type)
            ->where('metric', $metric)
            ->where('severity', $severity)
            ->whereNull('resolved_at')
            ->latest('opened_at')
            ->first();

        if ($existingOpen) {
            return $existingOpen;
        }

        $recentSame = Alert::query()
            ->where('pond_id', $pondId)
            ->where('type', $type)
            ->where('metric', $metric)
            ->where('severity', $severity)
            ->where('opened_at', '>', $now->copy()->subMinutes(self::COOLDOWN_MINUTES))
            ->latest('opened_at')
            ->first();

        if ($recentSame) {
            return $recentSame;
        }

        if ($severity === 'danger') {
            Alert::query()
                ->where('pond_id', $pondId)
                ->where('type', $type)
                ->where('metric', $metric)
                ->where('severity', 'warning')
                ->whereNull('resolved_at')
                ->update(['resolved_at' => $now]);
        }

        return Alert::query()->create([
            'pond_id' => $pondId,
            'type' => $type,
            'metric' => $metric,
            'severity' => $severity,
            'value' => $value,
            'message' => $message,
            'is_read' => false,
            'opened_at' => $now,
        ]);
    }

    public function resolve(int $pondId, string $type, ?string $metric = null, ?CarbonInterface $at = null): int
    {
        $query = Alert::query()
            ->where('pond_id', $pondId)
            ->where('type', $type)
            ->whereNull('resolved_at');

        if ($metric !== null) {
            $query->where('metric', $metric);
        }

        return $query->update(['resolved_at' => $at ?? now()]);
    }
}
