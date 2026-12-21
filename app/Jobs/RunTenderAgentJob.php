<?php

namespace App\Jobs;

use App\Services\Tender\TenderScout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Daily tender agent run, scheduled in routes/console.php. */
class RunTenderAgentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 1800;

    public function handle(TenderScout $scout): void
    {
        $scout->run();
    }
}
