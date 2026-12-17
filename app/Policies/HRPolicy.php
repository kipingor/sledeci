<?php

namespace App\Policies;

use App\Models\User;

class HRPolicy
{
    public function access(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin', 'human resource']);
    }
}
