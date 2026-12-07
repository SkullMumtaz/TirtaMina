<?php

namespace App\Policies;

use App\Models\Pond;
use App\Models\User;

class PondPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['admin', 'operator', 'user'], true);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['admin', 'operator', 'user'], true);
    }

    public function view(User $user, Pond $pond): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return in_array($user->role, ['operator', 'user'], true)
            && ((int) $pond->owner_id === (int) $user->id
                || $user->ponds()->where('ponds.id', $pond->id)->exists());
    }

    public function update(User $user, Pond $pond): bool
    {
        return $this->view($user, $pond);
    }

    public function updateSafetyLimits(User $user, Pond $pond): bool
    {
        return $user->isAdmin();
    }

    public function control(User $user, Pond $pond): bool
    {
        return $this->view($user, $pond);
    }

    public function delete(User $user, Pond $pond): bool
    {
        return $this->view($user, $pond);
    }
}
