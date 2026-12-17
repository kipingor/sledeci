<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
 
/**
 * Optional starter content. Needs an existing user (templates record
 * created_by), so run it after the first registration:
 *   php artisan sledeci:install-seed
 */
class SampleDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ProjectTemplateSeeder::class,
        ]);
    }
}