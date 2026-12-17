<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Milestone;

class MilestonePolicy
{
    public function view(User $user, Milestone $milestone): bool
    {
        return $user->hasRole(['super-admin', 'admin']) ||
               $milestone->project->owner_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin', 'project manager']);
    }

    public function update(User $user, Milestone $milestone): bool
    {
        return $user->hasRole(['super-admin', 'admin']) ||
               $milestone->project->owner_id === $user->id;
    }

    public function delete(User $user, Milestone $milestone): bool
    {
        return $user->hasRole(['super-admin', 'admin']);
    }
}
