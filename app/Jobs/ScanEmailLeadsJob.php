<?php

namespace App\Jobs;

use App\Services\EmailLeads\EmailLeadScout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Hourly check of the owner's mailbox, scheduled in routes/console.php. */
class ScanEmailLeadsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 1800;

    public $uniqueFor = 1800;

    public function handle(EmailLeadScout $scout): void
    {
        $scout->run();
    }
}
