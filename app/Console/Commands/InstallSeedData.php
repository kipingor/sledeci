<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use App\Models\User;
use Database\Seeders\SampleDataSeeder;
use Illuminate\Console\ConfirmableTrait;

#[Signature('sledeci:install-seed {--force : Run without confirmation in production}')]
#[Description('Install optional sample data (project templates). Run after the first user has registered.')]
class InstallSeedData extends Command
{
    use ConfirmableTrait;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
         if (! User::role('super-admin')->exists()) {
            $this->error('No super-admin yet. Register the first user, then run this command again.');
 
            return self::FAILURE;
        }
 
        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }
 
        $this->call('db:seed', [
            '--class' => SampleDataSeeder::class,
            '--force' => true,
        ]);
 
        $this->info('Sample data installed.');
 
        return self::SUCCESS;
    }
}
