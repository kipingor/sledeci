<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds only the reference data the app cannot run without.
     * No users are created here: the first person to register becomes
     * super-admin (see App\Listeners\AssignFirstUserAsSuperAdmin).
     *
     * Sample data is optional: php artisan sledeci:install-seed
     */
    public function run(): void
    {
        $this->call(EssentialSeeder::class);
    }
}