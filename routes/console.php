<?php

use App\Jobs\RunOutreachAgentJob;
use App\Jobs\RunTenderAgentJob;
use App\Jobs\ScanEmailLeadsJob;
use App\Jobs\SendMorningBriefJob;
use App\Models\Mailbox;
use App\Services\Outreach\OutreachSender;
use App\Services\Outreach\ProspectScout;
use App\Services\PostWriter;
use App\Services\Proposal\CallProposals;
use App\Services\RecurringInvoiceService;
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

// Renewal invoices: a draft about a month before each recurring service expires. Before the brief, so it counts them.
Schedule::call(fn (RecurringInvoiceService $service) => $service->renewDue())->dailyAt('05:30')->timezone('Africa/Nairobi')->name('renewal-invoices')->withoutOverlapping();

// Morning brief: runs after the other agents so it can report what they found.
Schedule::job(new SendMorningBriefJob)->dailyAt('07:00')->timezone('Africa/Nairobi');
Artisan::command('brief:send', function () {
    SendMorningBriefJob::dispatchSync();
})->purpose('Send the morning brief now');

// Outreach agent: find companies and draft emails on working days. Sending is always a person's click.
Schedule::job(new RunOutreachAgentJob)->weekdays()->dailyAt('06:30')->timezone('Africa/Nairobi');
Schedule::call(fn (OutreachSender $sender) => $sender->checkInbox())->hourly()->name('outreach-replies')->withoutOverlapping();
// Post writer: one social media draft each working day, where it is switched on. A person posts it.
Schedule::call(fn (PostWriter $writer) => $writer->run())->weekdays()->dailyAt('06:45')->timezone('Africa/Nairobi')->name('marketing-post')->withoutOverlapping();
// Proposal writer: a draft soon after a call or meeting is logged, where it is switched on.
Schedule::call(fn (CallProposals $proposals) => $proposals->run())->everyFifteenMinutes()->name('call-proposals')->withoutOverlapping();
// Email leads: ask people about emails in their own mailbox that look like new business, where they switched it on.
Schedule::call(fn () => Mailbox::where('leads_enabled', true)->each(fn (Mailbox $m) => ScanEmailLeadsJob::dispatch($m)))->hourlyAt(20)->name('email-leads');
Artisan::command('outreach:scout', function (ProspectScout $scout) {
    $this->info(json_encode($scout->run()));
})->purpose('Run the outreach agent now');
