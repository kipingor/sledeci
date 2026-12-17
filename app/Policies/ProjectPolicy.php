<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Project;

class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin', 'manager', 'project manager']);
    }

    public function view(User $user, Project $project): bool
    {
        // Make sure roles are loaded
        $user->load('roles');

        // Check roles
        if ($user->hasAnyRole(['super-admin', 'admin'])) {
            return true;
        }

        return $project->owner_id === $user->id ||
            $project->client_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin', 'project manager']);
    }

    public function update(User $user, Project $project): bool
    {
        return $user->hasRole(['super-admin', 'admin']) ||
            $project->owner_id === $user->id;
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->hasRole(['super-admin', 'admin']);
    }
}
