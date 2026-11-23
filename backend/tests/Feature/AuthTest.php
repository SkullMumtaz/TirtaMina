<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_and_fetch_me_and_logout(): void
    {
        $user = User::factory()->operator()->create([
            'email' => 'operator@tirtamina.local',
            'password' => 'secret-pass',
        ]);

        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'operator@tirtamina.local',
            'password' => 'secret-pass',
        ]);

        $loginResponse->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role']])
            ->assertJsonPath('user.email', 'operator@tirtamina.local')
            ->assertJsonPath('user.role', 'operator');

        $token = $loginResponse->json('token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.role', 'operator');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'operator@tirtamina.local',
            'password' => 'secret-pass',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'operator@tirtamina.local',
            'password' => 'wrong-pass',
        ])->assertUnauthorized();
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_sanctum_token_expires_after_24_hours(): void
    {
        $this->assertSame(1440, config('sanctum.expiration'));

        $user = User::factory()->create([
            'email' => 'expiring@tirtamina.local',
            'password' => 'secret-pass',
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'expiring@tirtamina.local',
            'password' => 'secret-pass',
        ])->assertOk();

        $token = $login->json('token');

        $this->travel(23)->hours();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk();

        $this->travel(61)->minutes();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }
}
