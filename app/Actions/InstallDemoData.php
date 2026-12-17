<?php

namespace App\Actions;

use App\Models\User;
use Database\Seeders\ProjectTemplateSeeder;
use RuntimeException;

/**
 * Installs optional demo/sample data. Used by both the artisan command
 * and the admin settings button so the rules live in one place.
 */
class InstallDemoData
{
    /** Demo seeders to run. Add more here as you create them. */
    private const SEEDERS = [
        ProjectTemplateSeeder::class,
    ];

    public function handle(): void
    {
        if (! User::query()->exists()) {
            throw new RuntimeException('Register the first user before installing demo data.');
        }

        foreach (self::SEEDERS as $seeder) {
            app($seeder)->setContainer(app())->__invoke();
        }
    }
}