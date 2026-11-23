<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Pond;
use App\Models\Species;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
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
}
