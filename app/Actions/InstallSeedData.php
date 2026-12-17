<?php

namespace App\Actions;

use App\Models\User;
use Database\Seeders\ProjectTemplateSeeder;

/**
 * Installs the optional sample data. Safe to run more than once.
 */
class InstallSeedData
{
    /**
     * @return bool false when no user exists yet (nothing was installed).
     */
    public function handle(): bool
    {
        if (! User::query()->exists()) {
            return false;
        }

        (new ProjectTemplateSeeder())->run();

        return true;
    }
}