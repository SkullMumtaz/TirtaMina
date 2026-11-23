<?php

namespace Tests\Feature;

use App\Models\Pond;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_create_command_provisions_operator_and_attaches_ponds(): void
    {
        $pondA = Pond::factory()->create(['name' => 'Kolam A']);
        $pondB = Pond::factory()->create(['name' => 'Kolam B']);

        $this->artisan('user:create', [
            'email' => 'petambak@tirtamina.local',
            '--name' => 'Budi Petambak',
            '--role' => 'operator',
            '--pond' => [$pondA->id, $pondB->id],
        ])
            ->expectsQuestion('Masukkan kata sandi (minimal 12 karakter)', 'rahasia-kuat-123')
            ->expectsOutputToContain('User created successfully.')
            ->expectsOutputToContain('Email: petambak@tirtamina.local')
            ->expectsOutputToContain('Role: operator')
            ->expectsOutputToContain("Ponds: {$pondA->id}, {$pondB->id}")
            ->assertExitCode(0);

        $user = User::query()->where('email', 'petambak@tirtamina.local')->firstOrFail();

        $this->assertSame('Budi Petambak', $user->name);
        $this->assertSame('operator', $user->role);
        $this->assertTrue(Hash::check('rahasia-kuat-123', $user->password));
        $this->assertEqualsCanonicalizing(
            [$pondA->id, $pondB->id],
            $user->ponds()->pluck('ponds.id')->all(),
        );
    }

    public function test_user_create_command_supports_admin_with_default_name(): void
    {
        $this->artisan('user:create', [
            'email' => 'kepala.tambak@tirtamina.local',
            '--role' => 'admin',
        ])
            ->expectsQuestion('Masukkan kata sandi (minimal 12 karakter)', 'admin-super-aman-123')
            ->expectsOutputToContain('Name: Kepala Tambak')
            ->expectsOutputToContain('Role: admin')
            ->expectsOutputToContain('Ponds: all (admin)')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', [
            'email' => 'kepala.tambak@tirtamina.local',
            'name' => 'Kepala Tambak',
            'role' => 'admin',
        ]);
    }

    public function test_user_create_command_rejects_short_password_and_duplicate_email(): void
    {
        User::factory()->create(['email' => 'existing@tirtamina.local']);

        $this->artisan('user:create', [
            'email' => 'pendek@tirtamina.local',
        ])
            ->expectsQuestion('Masukkan kata sandi (minimal 12 karakter)', 'pendek123')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'pendek@tirtamina.local']);

        $this->artisan('user:create', [
            'email' => 'existing@tirtamina.local',
        ])
            ->expectsQuestion('Masukkan kata sandi (minimal 12 karakter)', 'kata-sandi-panjang-123')
            ->assertExitCode(1);
    }

    public function test_users_endpoints_require_admin_role(): void
    {
        $operator = User::factory()->operator()->create();
        $target = User::factory()->operator()->create();

        $this->getJson('/api/v1/users')->assertUnauthorized();
        $this->postJson('/api/v1/users', [])->assertUnauthorized();
        $this->patchJson("/api/v1/users/{$target->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/v1/users/{$target->id}")->assertUnauthorized();

        $this->actingAs($operator, 'sanctum')->getJson('/api/v1/users')->assertForbidden();
        $this->actingAs($operator, 'sanctum')->postJson('/api/v1/users', [
            'name' => 'Coba',
            'email' => 'coba@tirtamina.local',
            'password' => 'kata-sandi-panjang-123',
            'role' => 'operator',
        ])->assertForbidden();
        $this->actingAs($operator, 'sanctum')->patchJson("/api/v1/users/{$target->id}", [
            'name' => 'Ubah',
        ])->assertForbidden();
        $this->actingAs($operator, 'sanctum')->deleteJson("/api/v1/users/{$target->id}")->assertForbidden();
    }

    public function test_admin_can_list_create_update_assign_ponds_reset_password_and_delete_users(): void
    {
        $admin = User::factory()->admin()->create();
        $pondA = Pond::factory()->create(['name' => 'Kolam Nila']);
        $pondB = Pond::factory()->create(['name' => 'Kolam Gurami']);

        $createResponse = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/users', [
                'name' => 'Operator Satu',
                'email' => 'op1@tirtamina.local',
                'password' => 'sandi-awal-1234',
                'role' => 'operator',
                'pond_ids' => [$pondA->id],
            ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.email', 'op1@tirtamina.local')
            ->assertJsonPath('data.role', 'operator')
            ->assertJsonPath('data.pond_ids', [$pondA->id]);

        $userId = $createResponse->json('data.id');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/users/{$userId}", [
                'name' => 'Operator Diperbarui',
                'password' => 'sandi-baru-5678',
                'pond_ids' => [$pondB->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Operator Diperbarui')
            ->assertJsonPath('data.pond_ids', [$pondB->id]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'op1@tirtamina.local',
            'password' => 'sandi-baru-5678',
        ])->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/users/{$userId}")
            ->assertOk()
            ->assertJsonStructure(['message']);

        $this->assertDatabaseMissing('users', ['id' => $userId]);
    }

    public function test_admin_cannot_demote_or_delete_self(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/users/{$admin->id}", [
                'role' => 'operator',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);

        $this->assertSame('admin', $admin->fresh()->role);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/users/{$admin->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user']);

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_updating_user_password_or_role_revokes_existing_sanctum_tokens(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->operator()->create([
            'password' => Hash::make('sandi-awal-1234'),
        ]);

        $token1 = $target->createToken('t1')->plainTextToken;

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/users/{$target->id}", [
                'password' => 'sandi-baru-9999',
            ])
            ->assertOk();

        $this->assertSame(0, $target->tokens()->count());
        app('auth')->forgetGuards();
        $this->withToken($token1)->getJson('/api/v1/auth/me')->assertUnauthorized();

        $token2 = $target->createToken('t2')->plainTextToken;

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/users/{$target->id}", [
                'role' => 'admin',
            ])
            ->assertOk();

        $this->assertSame(0, $target->tokens()->count());
        app('auth')->forgetGuards();
        $this->withToken($token2)->getJson('/api/v1/auth/me')->assertUnauthorized();

        $token3 = $target->createToken('t3')->plainTextToken;

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/users/{$target->id}", [
                'name' => 'Nama Saja',
            ])
            ->assertOk();

        $this->assertSame(1, $target->tokens()->count());
        app('auth')->forgetGuards();
        $this->withToken($token3)->getJson('/api/v1/auth/me')->assertOk();
    }
}
