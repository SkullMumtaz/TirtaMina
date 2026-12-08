<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class UserController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        return UserResource::collection(
            User::query()->with('ponds')->orderBy('id')->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', User::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12'],
            'role' => ['required', Rule::in(['admin', 'operator'])],
            'pond_ids' => ['sometimes', 'array'],
            'pond_ids.*' => ['integer', 'distinct', 'exists:ponds,id'],
        ]);

        $user = DB::transaction(function () use ($validated): User {
            $created = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => $validated['role'],
            ]);

            if (array_key_exists('pond_ids', $validated)) {
                $created->ponds()->sync($validated['pond_ids']);
            }

            return $created->load('ponds');
        });

        return UserResource::make($user)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(Request $request, User $user): UserResource
    {
        $this->authorize('update', $user);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['sometimes', 'string', 'min:12'],
            'role' => ['sometimes', Rule::in(['admin', 'operator'])],
            'pond_ids' => ['sometimes', 'array'],
            'pond_ids.*' => ['integer', 'distinct', 'exists:ponds,id'],
        ]);

        if ($request->user()->is($user) && isset($validated['role']) && $validated['role'] !== 'admin') {
            throw ValidationException::withMessages([
                'role' => ['Admin tidak dapat menurunkan peran akunnya sendiri.'],
            ]);
        }

        $previousRole = $user->role;

        $updated = DB::transaction(function () use ($user, $validated, $previousRole): User {
            $attributes = array_intersect_key($validated, array_flip(['name', 'email', 'role']));
            if (array_key_exists('password', $validated)) {
                $attributes['password'] = Hash::make($validated['password']);
            }

            if ($attributes !== []) {
                $user->fill($attributes)->save();
            }

            if (array_key_exists('pond_ids', $validated)) {
                $user->ponds()->sync($validated['pond_ids']);
            }

            $shouldRevokeTokens = array_key_exists('password', $validated)
                || (array_key_exists('role', $validated) && $validated['role'] !== $previousRole);

            if ($shouldRevokeTokens) {
                $user->tokens()->delete();
            }

            return $user->load('ponds');
        });

        return UserResource::make($updated);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        if ($request->user()->is($user)) {
            throw ValidationException::withMessages([
                'user' => ['Admin tidak dapat menghapus akunnya sendiri.'],
            ]);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json(['message' => 'Pengguna berhasil dihapus.']);
    }
}
