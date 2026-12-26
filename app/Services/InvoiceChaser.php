<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BusinessProfile;
use App\Models\MessageLog;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Sledeci\Accounting\Models\Invoice;

/**
 * The invoice chaser: which late invoices and coming renewals are due a reminder today, and what it should say.
 * Drafts are worked out from the invoice each time, so they are never out of date after a payment.
 * It never sends anything itself; a person presses Send on each one.
 */
class InvoiceChaser
{
    /** Days late at which each step starts, and its tone. Each step asks for one reminder. */
    public const STEPS = [1 => 'Friendly', 8 => 'Asks for a date', 22 => 'Firm', 45 => 'Final'];

    /** The same for a renewal, counted from the day the service expires. The red notice starts on that day. */
    public const RENEWAL_STEPS = [-30 => 'One month before', -16 => 'Two weeks before', -3 => 'Last days', 0 => 'Expired', 7 => 'Expired, follow-up', 14 => 'Expired, last follow-up'];

    /** Never two reminders closer together than this, even when a new step starts. */
    private const REST_DAYS = 3;

    public function __construct(private MessagingService $messaging) {}

    /** @return Collection<int, array> longest overdue first */
    public function waiting(): Collection
    {
        if (! BusinessProfile::current()->agentOn('invoice_chaser')) {
            return collect();
        }

        $invoices = Invoice::with('client:id,name,email,phone')->withSum('payments', 'amount')
            ->with('recurring')
            ->where(fn ($q) => $q
                ->where(fn ($late) => $late->whereNull('expires_on')->whereIn('status', ['issued', 'overdue'])->whereDate('due_date', '<', today()))
                // A renewal invoice is a draft until its first reminder is sent.
                ->orWhere(fn ($renewal) => $renewal->whereIn('status', ['draft', 'issued', 'overdue'])->whereDate('expires_on', '<=', today()->addDays(30))
                    ->whereHas('recurring', fn ($r) => $r->whereNull('ended_at'))))
            ->orderBy('due_date')->get();
        $sent = $this->lastSent($invoices->modelKeys());
        $skipped = AuditLog::where('auditable_type', Invoice::class)->whereIn('auditable_id', $invoices->modelKeys())
            ->where('event', 'reminder_skipped')->groupBy('auditable_id')
            ->selectRaw('auditable_id, MAX(created_at) as at')->pluck('at', 'auditable_id');

        return $invoices
            ->filter(fn (Invoice $invoice) => $this->owed($invoice) > 0
                && $this->isDue($invoice, $sent[$invoice->id] ?? null, $skipped[$invoice->id] ?? null))
            ->map(fn (Invoice $invoice) => $this->draft($invoice, $sent[$invoice->id] ?? null))
            ->values();
    }

    public function isWaiting(Invoice $invoice): bool
    {
        return $this->waiting()->contains('id', $invoice->id);
    }

    private function isDue(Invoice $invoice, ?string $sent, ?string $skipped): bool
    {
        $stepStarted = $this->countedFrom($invoice)->addDays($this->step($invoice));
        // Sent from the invoice page instead: the client has just heard from us.
        $sent = $invoice->expires_on ? max($sent, $invoice->sent_at?->toDateTimeString()) : $sent;

        return ! ($sent && (Carbon::parse($sent)->gte($stepStarted) || Carbon::parse($sent)->gt(now()->subDays(self::REST_DAYS))))
            && ! ($skipped && Carbon::parse($skipped)->gte($stepStarted));
    }

