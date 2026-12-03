<?php

namespace App\Policies;

use App\Models\User;

class ModelPricePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }
}
