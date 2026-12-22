<?php

namespace App\Actions;

use App\Models\User;
use Database\Seeders\EssentialSeeder;
use Database\Seeders\SampleDataSeeder;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Installs seed data from onboarding and from `sledeci:install-seed`.
 * Every seeder used here is idempotent (firstOrCreate), so both are safe to re-run.
 */
class InstallSeedData
{
    /** Roles, permissions, pipeline stages, tax codes, chart of accounts. Needs no user. */
    public function essentials(): void
    {
        $this->seed(EssentialSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Optional starter content (project templates), owned by the super-admin.
     *
     * @return bool false when there is no super-admin yet (nothing was installed).
     */
    public function handle(): bool
    {
        // whereHas, not User::role(): that throws while the role does not exist yet.
        if (! User::whereHas('roles', fn ($q) => $q->where('name', 'super-admin'))->exists()) {
            return false;
        }

        $this->seed(SampleDataSeeder::class);

        return true;
    }

    /** @param class-string<Seeder> $class */
    private function seed(string $class): void
    {
        app($class)->setContainer(app())->__invoke();
    }
}
