<?php

namespace App\Jobs;

use App\Services\Dashboard\DailyBriefingService;
use App\Services\Dashboard\MorningBriefService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Daily morning brief to the owner, scheduled in routes/console.php. */
class SendMorningBriefJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public $timeout = 180;

    public function handle(MorningBriefService $brief, DailyBriefingService $briefing): void
    {
        $brief->send($briefing);
    }
}
