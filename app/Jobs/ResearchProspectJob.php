<?php

namespace App\Jobs;

use App\Models\Prospect;
use App\Services\Outreach\ProspectScout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Research a company the owner added by hand. */
class ResearchProspectJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 300;

    public function __construct(public Prospect $prospect) {}

    public function handle(ProspectScout $scout): void
    {
        $scout->research($this->prospect);
    }
}
