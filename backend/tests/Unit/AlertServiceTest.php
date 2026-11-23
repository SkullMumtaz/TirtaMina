<?php

namespace Tests\Unit;

use App\Models\Alert;
use App\Models\Pond;
use App\Services\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlertServiceTest extends TestCase
{
    use RefreshDatabase;

    private AlertService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AlertService;
    }

    public function test_dedupes_open_alert_for_same_pond_type_metric_severity(): void
    {
        $pond = Pond::factory()->create();

        $first = $this->service->open($pond->id, 'threshold', 'ph', 'warning', 6.1, 'pH warning');
        $second = $this->service->open($pond->id, 'threshold', 'ph', 'warning', 6.0, 'pH warning again');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Alert::query()->count());

        // Still deduped after 15 minutes while unresolved
        $this->travel(15)->minutes();
        $third = $this->service->open($pond->id, 'threshold', 'ph', 'warning', 5.9, 'pH still warning');

        $this->assertSame($first->id, $third->id);
        $this->assertSame(1, Alert::query()->count());
    }

    public function test_cooldown_prevents_reopen_within_ten_minutes_after_resolve_and_allows_after(): void
    {
        $pond = Pond::factory()->create();

        $first = $this->service->open($pond->id, 'threshold', 'ph', 'warning', 6.1, 'pH warning');
        $this->service->resolve($pond->id, 'threshold', 'ph');

        $this->assertNotNull($first->fresh()->resolved_at);

        // Within 10-min cooldown -> suppressed
        $this->travel(5)->minutes();
        $suppressed = $this->service->open($pond->id, 'threshold', 'ph', 'warning', 6.2, 'pH flap');
        $this->assertSame($first->id, $suppressed->id);
        $this->assertSame(1, Alert::query()->count());

        // Past 10-min cooldown -> new row
        $this->travel(6)->minutes();
        $reopened = $this->service->open($pond->id, 'threshold', 'ph', 'warning', 6.0, 'pH warning new');
        $this->assertNotSame($first->id, $reopened->id);
        $this->assertNull($reopened->resolved_at);
        $this->assertSame(2, Alert::query()->count());
    }

    public function test_escalation_from_warning_to_danger_opens_new_alert_and_resolves_warning(): void
    {
        $pond = Pond::factory()->create();

        $warning = $this->service->open($pond->id, 'threshold', 'water_temp_c', 'warning', 31.0, 'Temp warning');
        $danger = $this->service->open($pond->id, 'threshold', 'water_temp_c', 'danger', 35.0, 'Temp danger');

        $this->assertNotSame($warning->id, $danger->id);
        $this->assertNotNull($warning->fresh()->resolved_at);
        $this->assertNull($danger->resolved_at);
        $this->assertSame('danger', $danger->severity);
    }
}
