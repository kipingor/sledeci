<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use App\Actions\InstallDemoData;
use RuntimeException;

#[Signature('sledeci:install-seed {--force : Skip the confirmation prompt}')]
#[Description('Install optional demo/sample data (project templates, etc.)')]
class InstallSeed extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(InstallDemoData $install): int
    {
        if (! $this->option('force') && ! $this->confirm('Install demo data now?', true)) {
            return self::SUCCESS;
        }
 
        try {
            $install->handle();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
 
            return self::FAILURE;
        }
 
        $this->info('Demo data installed.');
 
        return self::SUCCESS;
    }
}
