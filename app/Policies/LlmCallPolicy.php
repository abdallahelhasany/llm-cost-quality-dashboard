<?php

namespace App\Policies;

use App\Models\LlmCall;
use App\Models\User;

class LlmCallPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, LlmCall $call): bool
    {
        return true;
    }

    /** Any signed-in user can thumb a call up or down. */
    public function rate(User $user, LlmCall $call): bool
    {
        return true;
    }
}
