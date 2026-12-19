<?php

namespace App\Console\Commands;

use App\Actions\InstallSeedData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sledeci:install-seed')]
#[Description('Install the optional sample data (project templates). Safe to re-run.')]
class InstallSeedCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(InstallSeedData $install): int
    {
        if (! $install->handle()) {
            $this->error('No super-admin yet. Register the first user, then run this command again.');

            return self::FAILURE;
        }

        $this->info('Sample data installed.');

        return self::SUCCESS;
    }
}
