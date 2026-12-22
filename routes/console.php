<?php

use App\Jobs\RunTenderAgentJob;
use App\Services\Tender\TenderScout;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Keep exchange rates fresh (requires the scheduler cron: `* * * * * php artisan schedule:run`).

// Prune old queue/auth housekeeping data.
Schedule::command('queue:prune-batches --hours=48')->daily();
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Tender agent: find, score and read new government tenders every morning.
Schedule::job(new RunTenderAgentJob)->dailyAt('06:00')->timezone('Africa/Nairobi');
Artisan::command('tenders:scout', function (TenderScout $scout) {
    $this->info(json_encode($scout->run()));
})->purpose('Run the tender agent now');
