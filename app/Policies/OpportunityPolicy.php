<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Opportunity;

class OpportunityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin', 'sales', 'manager']);
    }

    public function view(User $user, Opportunity $opportunity): bool
    {
        if ($user->hasRole(['super-admin', 'admin'])) {
            return true;
        }

        return $opportunity->owner_id === $user->id ||
               $opportunity->created_by === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin', 'sales']);
    }

    public function update(User $user, Opportunity $opportunity): bool
    {
        return $user->hasRole(['super-admin', 'admin']) ||
               $opportunity->owner_id === $user->id ||
               $opportunity->created_by === $user->id;
    }

    public function delete(User $user, Opportunity $opportunity): bool
    {
        return $user->hasRole(['super-admin', 'admin']) ||
               $opportunity->created_by === $user->id;
    }
}
