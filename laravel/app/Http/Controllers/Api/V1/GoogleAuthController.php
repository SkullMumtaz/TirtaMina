<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class GoogleAuthController extends Controller
{
    public const CODE_TTL_SECONDS = 60;

    public function redirect(): SymfonyRedirectResponse
    {
        return Socialite::driver('google')->stateless()->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        $frontendUrl = rtrim((string) config('services.frontend_url', 'http://localhost:5173'), '/');

        if ($request->filled('error')) {
            return redirect()->away("{$frontendUrl}/login?error=google_failed");
        }

        try {
            $googleUser = Socialite::driver('google')->stateless()->user();
        } catch (Throwable) {
            return redirect()->away("{$frontendUrl}/login?error=google_failed");
        }

        $raw = is_array($googleUser->user ?? null)
            ? $googleUser->user
            : (method_exists($googleUser, 'getRaw') && is_array($googleUser->getRaw()) ? $googleUser->getRaw() : []);

        $emailVerified = filter_var(
            $raw['email_verified'] ?? $raw['verified_email'] ?? false,
            FILTER_VALIDATE_BOOL,
        );
        $googleId = trim((string) $googleUser->getId());
        $email = strtolower(trim((string) $googleUser->getEmail()));

        if (! $emailVerified || $googleId === '' || $email === '') {
            return redirect()->away("{$frontendUrl}/login?error=google_failed");
        }

        $avatarUrl = $googleUser->getAvatar() ?: null;

        $user = User::query()->where('google_id', $googleId)->first();

        if ($user) {
            if ($avatarUrl && $avatarUrl !== $user->avatar_url) {
                $user->forceFill(['avatar_url' => $avatarUrl])->save();
            }
        } else {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

            if ($user) {
                $user->forceFill([
                    'google_id' => $googleId,
                    'avatar_url' => $avatarUrl ?: $user->avatar_url,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();
            } elseif ((bool) config('services.google.allow_signup', true)) {
                $rawName = trim((string) $googleUser->getName());
                $localPart = str_replace('.', ' ', Str::before($email, '@'));
                $name = $rawName !== '' ? $rawName : (Str::headline($localPart) ?: $email);

                $user = User::query()->create([
                    'name' => $name,
                    'email' => $email,
                    'password' => null,
                    'role' => 'operator',
                    'google_id' => $googleId,
                    'avatar_url' => $avatarUrl,
                    'email_verified_at' => now(),
                ]);
            } else {
                return redirect()->away("{$frontendUrl}/login?error=google_not_registered");
            }
        }

        $code = Str::random(64);
        Cache::put(
            self::cacheKey($code),
            ['user_id' => $user->id],
            now()->addSeconds(self::CODE_TTL_SECONDS),
        );

        return redirect()->away("{$frontendUrl}/auth/callback?code=".urlencode($code));
    }

    public function exchange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'min:16', 'max:128'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $payload = Cache::pull(self::cacheKey($validated['code']));

        if (! is_array($payload) || empty($payload['user_id'])) {
            return response()->json([
                'message' => 'Kode masuk Google tidak valid atau telah kedaluwarsa.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = User::query()->find($payload['user_id']);

        if (! $user) {
            return response()->json([
                'message' => 'Kode masuk Google tidak valid atau telah kedaluwarsa.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $tokenName = $validated['device_name'] ?? 'spa-token';
        $token = $user->createToken($tokenName)->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => UserResource::make($user),
        ]);
    }

    public static function cacheKey(string $code): string
    {
        return 'google_oauth_code:'.hash('sha256', $code);
    }
}