    private function draft(Invoice $invoice, ?string $sent): array
    {
        $step = $this->step($invoice);
        $next = collect($this->steps($invoice))->keys()->first(fn (int $day) => $day > $step);

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'client' => $invoice->client?->name ?: $invoice->buyer_name ?: 'Unknown client',
            'client_id' => $invoice->client_id,
            'owed' => $this->owed($invoice),
            'currency' => $invoice->currency,
            'days_late' => $this->daysLate($invoice),
            'renewal' => $invoice->expires_on ? ['name' => $invoice->recurring->name, 'expires_on' => $invoice->expires_on->toDateString(), 'expired' => $step >= 0, 'issues' => $invoice->status === 'draft'] : null,
            'tone' => $this->steps($invoice)[$step],
            'text' => $invoice->expires_on ? $this->renewalText($invoice, $step) : $this->text($invoice, $step),
            'route' => $this->messaging->reminderRoute($invoice),
            'last_sent' => $sent ? Carbon::parse($sent)->toDateString() : null,
            'next_on' => $next !== null ? $this->countedFrom($invoice)->addDays($next)->toDateString() : null,
        ];
    }

    /** Only facts from the invoice. No threats, fees or deadlines the owner has not agreed to. */
    private function text(Invoice $invoice, int $step): string
    {
        $money = number_format($this->owed($invoice), 2).' '.$invoice->currency;
        $due = $invoice->due_date->format('j F Y');
        $days = $this->daysLate($invoice);

        return match ($step) {
            1 => "This is a friendly reminder that {$money} on invoice {$invoice->number} was due on {$due}. If you have already paid, please send us the payment reference so we can update our records.",
            8 => "Invoice {$invoice->number} was due on {$due} and {$money} is still unpaid. Please let us know which day we can expect the payment. If something on the invoice is not right, tell us and we will sort it out.",
            22 => "Invoice {$invoice->number} is now {$days} days late and we have not received {$money}. Please pay this week, or reply with a payment date we can both agree on.",
            default => "Invoice {$invoice->number} is now {$days} days late and {$money} is still unpaid. Please pay now, or call us so that we can agree on how to settle it.",
        };
    }

    private function renewalText(Invoice $invoice, int $step): string
    {
        $name = $invoice->recurring->name;
        $bill = number_format($this->owed($invoice), 2)." {$invoice->currency} on invoice {$invoice->number}";
        $date = $invoice->expires_on->format('j F Y');
        $days = $this->daysLate($invoice);
        $in = $days === -1 ? 'tomorrow' : 'in '.-$days.' days';

        return match ($step) {
            -30 => "{$name} is due for renewal on {$date}. To renew it, please pay {$bill} by that date. If you do not want to renew, please let us know.",
            -16 => "{$name} expires {$in}, on {$date}. To keep it running, please pay {$bill} before then. If you do not want to renew, please let us know.",
            -3 => "{$name} expires {$in}, on {$date}, and we have not received {$bill}. Please pay before then so that it does not lapse. If you have already paid, please send us the payment reference.",
            0 => ($days === 0 ? "EXPIRES TODAY: {$name}" : "EXPIRED: {$name} expired on {$date}").". We have not received {$bill}. Please pay today to renew it, or tell us if you no longer need it.",
            7 => "EXPIRED: {$name} expired on {$date}, {$days} days ago, and we have not received {$bill}. Please pay now to renew it, or tell us if you no longer need it.",
            default => "EXPIRED: {$name} expired on {$date} and we still have not received {$bill}. Please pay now, or call us today so that we know if you want to keep it.",
        };
    }

    private function step(Invoice $invoice): int
    {
        $days = collect($this->steps($invoice))->keys();

        return $days->last(fn (int $day) => $day <= $this->daysLate($invoice)) ?? $days->first();
    }

    private function steps(Invoice $invoice): array
    {
        return $invoice->expires_on ? self::RENEWAL_STEPS : self::STEPS;
    }

    private function countedFrom(Invoice $invoice): CarbonInterface
    {
        return today()->parse(($invoice->expires_on ?? $invoice->due_date)->format('Y-m-d'));
    }

    /** Below zero while a renewal still has time left. */
    private function daysLate(Invoice $invoice): int
    {
        return (int) $this->countedFrom($invoice)->diffInDays(today());
    }

    private function owed(Invoice $invoice): float
    {
        return round((float) $invoice->total - (float) $invoice->payments_sum_amount, 2);
    }

    /** @return Collection<int, string> */
    private function lastSent(array $ids): Collection
    {
        return MessageLog::where('messageable_type', Invoice::class)->whereIn('messageable_id', $ids)
            ->where('template', 'payment_reminder')->whereNot('status', 'failed')
            ->groupBy('messageable_id')->selectRaw('messageable_id, MAX(created_at) as at')->pluck('at', 'messageable_id');
    }
}
