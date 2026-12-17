<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Answers one question: has this installation got its super admin yet?
 * Used by registration (to promote the first user) and by the
 * EnsureRegistrationEnabled middleware (to close /register afterwards).
 */
class InitialSetup
{
    public const SUPER_ADMIN_ROLE = 'super-admin';

    /**
     * The super-admin role, created on demand so a fresh install does not
     * depend on any seeder having run.
     */
    public static function superAdminRole(): Role
    {
        return Role::findOrCreate(self::SUPER_ADMIN_ROLE, 'web');
    }

    /**
     * True while no user holds the super-admin role.
     * Returns false before migrations have run, so /register stays closed
     * rather than erroring.
     */
    public static function needsSuperAdmin(): bool
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('users')) {
            return false;
        }

        $role = Role::query()
            ->where('name', self::SUPER_ADMIN_ROLE)
            ->where('guard_name', 'web')
            ->first();

        return ! $role || ! $role->users()->exists();
    }
}