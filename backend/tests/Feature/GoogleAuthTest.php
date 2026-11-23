<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.frontend_url', 'http://localhost:5173');
    }

    private function mockSocialiteUser(
        string $id = 'google-uid-123',
        string $email = 'petambak@gmail.com',
        string $name = 'Petambak Google',
        ?string $avatar = 'https://example.com/avatar.png',
        bool $emailVerified = true,
    ): void {
        $socialiteUser = (new SocialiteUser)->map([
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'avatar' => $avatar,
        ])->setRaw([
            'sub' => $id,
            'email' => $email,
            'email_verified' => $emailVerified,
            'name' => $name,
            'picture' => $avatar,
        ]);

        Socialite::shouldReceive('driver')
            ->with('google')
            ->andReturn(Mockery::mock([
                'user' => $socialiteUser,
                'redirect' => new RedirectResponse('https://accounts.google.com/o/oauth2/auth?state=test-state'),
            ]));
    }

    public function test_redirect_endpoint_redirects_to_google(): void
    {
        $this->mockSocialiteUser();

        $this->get('/api/v1/auth/google/redirect')
            ->assertRedirectContains('accounts.google.com/o/oauth2/auth');
    }

    public function test_signup_disabled_rejects_uninvited_google_email(): void
    {
        Config::set('services.google.allow_signup', false);
        $this->mockSocialiteUser(id: 'g-uninvited', email: 'asing@gmail.com');

        $this->get('/api/v1/auth/google/callback')
            ->assertRedirect('http://localhost:5173/login?error=not_invited');

        $this->assertSame(0, User::query()->count());
    }

    public function test_signup_enabled_creates_operator_with_no_ponds_and_never_creates_admin(): void
    {
        Config::set('services.google.allow_signup', true);
        $this->mockSocialiteUser(
            id: 'g-new-user-1',
            email: 'Operator.Baru@gmail.com',
            name: 'Operator Baru',
            avatar: 'https://example.com/op.png',
        );

        $response = $this->get('/api/v1/auth/google/callback');
        $location = (string) $response->headers->get('Location');

        $this->assertStringStartsWith('http://localhost:5173/auth/callback?code=', $location);
        $this->assertStringNotContainsString('token', $location);

        $user = User::query()->where('email', 'operator.baru@gmail.com')->firstOrFail();

        $this->assertSame('operator', $user->role);
        $this->assertNull($user->password);
        $this->assertSame('g-new-user-1', $user->google_id);
        $this->assertSame('https://example.com/op.png', $user->avatar_url);
        $this->assertCount(0, $user->ponds);
    }

    public function test_existing_user_by_email_is_linked_to_google_id_without_role_promotion(): void
    {
        Config::set('services.google.allow_signup', false);

        $existing = User::factory()->operator()->create([
            'email' => 'invited@gmail.com',
            'google_id' => null,
            'avatar_url' => null,
        ]);

        $this->mockSocialiteUser(
            id: 'g-linked-99',
            email: 'invited@gmail.com',
            name: 'Invited User',
            avatar: 'https://example.com/linked.png',
        );

        $response = $this->get('/api/v1/auth/google/callback');
        $location = (string) $response->headers->get('Location');

        $this->assertStringStartsWith('http://localhost:5173/auth/callback?code=', $location);

        $existing->refresh();
        $this->assertSame('g-linked-99', $existing->google_id);
        $this->assertSame('https://example.com/linked.png', $existing->avatar_url);
        $this->assertSame('operator', $existing->role);
    }

    public function test_unverified_google_email_is_rejected(): void
    {
        Config::set('services.google.allow_signup', true);
        $this->mockSocialiteUser(
            id: 'g-unverified',
            email: 'unverified@gmail.com',
            emailVerified: false,
        );

        $this->get('/api/v1/auth/google/callback')
            ->assertRedirect('http://localhost:5173/login?error=google_failed');

        $this->assertSame(0, User::query()->count());
    }

    public function test_code_exchange_is_single_use_and_expires_after_60_seconds(): void
    {
        Config::set('services.google.allow_signup', true);
        $this->mockSocialiteUser(id: 'g-exchange-1', email: 'exchange@gmail.com');

        $callbackResponse = $this->get('/api/v1/auth/google/callback');
        $location = (string) $callbackResponse->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $code = $query['code'] ?? '';

        $this->assertNotEmpty($code);

        // First exchange succeeds and returns standard login payload
        $exchangeResponse = $this->postJson('/api/v1/auth/google/exchange', [
            'code' => $code,
        ]);

        $exchangeResponse->assertOk()
            ->assertJsonStructure([
                'token',
                'user' => ['id', 'name', 'email', 'role', 'avatar_url'],
            ])
            ->assertJsonPath('user.email', 'exchange@gmail.com')
            ->assertJsonPath('user.role', 'operator');

        // Reusing the same single-use code fails
        $this->postJson('/api/v1/auth/google/exchange', [
            'code' => $code,
        ])->assertUnauthorized();

        // Issue a second code and let it expire past 60 seconds
        $secondCallback = $this->get('/api/v1/auth/google/callback');
        parse_str((string) parse_url((string) $secondCallback->headers->get('Location'), PHP_URL_QUERY), $query2);
        $expiredCode = $query2['code'] ?? '';

        $this->travel(61)->seconds();

        $this->postJson('/api/v1/auth/google/exchange', [
            'code' => $expiredCode,
        ])->assertUnauthorized();
    }

    public function test_user_with_null_password_cannot_use_password_login(): void
    {
        User::factory()->operator()->create([
            'email' => 'oauth-only@gmail.com',
            'password' => null,
            'google_id' => 'g-only-1',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'oauth-only@gmail.com',
            'password' => 'anything-at-all',
        ])
            ->assertUnauthorized()
            ->assertExactJson([
                'message' => 'Email atau kata sandi salah.',
            ]);
    }
}
