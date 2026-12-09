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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SelfServicePondOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function createSpecies(string $slug = 'nila', string $name = 'Nila'): Species
    {
        $species = Species::factory()->create([
            'slug' => $slug,
            'name' => $name,
            'is_verified' => false,
        ]);

        SpeciesThreshold::query()->create([
            'species_id' => $species->id,
            'metric' => 'water_temp_c',
            'crit_min' => 20.0,
            'ideal_min' => 25.0,
            'ideal_max' => 30.0,
            'crit_max' => 34.0,
        ]);

        return $species;
    }

    public function test_public_registration_creates_operator_with_zero_ponds_and_ignores_spoofed_role(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Petambak Baru',
            'email' => '  Baru@Example.COM ',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'token',
                'user' => ['id', 'name', 'email', 'role'],
            ])
            ->assertJsonPath('user.name', 'Petambak Baru')
            ->assertJsonPath('user.email', 'baru@example.com')
            ->assertJsonPath('user.role', 'operator');

        $token = $response->json('token');
        $user = User::query()->where('email', 'baru@example.com')->firstOrFail();

        $this->assertSame('operator', $user->role);
        $this->assertSame(0, Pond::query()->count());
        $this->assertCount(0, $user->ponds);

        $this->withToken($token)
            ->getJson('/api/v1/ponds')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_new_user_can_create_own_pond_and_gets_automatic_ownership_and_access(): void
    {
        $nila = $this->createSpecies('nila', 'Nila');
        $gurami = $this->createSpecies('gurami', 'Gurami');
        $lele = $this->createSpecies('lele', 'Lele');

        $registerRes = $this->postJson('/api/v1/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated();

        $token = $registerRes->json('token');
        $userId = $registerRes->json('user.id');

        $createRes = $this->withToken($token)
            ->postJson('/api/v1/ponds', [
                'name' => 'Kolam Nila Budi',
                'species_id' => $nila->id,
            ]);

        $createRes->assertCreated()
            ->assertJsonPath('data.name', 'Kolam Nila Budi')
            ->assertJsonPath('data.owner_id', $userId)
            ->assertJsonPath('data.species_id', $nila->id);

        $pondId = $createRes->json('data.id');

        $this->assertDatabaseHas('user_pond', [
            'user_id' => $userId,
            'pond_id' => $pondId,
        ]);

        // Also supports slug for gurami/lele
        $this->withToken($token)
            ->postJson('/api/v1/ponds', [
                'name' => 'Kolam Gurami Budi',
                'species' => 'gurami',
            ])
            ->assertCreated()
            ->assertJsonPath('data.species_id', $gurami->id);

        $this->withToken($token)
            ->postJson('/api/v1/ponds', [
                'name' => 'Kolam Lele Budi',
                'species' => 'lele',
            ])
            ->assertCreated()
            ->assertJsonPath('data.species_id', $lele->id);

        $this->withToken($token)
            ->getJson('/api/v1/ponds')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->withToken($token)
            ->getJson("/api/v1/ponds/{$pondId}")
            ->assertOk()
            ->assertJsonPath('data.id', $pondId);

        $this->withToken($token)
            ->getJson("/api/v1/ponds/{$pondId}/latest")
            ->assertOk()
            ->assertJsonPath('pond.id', $pondId);

        $this->withToken($token)
            ->patchJson("/api/v1/ponds/{$pondId}", ['name' => 'Kolam Nila Utama'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Kolam Nila Utama');

        $this->withToken($token)
            ->deleteJson("/api/v1/ponds/{$pondId}")
            ->assertOk();

        $this->assertDatabaseMissing('ponds', ['id' => $pondId]);
    }

    public function test_user_a_cannot_access_user_b_ponds_alerts_or_commands(): void
    {
        $species = $this->createSpecies();
        $userA = User::factory()->operator()->create();
        $userB = User::factory()->operator()->create();

        $pondA = Pond::factory()->create([
            'owner_id' => $userA->id,
            'species_id' => $species->id,
            'device_id' => null,
        ]);
        $pondA->users()->attach($userA->id);

        $pondB = Pond::factory()->create([
            'owner_id' => $userB->id,
            'species_id' => $species->id,
            'device_id' => null,
        ]);
        $pondB->users()->attach($userB->id);

        $alertA = Alert::factory()->create(['pond_id' => $pondA->id, 'is_read' => false]);
        $alertB = Alert::factory()->create(['pond_id' => $pondB->id, 'is_read' => false]);
        $cmdB = Command::factory()->create(['pond_id' => $pondB->id, 'user_id' => $userB->id]);

        // List endpoints only return User A's pond
        $this->actingAs($userA, 'sanctum')
            ->getJson('/api/v1/ponds')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pondA->id);

        // User A accessing User B's pond by ID gets 403 across all pond-scoped routes
        $this->actingAs($userA, 'sanctum')->getJson("/api/v1/ponds/{$pondB->id}")->assertForbidden();
        $this->actingAs($userA, 'sanctum')->patchJson("/api/v1/ponds/{$pondB->id}", ['name' => 'Hijack'])->assertForbidden();
        $this->actingAs($userA, 'sanctum')->deleteJson("/api/v1/ponds/{$pondB->id}")->assertForbidden();
        $this->actingAs($userA, 'sanctum')->getJson("/api/v1/ponds/{$pondB->id}/latest")->assertForbidden();
        $this->actingAs($userA, 'sanctum')->getJson("/api/v1/ponds/{$pondB->id}/readings")->assertForbidden();
        $this->actingAs($userA, 'sanctum')->get("/api/v1/ponds/{$pondB->id}/readings/export")->assertForbidden();
        $this->actingAs($userA, 'sanctum')->getJson("/api/v1/ponds/{$pondB->id}/activity")->assertForbidden();
        $this->actingAs($userA, 'sanctum')->getJson("/api/v1/ponds/{$pondB->id}/feed-logs")->assertForbidden();
        $this->actingAs($userA, 'sanctum')->getJson("/api/v1/ponds/{$pondB->id}/actuators")->assertForbidden();
        $this->actingAs($userA, 'sanctum')->patchJson("/api/v1/ponds/{$pondB->id}/actuators/heater", ['mode' => 'manual'])->assertForbidden();
        $this->actingAs($userA, 'sanctum')->postJson("/api/v1/ponds/{$pondB->id}/actuators/heater/command", ['action' => 'on'])->assertForbidden();
        $this->actingAs($userA, 'sanctum')->postJson("/api/v1/ponds/{$pondB->id}/feed", ['duration_s' => 5])->assertForbidden();
        $this->actingAs($userA, 'sanctum')->postJson("/api/v1/ponds/{$pondB->id}/feeder/calibration", ['test_duration_s' => 5, 'weighed_grams' => 25])->assertForbidden();
        $this->actingAs($userA, 'sanctum')->getJson("/api/v1/ponds/{$pondB->id}/feed-schedules")->assertForbidden();
        $this->actingAs($userA, 'sanctum')->postJson("/api/v1/ponds/{$pondB->id}/feed-schedules", ['time' => '07:00', 'duration_s' => 5])->assertForbidden();
        $this->actingAs($userA, 'sanctum')->getJson("/api/v1/commands/{$cmdB->id}")->assertForbidden();
        $this->actingAs($userA, 'sanctum')->getJson("/api/v1/alerts?pond_id={$pondB->id}")->assertForbidden();
        $this->actingAs($userA, 'sanctum')->patchJson("/api/v1/alerts/{$alertB->id}/read")->assertForbidden();
        $this->actingAs($userA, 'sanctum')->postJson('/api/v1/alerts/read-all', ['pond_id' => $pondB->id])->assertForbidden();

        // Nonexistent pond ID returns 404
        $this->actingAs($userA, 'sanctum')->getJson('/api/v1/ponds/999999')->assertNotFound();

        // Unfiltered alerts & read-all strictly filter by User A's accessible pond IDs
        $this->actingAs($userA, 'sanctum')
            ->getJson('/api/v1/alerts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $alertA->id);

        $this->actingAs($userA, 'sanctum')
            ->postJson('/api/v1/alerts/read-all')
            ->assertOk()
            ->assertJsonPath('updated', 1);

        $this->assertTrue($alertA->fresh()->is_read);
        $this->assertFalse($alertB->fresh()->is_read);
    }

    public function test_admin_assigned_access_and_admin_full_access_remain_intact(): void
    {
        $species = $this->createSpecies();
        $admin = User::factory()->admin()->create();
        $assignedOperator = User::factory()->operator()->create();

        $pond = Pond::factory()->create([
            'owner_id' => null,
            'species_id' => $species->id,
            'device_id' => null,
        ]);
        $assignedOperator->ponds()->attach($pond->id);

        $this->actingAs($assignedOperator, 'sanctum')
            ->getJson('/api/v1/ponds')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pond->id);

        $this->actingAs($assignedOperator, 'sanctum')
            ->getJson("/api/v1/ponds/{$pond->id}/latest")
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/ponds')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/ponds/{$pond->id}")
            ->assertOk();
    }

    public function test_pond_creation_enforces_max_ponds_per_user_and_rate_limit(): void
    {
        $species = $this->createSpecies();
        Config::set('tirtamina.max_ponds_per_user', 2);
        Config::set('tirtamina.pond_create_rate_limit_per_minute', 3);

        $user = User::factory()->operator()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/ponds', ['name' => 'Kolam 1', 'species_id' => $species->id])
            ->assertCreated();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/ponds', ['name' => 'Kolam 2', 'species_id' => $species->id])
            ->assertCreated();

        // 3rd request hits max_ponds_per_user quota (422)
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/ponds', ['name' => 'Kolam 3', 'species_id' => $species->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pond']);

        // 4th request within a minute hits rate limiter (429)
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/ponds', ['name' => 'Kolam 4', 'species_id' => $species->id])
            ->assertTooManyRequests();
    }

    public function test_device_cannot_be_bound_to_multiple_ponds_and_respects_claim_code(): void
    {
        Http::fake();

        $species = $this->createSpecies();
        $userA = User::factory()->operator()->create();
        $userB = User::factory()->operator()->create();

        $device = Device::factory()->create([
            'uid' => 'tm-unique-01',
            'device_code' => 'tm-unique-01',
            'status' => 'unclaimed',
            'pond_id' => null,
            'claim_code_hash' => Hash::make('SECRET99'),
        ]);

        // Wrong claim code rejected
        $this->actingAs($userA, 'sanctum')
            ->postJson('/api/v1/ponds', [
                'name' => 'Kolam A',
                'species_id' => $species->id,
                'device_uid' => 'tm-unique-01',
                'claim_code' => 'WRONGCODE',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['claim_code']);

        // Valid claim code binds device to User A's pond
        $created = $this->actingAs($userA, 'sanctum')
            ->postJson('/api/v1/ponds', [
                'name' => 'Kolam A',
                'species_id' => $species->id,
                'device_uid' => 'tm-unique-01',
                'claim_code' => 'SECRET99',
            ])
            ->assertCreated()
            ->assertJsonPath('data.device_id', $device->id);

        $pondAId = $created->json('data.id');
        $device->refresh();
        $this->assertSame('claimed', $device->status);
        $this->assertSame($pondAId, $device->pond_id);

        // User B cannot bind the same device via device_id or device_uid
        $this->actingAs($userB, 'sanctum')
            ->postJson('/api/v1/ponds', [
                'name' => 'Kolam B',
                'species_id' => $species->id,
                'device_id' => $device->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['device_id']);

        $this->actingAs($userB, 'sanctum')
            ->postJson('/api/v1/ponds', [
                'name' => 'Kolam B2',
                'species_id' => $species->id,
                'device_uid' => 'tm-unique-01',
                'claim_code' => 'SECRET99',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['device_uid']);
    }
}
