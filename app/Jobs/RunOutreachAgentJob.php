<?php

namespace App\Jobs;

use App\Services\Outreach\ProspectScout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Daily outreach agent run, scheduled in routes/console.php. */
class RunOutreachAgentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 1800;

    public function handle(ProspectScout $scout): void
    {
        $scout->run();
    }
}
