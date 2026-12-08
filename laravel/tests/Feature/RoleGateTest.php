<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Pond;
use App\Models\Species;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RoleGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_route_allows_admin_and_blocks_operator(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create();

        $this->getJson('/api/v1/devices')->assertUnauthorized();

        $this->actingAs($operator, 'sanctum')
            ->getJson('/api/v1/devices')
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/devices')
            ->assertOk();
    }

    public function test_policies_enforce_admin_and_operator_permissions(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create();
        $species = Species::factory()->create();
        $device = Device::factory()->create();
        $pond = Pond::factory()->create([
            'species_id' => $species->id,
            'device_id' => $device->id,
        ]);

        $otherPond = Pond::factory()->create([
            'species_id' => $species->id,
        ]);
        $operator->ponds()->attach($pond->id);

        $this->assertTrue(Gate::forUser($admin)->allows('updateThresholds', $species));
        $this->assertFalse(Gate::forUser($operator)->allows('updateThresholds', $species));

        $this->assertTrue(Gate::forUser($admin)->allows('create', Device::class));
        $this->assertFalse(Gate::forUser($operator)->allows('create', Device::class));
        $this->assertTrue(Gate::forUser($admin)->allows('rotateToken', $device));
        $this->assertFalse(Gate::forUser($operator)->allows('rotateToken', $device));

        $this->assertTrue(Gate::forUser($operator)->allows('view', $pond));
        $this->assertTrue(Gate::forUser($operator)->allows('control', $pond));
        $this->assertFalse(Gate::forUser($operator)->allows('view', $otherPond));
        $this->assertTrue(Gate::forUser($admin)->allows('view', $otherPond));
    }

    public function test_database_seeder_populates_initial_domain_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, User::query()->count());
        $this->assertDatabaseHas('species', ['slug' => 'nila', 'is_verified' => false]);
        $this->assertDatabaseHas('species', ['slug' => 'gurami', 'is_verified' => false]);
        $this->assertSame(2, Device::query()->count());
        $this->assertSame(2, Pond::query()->count());

        $this->app->detectEnvironment(fn () => 'local');
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'admin@tirtamina.local', 'role' => 'admin']);
        $this->assertDatabaseHas('users', ['email' => 'operator@tirtamina.local', 'role' => 'operator']);
    }

    public function test_operator_can_update_non_safety_pond_fields_but_cannot_update_safety_limits(): void
    {
        Http::fake();

        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create();
        $speciesA = Species::factory()->create();
        $speciesB = Species::factory()->create();
        $pond = Pond::factory()->create([
            'name' => 'Kolam Awal',
            'species_id' => $speciesA->id,
            'heater_on_below_c' => 25.0,
            'heater_off_above_c' => 29.0,
            'filter_mode' => 'cycle',
            'filter_on_min' => 15,
            'filter_every_h' => 2,
            'feed_max_per_day' => 2,
            'feed_min_gap_min' => 120,
            'feed_max_duration_s' => 15,
        ]);
        $operator->ponds()->attach($pond->id);

        $this->actingAs($operator, 'sanctum')
            ->patchJson("/api/v1/ponds/{$pond->id}", [
                'name' => 'Kolam Operator',
                'filter_mode' => 'manual',
                'filter_on_min' => 20,
                'filter_every_h' => 3,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Kolam Operator')
            ->assertJsonPath('data.filter_mode', 'manual');

        $safetyPayloads = [
            ['feed_max_per_day' => 20],
            ['feed_min_gap_min' => 1],
            ['feed_max_duration_s' => 120],
            ['species_id' => $speciesB->id],
            ['heater_on_below_c' => 24.0],
            ['heater_off_above_c' => 31.0],
        ];

        foreach ($safetyPayloads as $payload) {
            $this->actingAs($operator, 'sanctum')
                ->patchJson("/api/v1/ponds/{$pond->id}", $payload)
                ->assertForbidden();
        }

        $this->actingAs($operator, 'sanctum')
            ->patchJson("/api/v1/ponds/{$pond->id}/actuators/heater", ['mode' => 'manual'])
            ->assertSuccessful()
            ->assertJsonPath('data.mode', 'manual');

        $this->actingAs($operator, 'sanctum')
            ->patchJson("/api/v1/ponds/{$pond->id}/actuators/heater", [
                'mode' => 'auto',
                'heater_on_below_c' => 24.0,
            ])
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/ponds/{$pond->id}", [
                'species_id' => $speciesB->id,
                'feed_max_per_day' => 4,
                'feed_min_gap_min' => 90,
                'feed_max_duration_s' => 20,
                'heater_on_below_c' => 24.5,
                'heater_off_above_c' => 29.5,
            ])
            ->assertOk()
            ->assertJsonPath('data.feed_max_per_day', 4)
            ->assertJsonPath('data.species_id', $speciesB->id);
    }
}
