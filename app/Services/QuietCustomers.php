<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BusinessProfile;
use App\Models\MessageLog;
use App\Models\Opportunity;
use App\Models\PosSale;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\Payment;
use Sledeci\Accounting\Models\RecurringInvoice;
use Sledeci\Clients\Models\ClientFollowUp;

/**
 * Spots customers who used to buy and have stopped, compared with their own rhythm, and drafts a check-in.
 * Worked out live from the records. It never sends anything itself; a person presses Send on each one.
 */
class QuietCustomers
{
    /** Quiet after this many days when a customer bought too few times to show a rhythm. */
    private const DEFAULT_DAYS = 120;

    /** After a check-in, a skip or a completed follow-up, leave the customer alone for this long. */
    private const REST_DAYS = 90;

    /** Gone longer than this is a former customer, not one who is slipping away. */
    private const FORMER_DAYS = 730;

    public function __construct(private MessagingService $messaging) {}

    /** @return Collection<int, array> most regular customers first */
    public function waiting(): Collection
    {
        if (! BusinessProfile::current()->agentOn('quiet_customers')) {
            return collect();
        }

        $purchases = $this->purchases();
        $clients = User::whereIn('id', $purchases->keys())->whereNotIn('id', $this->busy())->get()->keyBy('id');
        $lastSeen = $this->lastSeen();

        return $purchases->only($clients->keys())->map(function (Collection $days, int $id) use ($clients, $lastSeen) {
            $usual = $this->usualGap($days);
            $quietAfter = $usual === null ? self::DEFAULT_DAYS : min(max($usual * 2, 30), 365);
            $quietFor = $this->daysSince(max($days->last(), $lastSeen[$id] ?? ''));

            return $quietFor <= $quietAfter || $quietFor > self::FORMER_DAYS ? null
                : $this->draft($clients[$id], $days, $usual, $quietFor);
        })->filter()->sortByDesc('purchases')->values();
    }

    public function isWaiting(User $client): bool
    {
        return $this->waiting()->contains('id', $client->id);
    }

    /** @return Collection<int, User> customers someone chose never to check in with */
    public function stopped(): Collection
    {
        return User::whereIn('id', $this->stoppedIds())->orderBy('name')->get(['id', 'name']);
    }

    /** @return Collection<int, Collection<int, string>> per client: the days they bought something, oldest first */
    private function purchases(): Collection
    {
        $invoices = Invoice::whereNotNull('client_id')->whereNotNull('issue_date')->whereNotIn('status', ['draft', 'cancelled'])
            ->toBase()->get(['client_id', 'issue_date as day']);
        $sales = PosSale::whereNotNull('client_id')->where('status', 'completed')->toBase()->get(['client_id', 'created_at as day']);

        return $invoices->concat($sales)->groupBy('client_id')
            ->map(fn (Collection $rows) => $rows->map(fn ($row) => substr($row->day, 0, 10))->unique()->sort()->values());
    }

    /** Clients somebody is already dealing with, or who asked to be left alone. */
    private function busy(): Collection
    {
        $rest = now()->subDays(self::REST_DAYS);
        $logged = AuditLog::where('auditable_type', User::class)->where('event', 'checkin_skipped')->where('created_at', '>=', $rest);

        return collect()
            // An unpaid invoice is the invoice chaser's job: one kind of message at a time.
            ->concat(Invoice::whereIn('status', ['issued', 'overdue'])->pluck('client_id'))
            ->concat(RecurringInvoice::whereNull('ended_at')->pluck('client_id'))
            ->concat(Project::whereIn('status', ['planning', 'active', 'on_hold'])->pluck('client_id'))
            ->concat(Opportunity::active()->pluck('client_id'))
            ->concat(ClientFollowUp::where(fn ($q) => $q->whereNull('completed_at')->orWhere('completed_at', '>=', $rest))->pluck('client_id'))
            ->concat(MessageLog::where('messageable_type', User::class)->where('template', 'check_in')
                ->whereNot('status', 'failed')->where('created_at', '>=', $rest)->pluck('messageable_id'))
            ->concat($logged->pluck('auditable_id'))
            ->concat($this->stoppedIds())
            ->filter()->unique()->values();
    }

    private function stoppedIds(): Collection
    {
        return AuditLog::where('auditable_type', User::class)->whereIn('event', ['checkin_stopped', 'checkin_allowed'])
            ->orderBy('id')->get(['auditable_id', 'event'])->keyBy('auditable_id')
            ->where('event', 'checkin_stopped')->keys();
    }

    /** @return Collection<int, string> per client: the last payment or finished project */
    private function lastSeen(): Collection
    {
        $paid = Payment::join('invoices', 'invoices.id', '=', 'payments.invoice_id')->whereNotNull('invoices.client_id')
            ->groupBy('invoices.client_id')->selectRaw('invoices.client_id, MAX(payments.paid_at) as day')->pluck('day', 'client_id');
        $finished = Project::whereNotNull('client_id')->whereNotNull('completed_at')
            ->groupBy('client_id')->selectRaw('client_id, MAX(completed_at) as day')->pluck('day', 'client_id');

        return $paid->keys()->concat($finished->keys())->unique()
            ->mapWithKeys(fn ($id) => [$id => substr(max($paid[$id] ?? '', $finished[$id] ?? ''), 0, 10)]);
    }

    /** The middle gap between purchases, in days. Null when there are fewer than three to go by. */
    private function usualGap(Collection $days): ?int
    {
        return $days->count() < 3 ? null : (int) $days->sliding(2)
            ->map(fn (Collection $pair) => Carbon::parse($pair->first())->diffInDays($pair->last()))->median();
    }

    private function daysSince(string $day): int
    {
        return (int) today()->parse($day)->diffInDays(today());
    }

    private function draft(User $client, Collection $days, ?int $usual, int $quietFor): array
    {
        $last = today()->parse($days->last());
        $lines = Invoice::where('client_id', $client->id)->whereDate('issue_date', $last)->whereNotIn('status', ['draft', 'cancelled'])->value('lines');

        return [
            'id' => $client->id,
            'name' => $client->name,
            'has_page' => $client->is_client,
            'purchases' => $days->count(),
            'usual_gap' => $usual,
            'quiet_for' => $quietFor,
            'last_purchase' => $last->toDateString(),
            'last_item' => $lines[0]['description'] ?? null,
            'text' => $this->text($last),
            'route' => $this->messaging->routeTo($client),
        ];
    }

    /** No offers, discounts or promises: those are the owner's to make. */
    private function text(CarbonInterface $last): string
    {
        return "We last worked together in {$last->format('F Y')} and wanted to check in. How are things going? "
            .'If there is anything you need from us, just reply to this message. '
            .'If you would rather not get messages like this, tell us and we will stop.';
    }
}
