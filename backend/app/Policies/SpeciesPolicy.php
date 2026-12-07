<?php

namespace App\Policies;

use App\Models\Species;
use App\Models\User;

class SpeciesPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['admin', 'operator', 'user'], true);
    }

    public function view(User $user, Species $species): bool
    {
        return $this->viewAny($user);
    }

    public function updateThresholds(User $user, Species $species): bool
    {
        return $user->isAdmin();
    }
}
