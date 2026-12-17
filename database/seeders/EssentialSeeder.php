<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class EssentialSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PipelineStageSeeder::class,
            TaxCodeSeeder::class,
            ChartOfAccountsSeeder::class,
        ]);
    }
}
