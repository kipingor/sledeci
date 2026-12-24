<?php

namespace App\Jobs;

use App\Models\Mailbox;
use App\Services\EmailLeads\EmailLeadScout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Hourly check of one person's mailbox, scheduled in routes/console.php. */
class ScanEmailLeadsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    /** A mailbox disconnected meanwhile needs no check. */
    public $deleteWhenMissingModels = true;

    public $timeout = 1800;

    public $uniqueFor = 1800;

    public function __construct(public Mailbox $mailbox) {}

    public function uniqueId(): string
    {
        return (string) $this->mailbox->id;
    }

    public function handle(EmailLeadScout $scout): void
    {
        $scout->run($this->mailbox);
    }
}
