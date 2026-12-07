<?php

namespace Tests\Feature;

use App\Jobs\PublishConfigJob;
use App\Models\ActuatorState;
use App\Models\Alert;
use App\Models\Command;
use App\Models\Device;
use App\Models\FeedSchedule;
use App\Models\Pond;
use App\Models\Reading;
use App\Models\Species;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DeletePondTest extends TestCase
{
    use RefreshDatabase;

    private function seedPondWithRelations(User $owner, bool $deviceOnline = true): Pond
    {
        $species = Species::factory()->create([
            'slug' => 'nila-' . uniqid(),
            'name' => 'Nila',
        ]);

        $device = Device::factory()->create([
            'status' => 'claimed',
            'is_online' => $deviceOnline,
        ]);

        $pond = Pond::factory()->create([
            'owner_id' => $owner->id,
            'name' => 'Nila 1',
            'species_id' => $species->id,
            'device_id' => $device->id,
        ]);

        $device->forceFill(['pond_id' => $pond->id])->save();
        $pond->users()->attach($owner->id);

        Reading::query()->create([
            'pond_id' => $pond->id,
            'ph' => 7.2,
            'water_temp_c' => 28.0,
            'recorded_at' => now(),
        ]);

        ActuatorState::query()->create([
            'pond_id' => $pond->id,
            'actuator' => 'heater',
            'mode' => 'auto',
            'is_on' => true,
            'updated_at' => now(),
        ]);

        FeedSchedule::query()->create([
            'pond_id' => $pond->id,
            'time' => '07:30',
            'duration_s' => 6,
            'days_mask' => 127,
            'is_active' => true,
        ]);

        Command::query()->create([
            'pond_id' => $pond->id,
            'user_id' => $owner->id,
            'type' => 'heater',
            'payload' => ['action' => 'on'],
            'status' => 'pending',
            'created_at' => now(),
        ]);

        Alert::query()->create([
            'pond_id' => $pond->id,
            'type' => 'threshold',
            'metric' => 'ph',
            'severity' => 'warning',
            'message' => 'pH warning',
            'opened_at' => now(),
        ]);

        return $pond;
    }

    public function test_owner_operator_can_delete_pond_and_cascade_relations(): void
    {
        Queue::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $pond = $this->seedPondWithRelations($operator, deviceOnline: false);
        $deviceId = $pond->device_id;
        $deviceUid = $pond->device->uid;

        $response = $this->actingAs($operator, 'sanctum')
            ->deleteJson("/api/v1/ponds/{$pond->id}");

        $response->assertOk()
            ->assertJson(['message' => 'Kolam berhasil dihapus.']);

        $this->assertDatabaseMissing('ponds', ['id' => $pond->id]);
        $this->assertDatabaseMissing('devices', ['id' => $deviceId]);
        $this->assertDatabaseMissing('readings', ['pond_id' => $pond->id]);
        $this->assertDatabaseMissing('actuator_states', ['pond_id' => $pond->id]);
        $this->assertDatabaseMissing('feed_schedules', ['pond_id' => $pond->id]);
        $this->assertDatabaseMissing('commands', ['pond_id' => $pond->id]);
        $this->assertDatabaseMissing('alerts', ['pond_id' => $pond->id]);
        $this->assertDatabaseMissing('user_pond', ['pond_id' => $pond->id]);

        Queue::assertPushed(PublishConfigJob::class, function (PublishConfigJob $job) use ($deviceUid): bool {
            return $job->deviceUid === $deviceUid
                && $job->config['heater']['mode'] === 'manual'
                && $job->config['filter']['mode'] === 'manual'
                && $job->config['feeder']['schedules'] === [];
        });
    }

    public function test_admin_can_delete_any_pond(): void
    {
        Queue::fake();

        $operator = User::factory()->create(['role' => 'operator']);
        $admin = User::factory()->create(['role' => 'admin']);
        $pond = $this->seedPondWithRelations($operator, deviceOnline: true);

        $response = $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/ponds/{$pond->id}");

        $response->assertOk();
        $this->assertDatabaseMissing('ponds', ['id' => $pond->id]);
    }

    public function test_unassigned_operator_gets_403_when_deleting_pond(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $otherOperator = User::factory()->create(['role' => 'operator']);
        $pond = $this->seedPondWithRelations($owner);

        $response = $this->actingAs($otherOperator, 'sanctum')
            ->deleteJson("/api/v1/ponds/{$pond->id}");

        $response->assertForbidden();
        $this->assertDatabaseHas('ponds', ['id' => $pond->id]);
    }

    public function test_deleting_nonexistent_pond_returns_404(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/v1/ponds/999999');

        $response->assertNotFound();
    }
}
