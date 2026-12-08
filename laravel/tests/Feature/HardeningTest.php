<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Command;
use App\Models\Device;
use App\Models\Pond;
use App\Models\Species;
use App\Models\SpeciesThreshold;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_consistent_json_errors_without_internal_class_leaks(): void
    {
        $operator = User::factory()->operator()->create();

        $this->getJson('/api/v1/ponds/99999')
            ->assertUnauthorized()
            ->assertJsonStructure(['message'])
            ->assertJsonCount(1);

        $this->actingAs($operator, 'sanctum')
            ->getJson('/api/v1/ponds/99999')
            ->assertNotFound()
            ->assertJsonStructure(['message'])
            ->assertJsonCount(1);

        $this->actingAs($operator, 'sanctum')
            ->getJson('/api/v1/devices')
            ->assertForbidden()
            ->assertJsonStructure(['message'])
            ->assertJsonCount(1);

        $this->actingAs($operator, 'sanctum')
            ->getJson('/api/v1/commands/not-a-uuid')
            ->assertNotFound()
            ->assertJsonStructure(['message'])
            ->assertJsonCount(1);
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create(['email' => 'rate@tirtamina.local', 'password' => 'secret']);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'rate@tirtamina.local',
                'password' => 'wrong',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'rate@tirtamina.local',
            'password' => 'wrong',
        ])->assertStatus(429)
            ->assertJsonStructure(['message'])
            ->assertJsonCount(1);
    }

    public function test_validation_catches_partial_heater_range_inverted_thresholds_and_invalid_feed_event_source(): void
    {
        Config::set('services.ingest.bridge_token', 'bridge-secret');

        $admin = User::factory()->admin()->create();
        $species = Species::factory()->create();
        SpeciesThreshold::factory()->create(['species_id' => $species->id, 'metric' => 'ph']);
        $device = Device::factory()->create(['uid' => 'tm-val-01']);
        $pond = Pond::factory()->create([
            'species_id' => $species->id,
            'device_id' => $device->id,
            'heater_on_below_c' => 25.0,
            'heater_off_above_c' => 29.0,
        ]);

        // Partial update heater_on_below_c >= existing heater_off_above_c
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/ponds/{$pond->id}", ['heater_on_below_c' => 30.0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['heater_off_above_c']);

        // Inverted species thresholds
        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/species/{$species->id}/thresholds", [
                'thresholds' => [
                    ['metric' => 'ph', 'crit_min' => 8.0, 'ideal_min' => 6.5, 'ideal_max' => 8.5, 'crit_max' => 9.5],
                ],
            ])
            ->assertUnprocessable();

        // Out of physical range pH > 14
        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/species/{$species->id}/thresholds", [
                'thresholds' => [
                    ['metric' => 'ph', 'crit_min' => 5.5, 'ideal_min' => 6.5, 'ideal_max' => 8.5, 'crit_max' => 15.0],
                ],
            ])
            ->assertUnprocessable();

        // Readings to < from
        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/ponds/{$pond->id}/readings?from=2026-11-14T10:00:00Z&to=2026-11-14T08:00:00Z")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to']);

        // Feed event with source=auto rejected 422 instead of 500
        $this->withToken('bridge-secret')
            ->postJson('/api/v1/ingest/events', [
                'device_uid' => $device->uid,
                'type' => 'feed',
                'source' => 'auto',
                'duration_s' => 5,
                'result' => 'ok',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['source']);
    }

    public function test_unassigned_operator_cannot_access_another_ponds_routes(): void
    {
        $operator = User::factory()->operator()->create();
        $otherPond = Pond::factory()->create();
        $cmd = Command::factory()->create(['pond_id' => $otherPond->id]);
        $alert = Alert::factory()->create(['pond_id' => $otherPond->id]);

        $this->actingAs($operator, 'sanctum')->getJson("/api/v1/ponds/{$otherPond->id}/latest")->assertForbidden();
        $this->actingAs($operator, 'sanctum')->getJson("/api/v1/ponds/{$otherPond->id}/readings")->assertForbidden();
        $this->actingAs($operator, 'sanctum')->get("/api/v1/ponds/{$otherPond->id}/readings/export")->assertForbidden();
        $this->actingAs($operator, 'sanctum')->getJson("/api/v1/ponds/{$otherPond->id}/activity")->assertForbidden();
        $this->actingAs($operator, 'sanctum')->getJson("/api/v1/ponds/{$otherPond->id}/feed-logs")->assertForbidden();
        $this->actingAs($operator, 'sanctum')->getJson("/api/v1/ponds/{$otherPond->id}/actuators")->assertForbidden();
        $this->actingAs($operator, 'sanctum')->patchJson("/api/v1/ponds/{$otherPond->id}", ['name' => 'Hijack'])->assertForbidden();
        $this->actingAs($operator, 'sanctum')->postJson("/api/v1/ponds/{$otherPond->id}/feed", ['duration_s' => 5])->assertForbidden();
        $this->actingAs($operator, 'sanctum')->getJson("/api/v1/commands/{$cmd->id}")->assertForbidden();
        $this->actingAs($operator, 'sanctum')->patchJson("/api/v1/alerts/{$alert->id}/read")->assertForbidden();
        $this->actingAs($operator, 'sanctum')->getJson("/api/v1/alerts?pond_id={$otherPond->id}")->assertForbidden();
    }

    public function test_invalid_readings_metrics_returns_clean_validation_error_without_trace_or_reflection(): void
    {
        Config::set('app.debug', true);

        $operator = User::factory()->operator()->create();
        $pond = Pond::factory()->create();
        $operator->ponds()->attach($pond->id);

        foreach (['/readings?metrics=ph%27', '/readings/export?metrics=ph%3Cscript%3E'] as $suffix) {
            $response = $this->actingAs($operator, 'sanctum')
                ->getJson("/api/v1/ponds/{$pond->id}{$suffix}")
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['metrics'])
                ->assertJsonMissingPath('exception')
                ->assertJsonMissingPath('file')
                ->assertJsonMissingPath('trace');

            $this->assertStringNotContainsString("ph'", $response->getContent());
            $this->assertStringNotContainsString('<script>', $response->getContent());
        }
    }

    public function test_cors_restricts_origins_and_responses_include_security_headers(): void
    {
        $untrustedPreflight = $this->withHeaders([
            'Origin' => 'http://untrusted.example.test',
            'Access-Control-Request-Method' => 'POST',
        ])->options('/api/v1/auth/login');

        $this->assertNotSame('*', $untrustedPreflight->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('http://untrusted.example.test', $untrustedPreflight->headers->get('Access-Control-Allow-Origin'));
        $untrustedPreflight->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'POST',
        ])->options('/api/v1/auth/login')
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');

        $unauthorized = $this->withHeaders([
            'Origin' => 'http://untrusted.example.test',
        ])->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertHeaderMissing('X-Powered-By')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy', "default-src 'self'; frame-ancestors 'none'");

        $this->assertSame('http://localhost:5173', $unauthorized->headers->get('Access-Control-Allow-Origin'));
    }
}
