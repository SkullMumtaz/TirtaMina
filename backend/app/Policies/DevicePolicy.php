<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\User;

class DevicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function rotateToken(User $user, Device $device): bool
    {
        return $user->isAdmin();
    }

    public function verify(User $user): bool
    {
        return in_array($user->role, ['admin', 'operator', 'user'], true);
    }
}
